<?php

namespace App\Services\Accounting;

use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Support\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

class FiscalDocument
{
    public const LINE = 'Попълване на баланс / Предоставяне на кредити за обяви (Account Balance Top-Up)';

    public const NO_VAT = 'Не се начислява ДДС на основание чл. 113, ал. 9 от ЗДДС.';

    public function invoicePdf(Invoice $invoice): string
    {
        return $this->pdf($this->invoiceHtml($invoice));
    }

    public function creditNotePdf(CreditNote $note): string
    {
        return $this->pdf($this->creditNoteHtml($note));
    }

    public function invoiceHtml(Invoice $invoice): string
    {
        $invoice->loadMissing('user');
        $settings = CompanySetting::current();

        return view('invoices.document', [
            'title' => 'Фактура',
            'number' => $invoice->number,
            'issueDate' => $invoice->issue_date?->format('d.m.Y'),
            'taxEventDate' => $invoice->tax_event_date?->format('d.m.Y'),
            'seller' => $settings->seller(),
            'customerType' => $invoice->customer_type,
            'customerName' => $invoice->customer_name,
            'customerEik' => $invoice->customer_eik,
            'customerVat' => $invoice->customer_vat_number,
            'customerMol' => $invoice->customer_mol,
            'customerAddress' => $invoice->customer_address,
            'customerCountry' => $invoice->customer_country,
            'customerEmail' => $invoice->customer_email,
            'line' => self::LINE,
            'net' => Money::amount($invoice->net_cents),
            'vatRate' => (int) $invoice->vat_rate,
            'vat' => Money::amount($invoice->vat_cents),
            'gross' => Money::amount($invoice->gross_cents),
            'currency' => $invoice->currency ?: 'EUR',
            'paymentMethod' => $invoice->payment_method ?: 'STRIPE_CARD',
            'noVat' => (int) $invoice->vat_rate === 0 ? self::NO_VAT : null,
            'qr' => $this->qrDataUri($invoice->qrPayload($settings)),
            'original' => null,
            'sample' => (bool) $invoice->is_sample,
        ])->render();
    }

    public function creditNoteHtml(CreditNote $note): string
    {
        $note->loadMissing('invoice');
        $invoice = $note->invoice;
        $settings = CompanySetting::current();
        $issued = $note->issued_at?->timezone('Europe/Sofia');

        return view('invoices.document', [
            'title' => 'Кредитно известие',
            'number' => $note->number,
            'issueDate' => $note->issue_date?->format('d.m.Y'),
            'taxEventDate' => $note->issue_date?->format('d.m.Y'),
            'seller' => $settings->seller(),
            'customerType' => $invoice->customer_type,
            'customerName' => $invoice->customer_name,
            'customerEik' => $invoice->customer_eik,
            'customerVat' => $invoice->customer_vat_number,
            'customerMol' => $invoice->customer_mol,
            'customerAddress' => $invoice->customer_address,
            'customerCountry' => $invoice->customer_country,
            'customerEmail' => $invoice->customer_email,
            'line' => self::LINE,
            'net' => Money::amount($note->net_cents),
            'vatRate' => (int) $note->vat_rate,
            'vat' => Money::amount($note->vat_cents),
            'gross' => Money::amount($note->gross_cents),
            'currency' => 'EUR',
            'paymentMethod' => 'STRIPE_CARD',
            'noVat' => (int) $note->vat_rate === 0 ? self::NO_VAT : null,
            'qr' => $this->qrDataUri(implode('*', [
                (string) $settings->nra_eshop_number,
                $note->number,
                $issued?->format('Y-m-d') ?? '',
                $issued?->format('H:i:s') ?? '',
                Money::amount($note->gross_cents),
            ])),
            'original' => 'към фактура '.$invoice->number.' от '.$invoice->issue_date?->format('d.m.Y'),
            'sample' => false,
        ])->render();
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

    private function pdf(string $html): string
    {
        return Pdf::loadHTML($html)->setPaper('a4')->output();
    }
}
