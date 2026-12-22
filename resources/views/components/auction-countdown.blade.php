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
        $labels = [
            'days' => __('messages.auction_days'),
            'hours' => __('messages.auction_hours'),
            'minutes' => __('messages.auction_minutes'),
            'seconds' => __('messages.auction_seconds'),
        ];
        $sizeClass = $size === 'view' ? 'auction-clock--view' : 'auction-clock--card';
        $plainCountdown = $secondsLeft > 0
            ? $parts['days'].' '.$labels['days'].' '.((int) $parts['hours']).' '.$labels['hours'].' '.((int) $parts['minutes']).' '.$labels['minutes'].' '.((int) $parts['seconds']).' '.$labels['seconds']
            : __('messages.auction_countdown_ended');
    @endphp
    @if($size === 'plain')
        @if($secondsLeft > 0)
            <span
                class="auction-clock-plain"
                data-auction-clock
                x-data="auctionCountdown(@js($listing->auction_ends_at->toIso8601String()))"
                x-text="ended ? @js(__('messages.auction_countdown_ended')) : [Number(days), @js($labels['days']), Number(hours), @js($labels['hours']), Number(minutes), @js($labels['minutes']), Number(seconds), @js($labels['seconds'])].join(' ')"
            >{{ $plainCountdown }}</span>
        @else
            <span class="auction-clock-plain">{{ $plainCountdown }}</span>
        @endif
    @elseif($secondsLeft > 0)
        <div
            class="auction-clock {{ $sizeClass }}"
            data-auction-clock
            x-data="auctionCountdown(@js($listing->auction_ends_at->toIso8601String()))"
        >
            <div class="auction-clock-units" x-show="!ended">
                @foreach($labels as $unit => $label)
                    <div class="auction-clock-unit">
                        <div class="auction-clock-num" x-text="{{ $unit }}">{{ $parts[$unit] }}</div>
                        <div class="auction-clock-label">{{ $label }}</div>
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
            display: flex;
            flex-wrap: wrap;
            align-items: flex-start;
            gap: 4px;
        }
        .auction-clock--view .auction-clock-units {
            gap: 8px;
        }
        @media (min-width: 1024px) {
            .auction-clock-units {
                justify-content: center;
            }
        }
        .auction-clock--view {
            margin-bottom: 12px;
        }
        .auction-clock-unit {
            display: flex;
            flex-direction: column;
            align-items: center;
        }
        .auction-clock-num {
            color: #ffffff;
            background: #111827;
            border: 1px solid #d4af37;
            border-radius: 6px;
            font-weight: 700;
            font-variant-numeric: tabular-nums;
            line-height: 1;
            text-align: center;
            box-sizing: border-box;
        }
        .auction-clock--card .auction-clock-num {
            min-width: 1.75rem;
            padding: 4px 3px;
            font-size: 12px;
        }
        .auction-clock--view .auction-clock-num {
            min-width: 3.25rem;
            padding: 10px 8px;
            font-size: 24px;
            border-width: 2px;
            border-radius: 8px;
        }
        .auction-clock-label {
            margin-top: 2px;
            color: var(--color-text-muted);
            line-height: 1.1;
            text-align: center;
            white-space: nowrap;
        }
        .auction-clock--card .auction-clock-label {
            font-size: 9px;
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
