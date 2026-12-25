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
        private FiscalNumbers $numbers,
    ) {}

    public function send(int $year, int $month, bool $includeSamples): void
    {
        $settings = CompanySetting::current();
        $email = trim((string) $settings->accountant_email);

        if ($email === '') {
            return;
        }

        $built = $this->build($year, $month, $includeSamples);
        $key = sprintf('%04d-%02d', $year, $month);
        $subject = '['.$settings->company_name.'] - Accounting Package - '.$key;
        $download = null;
        $files = $built['files'];

        if ($this->bytes($files) > self::MAX_ATTACHMENT_BYTES) {
            $this->writeZip($this->packagePath($year, $month), $files);
            $download = URL::temporarySignedRoute('accounting.package', now()->addDays(14), [
                'year' => $year,
                'month' => $month,
            ]);
        }

        Mail::to($email)->send(new AccountingPackageMail($subject, $built['body'], $files, $download));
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
                'number' => $this->nextSampleNumber(),
                'issue_date' => $wall->toDateString(),
                'tax_event_date' => $wall->toDateString(),
                'issued_at' => $wall->copy()->utc(),
                'currency' => 'EUR',
                'net_cents' => $quote['net'],
                'vat_rate' => $quote['rate'],
                'vat_cents' => $quote['vat'],
                'gross_cents' => $quote['gross'],
                'payment_method' => 'STRIPE_CARD',
                'customer_type' => 'b2c',
                'customer_name' => 'SAMPLE CUSTOMER',
                'customer_country' => 'BG',
                'customer_email' => $admin->email,
                'stripe_payment_intent_id' => 'pi_sample_'.Str::lower(Str::random(8)),
                'stripe_charge_id' => 'ch_sample_'.Str::lower(Str::random(8)),
                'is_sample' => true,
            ]);
        });
    }

    public function packagePath(int $year, int $month): string
    {
        return storage_path('app/accounting/accounting_'.sprintf('%04d_%02d', $year, $month).'.zip');
    }

    /**
     * @return array{files: list<array{name: string, contents: string, mime: string}>, body: string}
     */
    public function build(int $year, int $month, bool $includeSamples): array
    {
        [$start, $end] = $this->bounds($year, $month);
        $settings = CompanySetting::current();
        $invoices = Invoice::query()
            ->where('issued_at', '>=', $start)
            ->where('issued_at', '<', $end)
            ->when(! $includeSamples, fn ($query) => $query->where('is_sample', false))
            ->orderBy('number')
            ->get();
        $notes = CreditNote::query()
            ->with('invoice')
            ->where('issued_at', '>=', $start)
            ->where('issued_at', '<', $end)
            ->whereHas('invoice', function ($query) use ($includeSamples) {
                if (! $includeSamples) {
                    $query->where('is_sample', false);
                }
            })
            ->orderBy('number')
            ->get();

        $stamp = sprintf('%04d_%02d', $year, $month);
        $pdfs = [];

        foreach ($invoices as $invoice) {
            $pdfs[$this->pdfName($invoice->issued_at, 'INV', $invoice->number)] = $this->documents->invoicePdf($invoice);
        }

        foreach ($notes as $note) {
            $pdfs[$this->pdfName($note->issued_at, 'CN', $note->number)] = $this->documents->creditNotePdf($note);
        }

        $payoutIds = $invoices->pluck('stripe_payout_id')->filter()->unique()->values();
        $payouts = StripePayout::query()
            ->where(function ($query) use ($start, $end, $payoutIds) {
                $query->where('paid_at', '>=', $start)->where('paid_at', '<', $end);

                if ($payoutIds->isNotEmpty()) {
                    $query->orWhereIn('stripe_payout_id', $payoutIds);
                }
            })
            ->orderBy('id')
            ->get();

        $files = [
            [
                'name' => 'invoices_'.$stamp.'.zip',
                'contents' => $this->zipBytes($pdfs),
                'mime' => 'application/zip',
            ],
            [
                'name' => 'sales_ledger_'.$stamp.'.csv',
                'contents' => $this->ledger($invoices, $notes),
                'mime' => 'text/csv',
            ],
            [
                'name' => 'nra_audit_'.$stamp.'.xml',
                'contents' => $this->audit($settings, $year, $month, $invoices, $notes),
                'mime' => 'application/xml',
            ],
            [
                'name' => 'stripe_payouts_'.$stamp.'.csv',
                'contents' => $this->payouts($payouts),
                'mime' => 'text/csv',
            ],
        ];

        $gross = (int) $invoices->sum('gross_cents') - (int) $notes->sum('gross_cents');
        $vat = (int) $invoices->sum('vat_cents') - (int) $notes->sum('vat_cents');
        $fees = (int) $invoices->sum('stripe_fee_cents');
        $netPayouts = (int) $payouts->sum('net_cents');
        $body = $settings->company_name.' - Accounting Package - '.sprintf('%04d-%02d', $year, $month)."\n\n"
            .'Total gross: '.Money::euros($gross)."\n"
            .'Total VAT: '.Money::euros($vat)."\n"
            .'Total Stripe fees: '.Money::euros($fees)."\n"
            .'Total net payouts: '.Money::euros($netPayouts)."\n"
            .'Invoices: '.$invoices->count()."\n\n"
            .'The XML follows the public Annex 38 field names. It is not an NRA-certified file.';

        return ['files' => $files, 'body' => $body];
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

    private function pdfName(mixed $issuedAt, string $kind, string $number): string
    {
        $date = $issuedAt?->timezone('Europe/Sofia')->format('Y-m-d') ?? now()->format('Y-m-d');

        return $date.'_'.$kind.'-'.$number.'.pdf';
    }

    /** @param  Collection<int, Invoice>  $invoices
     * @param  Collection<int, CreditNote>  $notes
     */
    private function ledger($invoices, $notes): string
    {
        $rows = [[
            'Invoice Number', 'Type', 'Issue Date', 'Tax Event Date', 'Customer Type', 'Customer Name',
            'EIK', 'VAT Number', 'Country', 'Net Amount (EUR)', 'VAT Rate', 'VAT Amount (EUR)',
            'Gross Amount (EUR)', 'Stripe PaymentIntent ID', 'Stripe Charge ID', 'Stripe Fee', 'Stripe Payout ID',
        ]];

        foreach ($invoices as $invoice) {
            $rows[] = [
                $invoice->number,
                'Invoice',
                $invoice->issue_date?->format('Y-m-d'),
                $invoice->tax_event_date?->format('Y-m-d'),
                strtoupper((string) $invoice->customer_type),
                $invoice->customer_name,
                $invoice->customer_eik,
                $invoice->customer_vat_number,
                $invoice->customer_country,
                Money::amount($invoice->net_cents),
                $invoice->vat_rate,
                Money::amount($invoice->vat_cents),
                Money::amount($invoice->gross_cents),
                $invoice->stripe_payment_intent_id,
                $invoice->stripe_charge_id,
                $invoice->stripe_fee_cents === null ? '' : Money::amount((int) $invoice->stripe_fee_cents),
                $invoice->stripe_payout_id,
            ];
        }

        foreach ($notes as $note) {
            $invoice = $note->invoice;
            $rows[] = [
                $note->number,
                'Credit note',
                $note->issue_date?->format('Y-m-d'),
                $note->issue_date?->format('Y-m-d'),
                strtoupper((string) $invoice->customer_type),
                $invoice->customer_name,
                $invoice->customer_eik,
                $invoice->customer_vat_number,
                $invoice->customer_country,
                Money::amount($note->net_cents),
                $note->vat_rate,
                Money::amount($note->vat_cents),
                Money::amount($note->gross_cents),
                $invoice->stripe_payment_intent_id,
                $note->stripe_charge_id,
                '',
                $invoice->stripe_payout_id,
            ];
        }

        return $this->csv($rows);
    }

    /** @param  Collection<int, StripePayout>  $payouts */
    private function payouts($payouts): string
    {
        $rows = [['Payout ID', 'Gross Sales (EUR)', 'Stripe Fees (EUR)', 'Net Deposit (EUR)', 'Paid At']];

        foreach ($payouts as $payout) {
            $rows[] = [
                $payout->stripe_payout_id,
                Money::amount((int) $payout->gross_cents),
                Money::amount((int) $payout->fee_cents),
                Money::amount((int) $payout->net_cents),
                $payout->paid_at?->timezone('Europe/Sofia')->format('Y-m-d H:i:s'),
            ];
        }

        return $this->csv($rows);
    }

    /**
     * Field names follow the public NRA Annex 38 shape. This file is not a certified submission.
     *
     * @param  Collection<int, Invoice>  $invoices
     * @param  Collection<int, CreditNote>  $notes
     */
    private function audit(CompanySetting $settings, int $year, int $month, $invoices, $notes): string
    {
        $domain = parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost';
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n<audit>\n";
        $xml .= $this->tag('eik', (string) $settings->company_eik);
        $xml .= $this->tag('e_shop_n', (string) $settings->nra_eshop_number);
        $xml .= $this->tag('domain', $domain);
        $xml .= $this->tag('creation_date', now()->timezone('Europe/Sofia')->format('Y-m-d'));
        $xml .= $this->tag('mon', sprintf('%02d', $month));
        $xml .= $this->tag('god', (string) $year);

        $ordinal = 1;

        foreach ($invoices as $invoice) {
            $xml .= $this->order($ordinal++, $invoice->number, $invoice->issue_date?->format('Y-m-d'), $invoice->net_cents, (int) $invoice->vat_rate, $invoice->vat_cents, $invoice->gross_cents, (string) $settings->virtual_pos_number, (string) ($invoice->stripe_charge_id ?: $invoice->stripe_payment_intent_id));
        }

        foreach ($notes as $note) {
            $xml .= $this->order($ordinal++, $note->number, $note->issue_date?->format('Y-m-d'), -$note->net_cents, (int) $note->vat_rate, -$note->vat_cents, -$note->gross_cents, (string) $settings->virtual_pos_number, (string) $note->stripe_charge_id);
        }

        return $xml."</audit>\n";
    }

    private function order(int $ordinal, string $number, ?string $date, int $net, int $rate, int $vat, int $gross, string $pos, string $transaction): string
    {
        $art = '<art>'
            .$this->tag('art_name', FiscalDocument::LINE)
            .$this->tag('art_quant', '1')
            .$this->tag('art_price', Money::amount($net))
            .$this->tag('art_vat_rate', (string) $rate)
            .$this->tag('art_vat', Money::amount($vat))
            .$this->tag('art_sum', Money::amount($gross))
            ."</art>\n";

        return "<orderenum>\n"
            .$this->tag('ord_n', (string) $ordinal)
            .$this->tag('doc_n', $number)
            .$this->tag('doc_date', (string) $date)
            .$art
            .$this->tag('ord_total1', Money::amount($net))
            .$this->tag('ord_vat', Money::amount($vat))
            .$this->tag('ord_total2', Money::amount($gross))
            .$this->tag('paym', '2')
            .$this->tag('pos_n', $pos)
            .$this->tag('trans_n', $transaction)
            ."</orderenum>\n";
    }

    private function tag(string $name, string $value): string
    {
        return '<'.$name.'>'.htmlspecialchars($value, ENT_XML1).'</'.$name.">\n";
    }

    /** @param  list<list<mixed>>  $rows */
    private function csv(array $rows): string
    {
        $handle = fopen('php://temp', 'r+');

        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }

        rewind($handle);
        $csv = stream_get_contents($handle) ?: '';
        fclose($handle);

        return $csv;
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
    private function writeZip(string $path, array $files): void
    {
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
    }

    /** @param  list<array{contents: string}>  $files */
    private function bytes(array $files): int
    {
        return array_sum(array_map(fn (array $file) => strlen($file['contents']), $files));
    }
}
