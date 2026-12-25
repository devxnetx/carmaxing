<?php

namespace App\Services\Accounting;

use App\Models\CompanySetting;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\StripeAlert;
use App\Support\Money;

/**
 * Compares the sales of this site with the turnover that makes VAT registration mandatory.
 * It can't see income that the company has outside the site.
 */
class VatTurnover
{
    public const WARN_PERCENT = 80;

    /** @return array{year: int, turnover: int, threshold: int, percent: int} */
    public function current(): array
    {
        $year = now('Europe/Sofia')->year;
        $range = [$year.'-01-01', $year.'-12-31'];
        $sold = (int) Invoice::query()
            ->whereDate('tax_event_date', '>=', $range[0])
            ->whereDate('tax_event_date', '<=', $range[1])
            ->where('is_sample', false)
            ->where('is_test', false)
            ->sum('net_cents');
        $returned = (int) CreditNote::query()
            ->whereDate('issue_date', '>=', $range[0])
            ->whereDate('issue_date', '<=', $range[1])
            ->where('is_test', false)
            ->sum('net_cents');
        $turnover = max(0, $sold - $returned);
        $threshold = $this->threshold($year);

        return [
            'year' => $year,
            'turnover' => $turnover,
            'threshold' => $threshold,
            'percent' => (int) floor($turnover * 100 / $threshold),
        ];
    }

    public function threshold(int $year): int
    {
        $rows = (array) config('invoicing.vat_thresholds');
        ksort($rows);

        return (int) ($rows[$year] ?? ($year < array_key_first($rows) ? reset($rows) : end($rows)));
    }

    /** One message at 80% and one when the limit is passed. After that there are 7 days to register. */
    public function warn(): void
    {
        if (CompanySetting::current()->vat_enabled) {
            return;
        }

        $now = $this->current();
        $numbers = Money::euros($now['turnover']).' от '.Money::euros($now['threshold']).' за '.$now['year'].' г.';

        if ($now['turnover'] > $now['threshold']) {
            StripeAlert::notify('vat_threshold_passed', (string) $now['year'], 'Оборотът мина прага за ДДС: '.$numbers.' Подайте заявление за регистрация в НАП до 7 дни и включете ДДС в админа от датата на регистрация.');
        } elseif ($now['percent'] >= self::WARN_PERCENT) {
            StripeAlert::notify('vat_threshold_close', (string) $now['year'], 'Оборотът наближава прага за ДДС: '.$numbers.' Говорете със счетоводителя за регистрацията.');
        }
    }
}
