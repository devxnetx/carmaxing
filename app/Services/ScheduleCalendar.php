<?php

namespace App\Services;

use App\Models\ScheduleEntry;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ScheduleCalendar
{
    /**
     * Events that overlap a visible calendar range.
     * `$endExclusive` is the day after the last visible day, matching FullCalendar.
     * A multi-day item counts once. A monthly item counts once for each month on screen.
     *
     * @return array{events: array<int, array<string, mixed>>, totals: array<int, array{currency: string, cents: int, label: string}>, totals_label: string}
     */
    public function summaryBetween(string $startDate, string $endExclusive): array
    {
        $rangeStart = Carbon::createFromFormat('Y-m-d', $startDate)->startOfDay();
        $rangeEnd = Carbon::createFromFormat('Y-m-d', $endExclusive)->subDay()->startOfDay();
        $totals = [];
        $events = [];

        if ($rangeEnd->lt($rangeStart)) {
            return [
                'events' => [],
                'totals' => [],
                'totals_label' => '€0.00',
            ];
        }

        ScheduleEntry::query()->orderBy('id')->each(function (ScheduleEntry $entry) use ($rangeStart, $rangeEnd, &$events, &$totals) {
            foreach ($this->occurrences($entry, $rangeStart, $rangeEnd) as $occurrence) {
                $events[] = $this->payload($entry, $occurrence['start'], $occurrence['end']);

                if ($entry->amount_cents !== null) {
                    $totals[$entry->currency] = ($totals[$entry->currency] ?? 0) + $entry->amount_cents;
                }
            }
        });

        ksort($totals);

        return [
            'events' => $events,
            'totals' => collect($totals)->map(fn (int $cents, string $currency) => [
                'currency' => $currency,
                'cents' => $cents,
                'label' => ScheduleEntry::moneyLabel($cents, $currency),
            ])->values()->all(),
            'totals_label' => $this->totalsLabel($totals),
        ];
    }

    /**
     * @return array<int, array{start: Carbon, end: Carbon}>
     */
    private function occurrences(ScheduleEntry $entry, Carbon $rangeStart, Carbon $rangeEnd): array
    {
        if (! $entry->repeats_monthly) {
            $start = $entry->starts_on->copy()->startOfDay();
            $end = $entry->ends_on->copy()->startOfDay();

            return $start->lte($rangeEnd) && $end->gte($rangeStart)
                ? [['start' => $start, 'end' => $end]]
                : [];
        }

        $found = [];
        $cursor = $rangeStart->copy()->startOfMonth();
        $lastMonth = $rangeEnd->copy()->startOfMonth();
        $startDay = (int) $entry->starts_on->format('j');
        $endDay = (int) $entry->ends_on->format('j');

        while ($cursor->lte($lastMonth)) {
            $start = $this->dayInMonth($cursor, $startDay);
            $end = $this->dayInMonth($cursor, $endDay);

            if ($end->lt($start)) {
                $end = $start->copy();
            }

            if ($start->lte($rangeEnd) && $end->gte($rangeStart)) {
                $found[] = ['start' => $start, 'end' => $end];
            }

            $cursor = $cursor->copy()->addMonth();
        }

        return $found;
    }

    private function dayInMonth(Carbon $month, int $day): Carbon
    {
        return $month->copy()->day(min($day, $month->daysInMonth))->startOfDay();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(ScheduleEntry $entry, Carbon $start, Carbon $end): array
    {
        $title = $entry->title;

        if ($entry->amount_cents !== null) {
            $title .= ' · '.ScheduleEntry::moneyLabel($entry->amount_cents, $entry->currency);
        }

        return [
            'id' => $entry->repeats_monthly ? $entry->id.'-'.$start->format('Y-m') : (string) $entry->id,
            'title' => $title,
            'start' => $start->toDateString(),
            'end' => $end->copy()->addDay()->toDateString(),
            'allDay' => true,
            'backgroundColor' => $entry->color(),
            'borderColor' => $entry->color(),
            'textColor' => '#ffffff',
            'extendedProps' => [
                'entryId' => $entry->id,
                'type' => $entry->type,
                'name' => $entry->title,
                'description' => $entry->description,
                'amount' => $entry->amount_cents === null ? null : Money::amount($entry->amount_cents),
                'currency' => $entry->currency,
                'startsOn' => $start->toDateString(),
                'endsOn' => $end->toDateString(),
                'repeatsMonthly' => $entry->repeats_monthly,
            ],
        ];
    }

    /**
     * @param  array<string, int>  $totals
     */
    private function totalsLabel(array $totals): string
    {
        if ($totals === []) {
            return '€0.00';
        }

        return Collection::make($totals)
            ->map(fn (int $cents, string $currency) => ScheduleEntry::moneyLabel($cents, $currency))
            ->implode(' · ');
    }
}
