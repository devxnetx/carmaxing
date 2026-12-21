<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanySetting extends Model
{
    protected $fillable = [
        'company_name',
        'company_eik',
        'company_vat_number',
        'company_mol',
        'company_address',
        'company_bank_name',
        'company_iban',
        'vat_enabled',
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

    public function rate(): int
    {
        return $this->vat_enabled ? (int) $this->vat_rate : 0;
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

    /** @return array{name: string, address: string, eik: string, vat: string, mol: string, bank: string, iban: string} */
    public function seller(): array
    {
        return [
            'name' => $this->company_name ?: (string) config('invoicing.seller.name', 'CARMAXING'),
            'address' => (string) $this->company_address,
            'eik' => (string) $this->company_eik,
            'vat' => (string) $this->company_vat_number,
            'mol' => (string) $this->company_mol,
            'bank' => (string) $this->company_bank_name,
            'iban' => (string) $this->company_iban,
        ];
    }
}
