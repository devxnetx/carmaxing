<?php

namespace App\Services;

use App\Models\ScheduleEntry;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ScheduleCalendar
{
    /**
     * Events overlapping the visible grid, with money counted on a tighter window.
     * A month counts an item only in the month it starts, so a span into the next
     * month does not add the same cost again. A week counts anything that overlaps it.
     *
     * @return array{events: array<int, array<string, mixed>>, totals: array<int, array{currency: string, cents: int, label: string}>, totals_label: string, paid_label: string}
     */
    public function summaryBetween(
        string $startDate,
        string $endExclusive,
        ?string $countStartDate = null,
        ?string $countEndExclusive = null,
        string $view = 'month',
    ): array {
        $rangeStart = Carbon::createFromFormat('Y-m-d', $startDate)->startOfDay();
        $rangeEnd = Carbon::createFromFormat('Y-m-d', $endExclusive)->subDay()->startOfDay();
        $countStart = Carbon::createFromFormat('Y-m-d', $countStartDate ?: $startDate)->startOfDay();
        $countEnd = Carbon::createFromFormat('Y-m-d', $countEndExclusive ?: $endExclusive)->startOfDay();
        $totals = [];
        $paid = [];
        $events = [];

        if ($rangeEnd->lt($rangeStart)) {
            return $this->emptyFeed();
        }

        ScheduleEntry::query()->orderBy('id')->each(function (ScheduleEntry $entry) use ($rangeStart, $rangeEnd, $countStart, $countEnd, $view, &$events, &$totals, &$paid) {
            foreach ($this->occurrences($entry, $rangeStart, $rangeEnd) as $occurrence) {
                $counts = $this->counts($occurrence['start'], $occurrence['end'], $countStart, $countEnd, $view);
                $complete = $entry->isCompleteOn($occurrence['start']->toDateString());
                $events[] = $this->payload($entry, $occurrence['start'], $occurrence['end'], $counts, $complete);

                if ($counts && $entry->amount_cents !== null) {
                    $totals[$entry->currency] = ($totals[$entry->currency] ?? 0) + $entry->amount_cents;

                    if ($complete) {
                        $paid[$entry->currency] = ($paid[$entry->currency] ?? 0) + $entry->amount_cents;
                    }
                }
            }
        });

        ksort($totals);
        ksort($paid);

        return [
            'events' => $events,
            'totals' => collect($totals)->map(fn (int $cents, string $currency) => [
                'currency' => $currency,
                'cents' => $cents,
                'label' => ScheduleEntry::moneyLabel($cents, $currency),
            ])->values()->all(),
            'totals_label' => $this->totalsLabel($totals),
            'paid_label' => $this->totalsLabel($paid),
        ];
    }

    /**
     * @return array{events: array<int, mixed>, totals: array<int, mixed>, totals_label: string, paid_label: string}
     */
    private function emptyFeed(): array
    {
        return [
            'events' => [],
            'totals' => [],
            'totals_label' => '€0.00',
            'paid_label' => '€0.00',
        ];
    }

    private function counts(Carbon $start, Carbon $end, Carbon $countStart, Carbon $countEnd, string $view): bool
    {
        if ($view === 'week') {
            return $start->lt($countEnd) && $end->gte($countStart);
        }

        return $start->gte($countStart) && $start->lt($countEnd);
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
    private function payload(ScheduleEntry $entry, Carbon $start, Carbon $end, bool $counts, bool $complete): array
    {
        $title = $entry->title;

        if ($entry->amount_cents !== null) {
            $title .= ' · '.ScheduleEntry::moneyLabel($entry->amount_cents, $entry->currency);
        }

        if ($complete) {
            $title = '✓ '.$title;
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
            'classNames' => $complete ? ['is-complete'] : [],
            'extendedProps' => [
                'entryId' => $entry->id,
                'type' => $entry->type,
                'name' => $entry->title,
                'description' => $entry->description,
                'amount' => $entry->amount_cents === null ? null : Money::amount($entry->amount_cents),
                'currency' => $entry->currency,
                'color' => $entry->color(),
                'startsOn' => $start->toDateString(),
                'endsOn' => $end->toDateString(),
                'repeatsMonthly' => $entry->repeats_monthly,
                'completed' => $complete,
                'counts' => $counts,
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
