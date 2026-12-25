@props(['listing', 'size' => 'card'])

@if($listing->isAuction() && $listing->auction_ends_at)
    @php
        $secondsLeft = $listing->auction_ends_at->isFuture()
            ? (int) abs(now()->diffInSeconds($listing->auction_ends_at))
            : 0;
        $parts = [
            'days' => (string) intdiv($secondsLeft, 86400),
            'hours' => str_pad((string) intdiv($secondsLeft % 86400, 3600), 2, '0', STR_PAD_LEFT),
            'minutes' => str_pad((string) intdiv($secondsLeft % 3600, 60), 2, '0', STR_PAD_LEFT),
            'seconds' => str_pad((string) ($secondsLeft % 60), 2, '0', STR_PAD_LEFT),
        ];
        // One and many: "1 day", "2 days".
        $labels = [];
        foreach (array_keys($parts) as $unit) {
            $labels[$unit] = [__('messages.auction_'.$unit.'_one'), __('messages.auction_'.$unit)];
        }
        $label = fn (string $unit) => $labels[$unit][(int) $parts[$unit] === 1 ? 0 : 1];
        $shortLabels = [
            'days' => $labels['days'],
            'hours' => array_fill(0, 2, __('messages.auction_hours_short')),
            'minutes' => array_fill(0, 2, __('messages.auction_minutes_short')),
            'seconds' => array_fill(0, 2, __('messages.auction_seconds_short')),
        ];
        // The two biggest units are enough on a card.
        $shortUnits = match (true) {
            $secondsLeft >= 86400 => ['days', 'hours'],
            $secondsLeft >= 3600 => ['hours', 'minutes'],
            default => ['minutes', 'seconds'],
        };
        $shortCountdown = collect($shortUnits)
            ->map(fn ($unit) => ((int) $parts[$unit]).' '.$shortLabels[$unit][(int) $parts[$unit] === 1 ? 0 : 1])
            ->implode(' ');
        $plainCountdown = $secondsLeft > 0
            ? __('messages.auction_ends_in').' '.collect(array_keys($parts))->map(fn ($unit) => ((int) $parts[$unit]).' '.$label($unit))->implode(' ')
            : __('messages.auction_countdown_ended');
    @endphp
    @if($size === 'plain')
        @if($secondsLeft > 0)
            <span
                class="auction-clock-plain"
                data-auction-clock
                x-data="auctionCountdown(@js($listing->auction_ends_at->toIso8601String()))"
                x-text="ended ? @js(__('messages.auction_countdown_ended')) : @js(__('messages.auction_ends_in')) + ' ' + full(@js($labels))"
            >{{ $plainCountdown }}</span>
        @else
            <span class="auction-clock-plain">{{ $plainCountdown }}</span>
        @endif
    @elseif($size === 'card')
        <span
            class="auction-clock auction-clock--card"
            title="{{ $plainCountdown }}"
            data-auction-clock
            x-data="auctionCountdown(@js($listing->auction_ends_at->toIso8601String()))"
        >
            @if($secondsLeft > 0)
                <span x-text="ended ? @js(__('messages.auction_countdown_ended')) : @js(__('messages.auction_ends_in'))">{{ __('messages.auction_ends_in') }}</span>
                <strong x-show="!ended" x-text="short(@js($shortLabels))">{{ $shortCountdown }}</strong>
            @else
                <span>{{ $plainCountdown }}</span>
            @endif
        </span>
    @elseif($secondsLeft > 0)
        <div
            class="auction-clock auction-clock--view"
            data-auction-clock
            x-data="auctionCountdown(@js($listing->auction_ends_at->toIso8601String()))"
        >
            <p class="auction-clock-caption" x-show="!ended">{{ __('messages.auction_ends_in') }}</p>
            <div class="auction-clock-units" x-show="!ended">
                @foreach($labels as $unit => $forms)
                    <div class="auction-clock-unit">
                        <div class="auction-clock-num" x-text="{{ $unit }}">{{ $parts[$unit] }}</div>
                        <div class="auction-clock-label" x-text="word('{{ $unit }}', @js($labels))">{{ $label($unit) }}</div>
                    </div>
                @endforeach
            </div>
            <p class="auction-clock-ended" x-show="ended" x-cloak>{{ __('messages.auction_countdown_ended') }}</p>
        </div>
    @else
        <p class="auction-clock-ended">{{ __('messages.auction_countdown_ended') }}</p>
    @endif
@endif
@once
    <style>
        .auction-clock-units {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 8px;
        }
        .auction-clock--view {
            margin-bottom: 12px;
        }
        .auction-clock--card {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
        }
        .auction-clock--card strong {
            color: var(--color-text);
            font-weight: 700;
        }
        .auction-clock-caption {
            margin: 0 0 6px;
            font-size: 13px;
            line-height: 18px;
            color: var(--color-text-muted);
        }
        .auction-clock-unit {
            display: flex;
            min-width: 0;
            flex-direction: column;
            align-items: stretch;
        }
        .auction-clock-num {
            color: var(--color-text);
            background: var(--color-surface-3);
            border: 1px solid var(--color-border);
            border-radius: 10px;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            line-height: 1;
            text-align: center;
            box-sizing: border-box;
        }
        .auction-clock--view .auction-clock-num {
            width: 100%;
            padding: 10px 8px;
            font-size: 24px;
        }
        .auction-clock-label {
            margin-top: 2px;
            color: var(--color-text-muted);
            line-height: 1.1;
            text-align: center;
            white-space: nowrap;
        }
        .auction-clock--view .auction-clock-label {
            margin-top: 4px;
            font-size: 12px;
        }
        .auction-clock-plain {
            flex: 0 1 auto;
            max-width: 70%;
            text-align: right;
            font-size: 12px;
            line-height: 1.35;
            color: var(--color-text-muted);
            font-variant-numeric: tabular-nums;
        }
        .auction-clock-ended {
            margin: 0;
            font-size: 14px;
            font-weight: 600;
            color: var(--color-text-muted);
        }
        .auction-bid-row {
            display: flex;
            align-items: stretch;
            gap: 8px;
        }
        .auction-bid-row .input {
            flex: 1 1 auto;
            width: auto;
            min-width: 0;
        }
        .auction-bid-row .btn-primary {
            flex: 0 0 auto;
            white-space: nowrap;
        }
    </style>
    <script>
        document.addEventListener('alpine:init', () => {
            Alpine.data('auctionCountdown', (endsAt) => ({
                endsAt,
                days: '',
                hours: '',
                minutes: '',
                seconds: '',
                ended: false,
                timer: null,
                tick() {
                    const end = Date.parse(this.endsAt);
                    const diff = end - Date.now();
                    if (!Number.isFinite(end) || diff <= 0) {
                        this.ended = true;
                        clearInterval(this.timer);
                        this.timer = null;
                        return;
                    }
                    this.ended = false;
                    const pad = (value) => String(value).padStart(2, '0');
                    this.days = String(Math.floor(diff / 86400000));
                    this.hours = pad(Math.floor((diff % 86400000) / 3600000));
                    this.minutes = pad(Math.floor((diff % 3600000) / 60000));
                    this.seconds = pad(Math.floor((diff % 60000) / 1000));
                    if (!this.timer) {
                        this.timer = setInterval(() => this.tick(), 1000);
                    }
                },
                word(unit, labels) {
                    return labels[unit][Number(this[unit]) === 1 ? 0 : 1];
                },
                full(labels) {
                    return ['days', 'hours', 'minutes', 'seconds']
                        .map((unit) => `${Number(this[unit])} ${this.word(unit, labels)}`)
                        .join(' ');
                },
                short(labels) {
                    const units = Number(this.days) > 0
                        ? ['days', 'hours']
                        : Number(this.hours) > 0 ? ['hours', 'minutes'] : ['minutes', 'seconds'];

                    return units.map((unit) => `${Number(this[unit])} ${this.word(unit, labels)}`).join(' ');
                },
                init() {
                    this.$el.addEventListener('auction-ends', (event) => {
                        if (!event.detail) {
                            return;
                        }
                        this.endsAt = event.detail;
                        this.tick();
                    });
                    this.tick();
                },
                destroy() {
                    clearInterval(this.timer);
                },
            }));
        });
    </script>
@endonce
