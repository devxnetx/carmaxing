<?php

namespace App\Services\Accounting;

use App\Mail\AccountingPackageMail;
use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\StripePayout;
use App\Models\User;
use App\Support\Money;
use App\Support\WalletAmounts;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use ZipArchive;

class AccountingPackage
{
    public const MAX_ATTACHMENT_BYTES = 15 * 1024 * 1024;

    public function __construct(
        private FiscalDocument $documents,
        private NraAuditFile $audit,
        private WalletMovements $movements,
    ) {}

    /** Real documents and test documents never travel in the same package. */
    public function send(int $year, int $month, bool $test): void
    {
        $settings = CompanySetting::current();
        $email = trim((string) $settings->accountant_email);

        if ($email === '') {
            return;
        }

        $built = $this->build($year, $month, $test);
        $subject = ($test ? '[ТЕСТ] ' : '').$settings->company_name.': счетоводен пакет за '.sprintf('%02d.%04d', $month, $year);
        $download = null;

        if ($this->bytes($built['files']) > self::MAX_ATTACHMENT_BYTES) {
            $this->store($year, $month, $test, $built['files']);
            $download = URL::temporarySignedRoute('accounting.package', now()->addDays(14), [
                'year' => $year,
                'month' => $month,
                'test' => $test ? 1 : 0,
            ]);
        }

        Mail::to($email)->locale('bg')->send(new AccountingPackageMail($subject, $built['body'], $built['files'], $download));
    }

    /** One archive with everything, for the download button. */
    public function archive(int $year, int $month, bool $test): string
    {
        return $this->store($year, $month, $test, $this->build($year, $month, $test)['files']);
    }

    public function generateSample(int $year, int $month, User $admin): ?Invoice
    {
        [$start, $end] = $this->bounds($year, $month);

        $exists = Invoice::query()->where('issued_at', '>=', $start)->where('issued_at', '<', $end)->exists()
            || CreditNote::query()->where('issued_at', '>=', $start)->where('issued_at', '<', $end)->exists();

        if ($exists) {
            return null;
        }

        $quote = CompanySetting::current()->quote(WalletAmounts::MIN_CENTS);
        // 15th at noon in Sofia, stored as UTC. Sample numbers are not part of the real sequence.
        // Numbers already taken by older samples need an accountant's decision; this code does not guess one.
        $wall = Carbon::create($year, $month, 15, 12, 0, 0, 'Europe/Sofia');

        return DB::transaction(function () use ($admin, $quote, $wall) {
            return Invoice::query()->create([
                'user_id' => $admin->id,
                'number' => $number = $this->nextSampleNumber(),
                'order_number' => $number,
                'seller' => CompanySetting::current()->seller(),
                'issue_date' => $wall->toDateString(),
                'tax_event_date' => $wall->toDateString(),
                'issued_at' => $wall->copy()->utc(),
                'currency' => 'EUR',
                'net_cents' => $quote['net'],
                'vat_rate' => $quote['rate'],
                'vat_cents' => $quote['vat'],
                'gross_cents' => $quote['gross'],
                'payment_method' => Invoice::CARD,
                'customer_type' => 'b2c',
                'customer_name' => 'Примерен Клиент',
                'customer_address' => 'гр. София, ул. Примерна 1',
                'customer_country' => 'BG',
                'customer_email' => $admin->email,
                'stripe_payment_intent_id' => 'pi_sample_'.Str::lower(Str::random(8)),
                'stripe_charge_id' => 'ch_sample_'.Str::lower(Str::random(8)),
                'is_sample' => true,
            ]);
        });
    }

    public function packagePath(int $year, int $month, bool $test = false): string
    {
        return storage_path('app/accounting/accounting_'.sprintf('%04d_%02d', $year, $month).($test ? '_test' : '').'.zip');
    }

    /**
     * Numbers for one month, also for the admin page.
     *
     * @return array{invoices: Collection<int, Invoice>, notes: Collection<int, CreditNote>, payouts: Collection<int, StripePayout>, net: int, vat: int, gross: int, refunded: int, fees: int, paid_out: int}
     */
    public function month(int $year, int $month, bool $test): array
    {
        [$start, $end] = $this->bounds($year, $month);
        $kind = fn ($query) => $test
            ? $query->where(fn ($query) => $query->where('is_sample', true)->orWhere('is_test', true))
            : $query->where('is_sample', false)->where('is_test', false);

        $invoices = Invoice::query()
            ->where('issued_at', '>=', $start)
            ->where('issued_at', '<', $end)
            ->where($kind)
            ->orderBy('number')
            ->get();
        $notes = CreditNote::query()
            ->with('invoice')
            ->where('issued_at', '>=', $start)
            ->where('issued_at', '<', $end)
            ->whereHas('invoice', $kind)
            ->orderBy('number')
            ->get();
        $payoutIds = $invoices->pluck('stripe_payout_id')->filter()->unique()->values();
        $payouts = StripePayout::query()
            ->where('is_test', $test)
            ->where(function ($query) use ($start, $end, $payoutIds) {
                $query->where(fn ($query) => $query->where('paid_at', '>=', $start)->where('paid_at', '<', $end));

                if ($payoutIds->isNotEmpty()) {
                    $query->orWhereIn('stripe_payout_id', $payoutIds);
                }
            })
            ->orderBy('id')
            ->get();

        return [
            'invoices' => $invoices,
            'notes' => $notes,
            'payouts' => $payouts,
            'net' => (int) $invoices->sum('net_cents') - (int) $notes->sum('net_cents'),
            'vat' => (int) $invoices->sum('vat_cents') - (int) $notes->sum('vat_cents'),
            'gross' => (int) $invoices->sum('gross_cents') - (int) $notes->sum('gross_cents'),
            'refunded' => (int) $notes->sum('gross_cents'),
            'fees' => (int) $invoices->sum('stripe_fee_cents'),
            'paid_out' => (int) $payouts->sum('net_cents'),
        ];
    }

    /**
     * @return array{files: list<array{name: string, contents: string, mime: string}>, body: string}
     */
    public function build(int $year, int $month, bool $test): array
    {
        [$start, $end] = $this->bounds($year, $month);
        $settings = CompanySetting::current();
        $data = $this->month($year, $month, $test);
        $stamp = sprintf('%04d_%02d', $year, $month);
        $files = [];
        $pdfs = [];

        foreach ($data['invoices'] as $invoice) {
            $pdfs[$this->documents->invoiceName($invoice)] = $this->documents->invoicePdf($invoice);
        }

        foreach ($data['notes'] as $note) {
            $pdfs[$this->documents->creditNoteName($note)] = $this->documents->creditNotePdf($note);
        }

        if ($pdfs !== []) {
            $files[] = ['name' => 'fakturi_'.$stamp.'.zip', 'contents' => $this->zipBytes($pdfs), 'mime' => 'application/zip'];
        }

        $files[] = ['name' => 'prodazhbi_'.$stamp.'.csv', 'contents' => $this->sales($data['invoices'], $data['notes']), 'mime' => 'text/csv'];
        $hasSales = $data['invoices']->isNotEmpty() || $data['notes']->isNotEmpty();
        $hasAudit = $hasSales && ($test || trim((string) $settings->nra_eshop_number) !== '');

        if ($hasAudit) {
            $files[] = [
                'name' => 'nap_audit_'.$stamp.'.xml',
                'contents' => $this->audit->build($settings, $year, $month, $data['invoices'], $data['notes']),
                'mime' => 'application/xml',
            ];
        }

        // Balances and payouts belong to the real books only.
        if (! $test) {
            $files[] = ['name' => 'balansi_'.$stamp.'.csv', 'contents' => $this->balances($this->movements->between($start, $end)), 'mime' => 'text/csv'];
            $files[] = ['name' => 'stripe_prevodi_'.$stamp.'.csv', 'contents' => $this->payouts($data['payouts']), 'mime' => 'text/csv'];
        }

        return ['files' => $files, 'body' => $this->body($settings, $year, $month, $test, $data, $hasSales, $hasAudit)];
    }

    /** @param  array<string, mixed>  $data */
    private function body(CompanySetting $settings, int $year, int $month, bool $test, array $data, bool $hasSales, bool $hasAudit): string
    {
        $due = Carbon::create($year, $month, 15)->addMonthNoOverflow()->format('d.m.Y');
        $lines = array_filter([
            $test ? 'ТЕСТОВИ ДОКУМЕНТИ. Не се осчетоводяват.'."\n" : null,
            $settings->company_name.($settings->company_eik ? ', ЕИК '.$settings->company_eik : ''),
            'Счетоводен пакет за '.sprintf('%02d.%04d', $month, $year)."\n",
            'Фактури: '.$data['invoices']->count(),
            'Кредитни известия: '.$data['notes']->count(),
            'Данъчна основа: '.Money::amount($data['net']).' EUR',
            'ДДС: '.Money::amount($data['vat']).' EUR',
            'Общо: '.Money::amount($data['gross']).' EUR',
            'Такси на Stripe: '.Money::amount($data['fees']).' EUR',
            'Преведено от Stripe по банковата сметка: '.Money::amount($data['paid_out'])." EUR\n",
            'В пакета:',
            $hasSales ? '• fakturi: всички фактури и кредитни известия в PDF' : null,
            '• prodazhbi: дневник на продажбите за Excel, кредитните известия са с минус',
            $hasAudit ? '• nap_audit: одиторски файл за НАП по Приложение 38 от Наредба Н-18' : null,
            $test ? null : '• balansi: предплатени суми по клиенти, заредено, използвано, върнато и остатък',
            $test ? null : '• stripe_prevodi: преводите от Stripe към банковата сметка',
            $hasAudit && ! $test ? "\n".'Срок: качете nap_audit в портала на НАП с КЕП до '.$due.'.' : null,
            ! $hasSales ? "\n".'Няма продажби за месеца, затова няма одиторски файл за НАП.' : null,
            $hasSales && ! $hasAudit ? "\n".'Няма одиторски файл, защото в настройките липсва уникалният номер на е-магазина (RF).' : null,
        ], fn (?string $line) => $line !== null);

        return implode("\n", $lines);
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function bounds(int $year, int $month): array
    {
        $start = Carbon::create($year, $month, 1, 0, 0, 0, 'Europe/Sofia');
        $end = $start->copy()->addMonth();

        return [$start->utc(), $end->utc()];
    }

    private function nextSampleNumber(): string
    {
        $last = Invoice::query()
            ->where('number', 'like', 'TEST-%')
            ->orderByDesc('number')
            ->value('number');
        $next = 1;

        if (is_string($last) && preg_match('/^TEST-(\d+)$/', $last, $match) === 1) {
            $next = (int) $match[1] + 1;
        }

        return 'TEST-'.str_pad((string) $next, 3, '0', STR_PAD_LEFT);
    }

    /**
     * @param  Collection<int, Invoice>  $invoices
     * @param  Collection<int, CreditNote>  $notes
     */
    private function sales(Collection $invoices, Collection $notes): string
    {
        $rows = [[
            'Код на документа', 'Документ', 'Номер', 'Дата', 'Дата на данъчно събитие', 'Към фактура', 'Причина',
            'Вид клиент', 'Клиент', 'ЕИК', 'ДДС номер', 'МОЛ', 'Адрес', 'Държава', 'Услуга',
            'Данъчна основа', 'ДДС %', 'ДДС', 'Общо', 'Валута', 'Основание без ДДС', 'Начин на плащане',
            'Поръчка', 'Транзакция', 'Такса Stripe', 'Превод от Stripe',
        ]];

        foreach ($invoices as $invoice) {
            $rows[] = $this->sale($invoice, $invoice, '01', 'Фактура', 1, $invoice->tax_event_date, '', '', $invoice->transactionReference());
        }

        foreach ($notes as $note) {
            $rows[] = $this->sale($note, $note->invoice, '03', 'Кредитно известие', -1, $note->issue_date, $note->invoice->number, (string) $note->reason, (string) ($note->stripe_refund_id ?: $note->bank_reference));
        }

        return $this->csv($rows);
    }

    /** @return list<mixed> */
    private function sale(Invoice|CreditNote $document, Invoice $invoice, string $code, string $kind, int $sign, mixed $taxEvent, string $original, string $reason, string $transaction): array
    {
        $isInvoice = $document instanceof Invoice;

        return [
            $code, $kind, $document->number,
            $document->issue_date?->format('d.m.Y'),
            $taxEvent?->format('d.m.Y'),
            $original, $reason,
            $invoice->customer_type === 'b2b' ? 'Фирма' : 'Физическо лице',
            $invoice->customer_name, $invoice->customer_eik, $invoice->customer_vat_number, $invoice->customer_mol,
            $invoice->customer_address, $invoice->customer_country, FiscalDocument::LINE,
            $this->number($sign * (int) $document->net_cents),
            (int) $document->vat_rate,
            $this->number($sign * (int) $document->vat_cents),
            $this->number($sign * (int) $document->gross_cents),
            'EUR',
            (int) $document->vat_rate === 0 ? FiscalDocument::NO_VAT : '',
            $invoice->isBankTransfer() ? 'Банков превод' : 'Карта (Stripe)',
            $invoice->order_number, $transaction,
            $isInvoice && $invoice->stripe_fee_cents !== null ? $this->number((int) $invoice->stripe_fee_cents) : '',
            $isInvoice ? $invoice->stripe_payout_id : '',
        ];
    }

    /** @param  Collection<int, array<string, mixed>>  $customers */
    private function balances(Collection $customers): string
    {
        $rows = [[
            'Клиент', 'ЕИК', 'Начален остатък', 'Заредено', 'Спонсориране', 'Качване най-отгоре', 'Подновяване',
            'Банери', 'Подновяване на търг', 'Върнато', 'Други', 'Краен остатък',
        ]];
        $line = fn (string $name, string $eik, Collection $of) => [
            $name, $eik,
            $this->number((int) $of->sum('opening')),
            $this->number((int) $of->sum('topup')),
            ...array_map(fn (string $reason) => $this->number((int) $of->sum('spent.'.$reason)), WalletMovements::SPENT),
            $this->number((int) $of->sum('refund')),
            $this->number((int) $of->sum('other')),
            $this->number((int) $of->sum('closing')),
        ];

        foreach ($customers as $customer) {
            $rows[] = $line($customer['customer'], $customer['eik'], new Collection([$customer]));
        }

        $rows[] = $line('ОБЩО', '', $customers);

        return $this->csv($rows);
    }

    /** @param  Collection<int, StripePayout>  $payouts */
    private function payouts(Collection $payouts): string
    {
        $rows = [['Превод от Stripe', 'Плащания от клиенти', 'Такси на Stripe', 'Получено по сметката', 'Дата']];

        foreach ($payouts as $payout) {
            $rows[] = [
                $payout->stripe_payout_id,
                // Empty for a manual payout, because Stripe does not break it down.
                $payout->gross_cents === null ? '' : $this->number((int) $payout->gross_cents),
                $payout->fee_cents === null ? '' : $this->number((int) $payout->fee_cents),
                $this->number((int) $payout->net_cents),
                $payout->paid_at?->timezone('Europe/Sofia')->format('d.m.Y H:i'),
            ];
        }

        return $this->csv($rows);
    }

    private function number(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '');
    }

    /**
     * Bulgarian Excel opens this with a double click: UTF-8 mark, semicolons and decimal commas.
     *
     * @param  list<list<mixed>>  $rows
     */
    private function csv(array $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\u{FEFF}");

        foreach ($rows as $row) {
            fputcsv($handle, array_map($this->cell(...), $row), ';', '"', '');
        }

        rewind($handle);
        $csv = stream_get_contents($handle) ?: '';
        fclose($handle);

        return $csv;
    }

    /** Customers type their own names, so a cell must never start as an Excel formula. */
    private function cell(mixed $value): string
    {
        $text = (string) $value;

        return preg_match('/^[=+@\t\r]|^-(?![\d,.]+$)/', $text) === 1 ? "'".$text : $text;
    }

    /** @param  array<string, string>  $pdfs */
    private function zipBytes(array $pdfs): string
    {
        $path = tempnam(sys_get_temp_dir(), 'inv');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($pdfs as $name => $bytes) {
            $zip->addFromString($name, $bytes);
        }

        $closed = $zip->close();
        $bytes = ($closed && is_file($path)) ? (string) file_get_contents($path) : "PK\x05\x06".str_repeat("\x00", 18);
        @unlink($path);

        return $bytes;
    }

    /** @param  list<array{name: string, contents: string, mime: string}>  $files */
    private function store(int $year, int $month, bool $test, array $files): string
    {
        $path = $this->packagePath($year, $month, $test);
        $dir = dirname($path);

        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($files as $file) {
            $zip->addFromString($file['name'], $file['contents']);
        }

        $zip->close();

        return $path;
    }

    /** @param  list<array{contents: string}>  $files */
    private function bytes(array $files): int
    {
        return array_sum(array_map(fn (array $file) => strlen($file['contents']), $files));
    }
}
