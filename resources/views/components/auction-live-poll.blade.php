@once
    @if(trim($slot))
        {!! $slot !!}
    @endif
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const nodes = [...document.querySelectorAll('[data-auction-live]')];
            if (!nodes.length) {
                return;
            }
            const tick = () => {
                nodes.forEach((node) => {
                    if (node.dataset.auctionStopped === '1' || !node.dataset.auctionUrl) {
                        return;
                    }
                    fetch(node.dataset.auctionUrl, { headers: { Accept: 'application/json' } })
                        .then((response) => (response.ok ? response.json() : Promise.reject()))
                        .then((data) => {
                            const price = node.querySelector('[data-auction-price]');
                            const bgn = node.querySelector('[data-auction-bgn]');
                            if (price && data.price_label) {
                                price.textContent = data.price_label;
                            }
                            if (bgn && data.price_bgn_label) {
                                bgn.textContent = data.price_bgn_label;
                            }
                            const ends = data.auction && data.auction.ends_at;
                            const clock = node.querySelector('[data-auction-clock]');
                            if (clock && ends) {
                                clock.dispatchEvent(new CustomEvent('auction-ends', { detail: ends }));
                            }
                            if (!data.poll_interval_ms) {
                                node.dataset.auctionStopped = '1';
                            }
                        })
                        .catch(() => {});
                });
            };
            tick();
            setInterval(tick, 5000);
        });
    </script>
@endonce
