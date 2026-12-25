<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

class ScheduleEntry extends Model
{
    public const EVENT = 'event';

    public const EXPENSE = 'expense';

    protected $fillable = [
        'type',
        'title',
        'description',
        'amount_cents',
        'currency',
        'starts_on',
        'ends_on',
        'repeats_monthly',
    ];

    protected function casts(): array
    {
        return [
            'amount_cents' => 'integer',
            'starts_on' => 'date',
            'ends_on' => 'date',
            'repeats_monthly' => 'boolean',
        ];
    }

    public function color(): string
    {
        return $this->type === self::EXPENSE ? '#b45309' : '#1d4ed8';
    }

    public static function moneyLabel(int $cents, string $currency): string
    {
        $amount = Money::amount($cents);

        return $currency === 'USD' ? '$'.$amount : '€'.$amount;
    }
}
