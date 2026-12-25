<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanySetting extends Model
{
    public const BANK_STRIPE = 'stripe';

    public const BANK_MANUAL = 'manual';

    public const BANK_OFF = 'off';

    protected $fillable = [
        'company_name',
        'company_eik',
        'company_vat_number',
        'company_mol',
        'company_address',
        'company_bank_name',
        'company_iban',
        'bank_transfer_mode',
        'vat_enabled',
        'vat_from',
        'vat_rate',
        'nra_eshop_number',
        'virtual_pos_number',
        'accountant_email',
        'auto_send_monthly_report',
    ];

    protected function casts(): array
    {
        return [
            'vat_enabled' => 'boolean',
            'vat_from' => 'date',
            'vat_rate' => 'integer',
            'auto_send_monthly_report' => 'boolean',
        ];
    }

    public static function current(): self
    {
        return static::query()->firstOrCreate([], [
            'company_name' => 'CARMAXING',
            'vat_rate' => 20,
            'accountant_email' => 'zgdevv@gmail.com',
            'auto_send_monthly_report' => true,
        ]);
    }

    /** VAT is charged from the registration date on, so the switch can be turned on in advance. */
    public function chargesVat(): bool
    {
        if (! $this->vat_enabled) {
            return false;
        }

        return $this->vat_from === null
            || $this->vat_from->toDateString() <= now('Europe/Sofia')->toDateString();
    }

    public function rate(): int
    {
        return $this->chargesVat() ? (int) $this->vat_rate : 0;
    }

    /** Stripe test keys move no real money, so their documents must stay out of the real books. */
    public static function testMode(): bool
    {
        return preg_match('/^(sk|rk)_test_/', (string) config('services.stripe.secret')) === 1;
    }

    /**
     * Details that the law wants on the documents and that are still empty.
     *
     * @return list<string>
     */
    public function missing(string $paymentMethod = WalletTopup::CARD): array
    {
        $required = ['company_name', 'company_eik', 'company_mol', 'company_address'];

        if ($this->chargesVat()) {
            $required[] = 'company_vat_number';
        }

        if ($paymentMethod === WalletTopup::CARD) {
            $required[] = 'nra_eshop_number';
            $required[] = 'virtual_pos_number';
        } elseif ($this->bank_transfer_mode === self::BANK_MANUAL) {
            $required[] = 'company_iban';
        }

        return array_values(array_filter($required, fn (string $field) => trim((string) $this->{$field}) === ''));
    }

    public function accepts(string $paymentMethod): bool
    {
        if ($paymentMethod === WalletTopup::BANK_TRANSFER && $this->bank_transfer_mode === self::BANK_OFF) {
            return false;
        }

        return self::testMode() || $this->missing($paymentMethod) === [];
    }

    /** @return array{net: int, vat: int, gross: int, rate: int} */
    public function quote(int $netCents): array
    {
        $rate = $this->rate();
        $vat = (int) round($netCents * $rate / 100);

        return [
            'net' => $netCents,
            'vat' => $vat,
            'gross' => $netCents + $vat,
            'rate' => $rate,
        ];
    }

    /**
     * Copied onto every document when it is issued, so later changes here never rewrite an old invoice.
     *
     * @return array{name: string, address: string, eik: string, vat: string, mol: string, bank: string, iban: string, eshop: string, pos: string}
     */
    public function seller(): array
    {
        return [
            'name' => $this->company_name ?: (string) config('invoicing.seller.name', 'CARMAXING'),
            'address' => (string) $this->company_address,
            'eik' => (string) $this->company_eik,
            'vat' => $this->chargesVat() ? (string) $this->company_vat_number : '',
            'mol' => (string) $this->company_mol,
            'bank' => (string) $this->company_bank_name,
            'iban' => (string) $this->company_iban,
            'eshop' => (string) $this->nra_eshop_number,
            'pos' => (string) $this->virtual_pos_number,
        ];
    }
}
