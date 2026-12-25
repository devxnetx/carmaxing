<?php

namespace App\Services\Accounting;

use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\WalletTopup;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * Invoices, credit notes and pro formas as PDF. The documents are always in Bulgarian,
 * because the accounting law asks for it (чл. 5 ЗСч), whatever language the customer uses.
 */
class FiscalDocument
{
    public const LINE = 'Предоставяне на кредити за обяви и реклама в сайта (зареждане на баланс)';

    public const NO_VAT = 'чл. 113, ал. 9 от ЗДДС';

    public function invoicePdf(Invoice $invoice): string
    {
        return $this->pdf($this->invoiceHtml($invoice));
    }

    public function creditNotePdf(CreditNote $note): string
    {
        return $this->pdf($this->creditNoteHtml($note));
    }

    public function proformaPdf(WalletTopup $topup): string
    {
        return $this->pdf($this->proformaHtml($topup));
    }

    public function invoiceName(Invoice $invoice): string
    {
        return $invoice->issue_date?->format('Y-m-d').'_INV-'.$invoice->number.'.pdf';
    }

    public function creditNoteName(CreditNote $note): string
    {
        return $note->issue_date?->format('Y-m-d').'_CN-'.$note->number.'.pdf';
    }

    public function invoiceHtml(Invoice $invoice): string
    {
        $seller = $invoice->seller ?: CompanySetting::current()->seller();
        // A card sale on the site has no cash receipt, so the invoice carries what чл. 52о of Наредба Н-18 asks for.
        $replacesReceipt = ! $invoice->isBankTransfer() && ($seller['eshop'] ?? '') !== '';

        return $this->render([
            'kind' => 'invoice',
            'title' => 'Фактура',
            'number' => $invoice->number,
            'original' => (int) $invoice->vat_rate > 0,
            'stamp' => $this->stamp((bool) $invoice->is_sample, (bool) $invoice->is_test),
            'dates' => [
                'Дата на издаване' => $invoice->issue_date?->format('d.m.Y'),
                'Дата на данъчно събитие' => $invoice->tax_event_date?->format('d.m.Y'),
            ],
            'seller' => $seller,
            ...$this->buyer($invoice, (string) $invoice->customer_email),
            ...$this->amounts($invoice),
            'details' => array_filter([
                'Начин на плащане' => $invoice->isBankTransfer() ? 'Банков превод' : 'Банкова карта през интернет (виртуален ПОС)',
                'Поръчка №' => $invoice->order_number,
                'Транзакция №' => $invoice->transactionReference(),
                'Виртуален ПОС №' => $replacesReceipt ? ($seller['pos'] ?? '') : '',
                'Уникален № на е-магазина' => $replacesReceipt ? $seller['eshop'] : '',
                'Час' => $replacesReceipt ? $invoice->issued_at?->copy()->timezone('Europe/Sofia')->format('H:i:s') : '',
            ]),
            'paid' => true,
            'qr' => $replacesReceipt ? $this->qrDataUri($invoice->qrPayload()) : null,
            'notes' => $replacesReceipt
                ? ['Документ за регистриране на продажбата по чл. 52о във връзка с чл. 3, ал. 17 от Наредба № Н-18. Не се издава касов бон.']
                : [],
        ]);
    }

    public function creditNoteHtml(CreditNote $note): string
    {
        $note->loadMissing('invoice');
        $invoice = $note->invoice;

        return $this->render([
            'kind' => 'credit',
            'title' => 'Кредитно известие',
            'number' => $note->number,
            'original' => (int) $note->vat_rate > 0,
            'stamp' => $this->stamp((bool) $invoice->is_sample, (bool) $note->is_test),
            'dates' => [
                'Дата на издаване' => $note->issue_date?->format('d.m.Y'),
                'Дата на данъчно събитие' => $note->issue_date?->format('d.m.Y'),
            ],
            'reference' => 'към фактура '.$invoice->number.' от '.$invoice->issue_date?->format('d.m.Y'),
            'seller' => $note->seller ?: ($invoice->seller ?: CompanySetting::current()->seller()),
            ...$this->buyer($invoice, (string) $invoice->customer_email),
            ...$this->amounts($note),
            'details' => array_filter([
                'Основание' => $note->reason ?: 'Връщане на предплатена сума',
                'Начин на връщане' => $invoice->isBankTransfer() ? 'По банкова сметка' : 'По картата, с която е платено',
                'Поръчка №' => $invoice->order_number,
                'Транзакция №' => $note->stripe_refund_id ?: $note->bank_reference,
            ]),
            'notes' => ['Сумите в това известие намаляват сумите по фактурата.'],
        ]);
    }

    public function proformaHtml(WalletTopup $topup): string
    {
        $topup->loadMissing('user');
        $bank = (array) $topup->bank_details;

        return $this->render([
            'kind' => 'proforma',
            'title' => 'Проформа фактура',
            'number' => $topup->proforma_number,
            'stamp' => $this->stamp(false, str_starts_with((string) $topup->proforma_number, 'PF-T')),
            'dates' => [
                'Дата' => $topup->created_at?->copy()->timezone('Europe/Sofia')->format('d.m.Y'),
                'Валидна до' => $topup->expires_at?->copy()->timezone('Europe/Sofia')->format('d.m.Y'),
            ],
            'seller' => $topup->seller ?: CompanySetting::current()->seller(),
            ...$this->buyer($topup, (string) $topup->user?->email),
            ...$this->amounts($topup),
            'details' => array_filter([
                'Начин на плащане' => 'Банков превод',
                'Поръчка №' => $topup->order_number,
            ]),
            'bank' => array_filter([
                'Получател' => $bank['holder'] ?? '',
                'IBAN' => trim(chunk_split((string) ($bank['iban'] ?? ''), 4, ' ')),
                'BIC' => $bank['bic'] ?? '',
                'Банка' => $bank['bank'] ?? '',
                'Основание за превода' => $bank['reference'] ?? '',
                'Сума' => Money::amount((int) $topup->gross_cents).' EUR',
            ]),
            'notes' => [
                'Това не е фактура и не дава право на данъчен кредит. Издаваме фактура, след като получим парите.',
                'Напишете основанието за превода и сумата точно както са тук, за да познаем плащането.',
            ],
        ]);
    }

    public function qrDataUri(string $payload): string
    {
        $options = new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'outputType' => QROutputInterface::GDIMAGE_PNG,
            'outputBase64' => true,
            'scale' => 4,
        ]);
        $rendered = (new QRCode($options))->render($payload);

        if (is_string($rendered) && str_starts_with($rendered, 'data:image')) {
            return $rendered;
        }

        return 'data:image/png;base64,'.base64_encode((string) $rendered);
    }

    /** @return array<string, mixed> */
    private function buyer(Invoice|WalletTopup $source, string $email): array
    {
        return [
            'buyer' => [
                'name' => (string) $source->customer_name,
                'address' => (string) $source->customer_address,
                'eik' => (string) $source->customer_eik,
                'vat' => (string) $source->customer_vat_number,
                'mol' => (string) $source->customer_mol,
                'email' => $email,
                'private' => $source->customer_type !== 'b2b',
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function amounts(Invoice|CreditNote|WalletTopup $source): array
    {
        $rate = (int) $source->vat_rate;

        return [
            'line' => self::LINE,
            'net' => Money::amount((int) $source->net_cents),
            'vatRate' => $rate,
            'vat' => Money::amount((int) $source->vat_cents),
            'gross' => Money::amount((int) $source->gross_cents),
            // Tax groups of Наредба Н-18: А has no VAT, Б is 20%.
            'taxGroup' => $rate > 0 ? 'Б' : 'А',
            'noVat' => $rate === 0 ? self::NO_VAT : null,
        ];
    }

    private function stamp(bool $sample, bool $test): ?string
    {
        if ($sample) {
            return 'ПРИМЕРЕН ДОКУМЕНТ. Не се осчетоводява.';
        }

        return $test ? 'ТЕСТОВО ПЛАЩАНЕ. Не се осчетоводява.' : null;
    }

    /** @param  array<string, mixed>  $data */
    private function render(array $data): string
    {
        return view('invoices.document', [
            'reference' => null,
            'original' => false,
            'paid' => false,
            'qr' => null,
            'bank' => [],
            'notes' => [],
            'logo' => $this->logo(),
            ...$data,
        ])->render();
    }

    private function logo(): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode((string) file_get_contents(public_path('favicon.svg')));
    }

    private function pdf(string $html): string
    {
        return Pdf::loadHTML($html)->setPaper('a4')->output();
    }
}
