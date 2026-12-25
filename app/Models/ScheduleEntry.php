<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

class ScheduleEntry extends Model
{
    public const EVENT = 'event';

    public const EXPENSE = 'expense';

    public const PALETTE = [
        '#1d4ed8',
        '#0f766e',
        '#b45309',
        '#7c3aed',
        '#be123c',
        '#0369a1',
        '#15803d',
        '#c2410c',
        '#4338ca',
        '#a16207',
        '#0e7490',
        '#9d174d',
    ];

    protected $fillable = [
        'type',
        'title',
        'description',
        'amount_cents',
        'currency',
        'color',
        'starts_on',
        'ends_on',
        'repeats_monthly',
        'completed_keys',
    ];

    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'repeats_monthly' => 'boolean',
            'completed_keys' => 'array',
        ];
    }

    public function color(): string
    {
        $color = strtolower((string) $this->color);

        return preg_match('/^#[0-9a-f]{6}$/', $color) === 1 ? $color : self::PALETTE[0];
    }

    public function isCompleteOn(string $date): bool
    {
        return in_array($date, $this->completed_keys ?? [], true);
    }

    public static function moneyLabel(int $cents, string $currency): string
    {
        $amount = Money::amount($cents);

        return $currency === 'USD' ? '$'.$amount : '€'.$amount;
    }
}
