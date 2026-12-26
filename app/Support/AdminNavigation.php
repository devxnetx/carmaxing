<?php

namespace App\Support;

use App\Models\WalletRefund;
use Laravel\Pulse\Pulse;

class AdminNavigation
{
    public const ADMIN = 'admin';

    public const MARKETING = 'marketing';

    public const DEVELOPER = 'developer';

    public const SALES = 'sales';

    /**
     * The four admin parts. Each `url` is where that part opens.
     *
     * @return array<int, array{key: string, label: string, description: string, icon: string, url: string, items: array<int, array<string, mixed>>}>
     */
    public static function areas(): array
    {
        return [
            [
                'key' => self::ADMIN,
                'label' => __('admin.area_admin'),
                'description' => __('admin.area_admin_hint'),
                'icon' => 'dashboard',
                'url' => route('admin.dashboard'),
                'items' => [
                    ['route' => 'admin.users.index', 'label' => __('admin.nav_users'), 'icon' => 'user'],
                    ['route' => 'admin.listings.index', 'label' => __('admin.nav_listings'), 'icon' => 'list'],
                    ['route' => 'admin.catalog.index', 'label' => __('admin.nav_catalog'), 'icon' => 'car'],
                    ['route' => 'admin.reports.index', 'label' => __('admin.nav_reports'), 'icon' => 'flag'],
                ],
            ],
            [
                'key' => self::MARKETING,
                'label' => __('admin.area_marketing'),
                'description' => __('admin.area_marketing_hint'),
                'icon' => 'bell',
                'url' => route('admin.companies.index'),
                'items' => [
                    ['route' => 'admin.companies.index', 'label' => __('admin.nav_companies'), 'icon' => 'building'],
                    ['route' => 'admin.leads.index', 'label' => __('admin.nav_leads'), 'icon' => 'user'],
                    ['route' => 'admin.emailer.create', 'label' => __('admin.nav_emailer'), 'icon' => 'send'],
                    ['route' => 'admin.contact-messages.index', 'label' => __('admin.nav_contact_messages'), 'icon' => 'send'],
                    ['route' => 'admin.site-news.index', 'label' => __('admin.nav_site_news'), 'icon' => 'bell'],
                    ['route' => 'admin.emails.index', 'label' => __('emails.samples.nav'), 'icon' => 'eye'],
                    ['route' => 'admin.funnel', 'label' => __('admin.nav_funnel'), 'icon' => 'activity'],
                ],
            ],
            [
                'key' => self::DEVELOPER,
                'label' => __('admin.area_developer'),
                'description' => __('admin.area_developer_hint'),
                'icon' => 'activity',
                'url' => route('admin.imports.index'),
                'items' => [
                    ['route' => 'admin.imports.index', 'label' => __('admin.nav_imports'), 'icon' => 'share'],
                    ['route' => 'admin.settings.index', 'label' => __('admin.nav_settings'), 'icon' => 'cog'],
                    ['route' => 'admin.api-keys.index', 'label' => __('admin.nav_api_keys'), 'icon' => 'link'],
                    ['route' => 'admin.logs.index', 'label' => __('admin.nav_logs'), 'icon' => 'list'],
                    ...self::pulseItem(),
                ],
            ],
            [
                'key' => self::SALES,
                'label' => __('admin.area_sales'),
                'description' => __('admin.area_sales_hint'),
                'icon' => 'store',
                'url' => route('admin.billing.index'),
                'items' => [
                    ['route' => 'admin.billing.index', 'label' => __('admin.nav_billing'), 'icon' => 'receipt', 'group' => __('admin.group_money'), 'badge' => self::openRefunds()],
                    ['route' => 'admin.movements', 'label' => __('admin.nav_movements'), 'icon' => 'arrows-up-down'],
                    ['route' => 'admin.accounting.exports', 'label' => __('admin.nav_accounting_exports'), 'icon' => 'send'],
                    ['route' => 'admin.accounting.edit', 'label' => __('admin.nav_accounting'), 'icon' => 'building'],
                    ['route' => 'admin.sponsorships.index', 'label' => __('admin.sales_active_heading'), 'icon' => 'megaphone', 'group' => __('admin.group_sold')],
                    ['route' => 'admin.payments.index', 'label' => __('admin.sales_payments_heading'), 'icon' => 'clock'],
                    ['route' => 'admin.campaigns.index', 'label' => __('admin.nav_campaigns'), 'icon' => 'image'],
                    ['route' => 'admin.sales', 'label' => __('admin.nav_plans'), 'icon' => 'store', 'group' => __('admin.group_prices')],
                    ['route' => 'admin.listing-prices.edit', 'label' => __('admin.nav_listing_prices'), 'icon' => 'arrow-up'],
                    ['route' => 'admin.campaign-prices.edit', 'label' => __('admin.nav_campaign_prices'), 'icon' => 'cog'],
                ],
            ],
        ];
    }

    /**
     * Sidebar links for the screen you are on.
     * Outside a part, this is the list of parts.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function items(): array
    {
        $area = self::current();

        if ($area === null) {
            return array_map(fn (array $area) => [
                'key' => $area['key'],
                'url' => $area['url'],
                'label' => $area['label'],
                'icon' => $area['icon'],
            ], self::areas());
        }

        return $area['items'];
    }

    /**
     * @return array{key: string, label: string, description: string, icon: string, url: string, items: array<int, array<string, mixed>>}|null
     */
    public static function current(): ?array
    {
        $key = self::currentKey();

        if ($key === null) {
            return null;
        }

        foreach (self::areas() as $area) {
            if ($area['key'] === $key) {
                return $area;
            }
        }

        return null;
    }

    public static function currentKey(): ?string
    {
        $name = request()->route()?->getName();

        if (! is_string($name) || ! str_starts_with($name, 'admin.') || $name === 'admin.home') {
            return null;
        }

        if ($name === 'admin.dashboard') {
            return self::ADMIN;
        }

        foreach (self::routeAreas() as $prefix => $key) {
            if ($name === $prefix || str_starts_with($name, $prefix.'.')) {
                return $key;
            }
        }

        return null;
    }

    public static function href(array $link): string
    {
        if (isset($link['url'])) {
            return $link['url'];
        }

        return route($link['route'], $link['params'] ?? []);
    }

    public static function isActive(array $link): bool
    {
        if (isset($link['key']) && ! isset($link['route']) && ! isset($link['path'])) {
            return self::currentKey() === $link['key'];
        }

        if (isset($link['path'])) {
            return request()->is($link['path'].'*');
        }

        if (! isset($link['route'])) {
            return false;
        }

        $route = $link['route'];
        $pattern = str_ends_with($route, '.index')
            ? str_replace('.index', '.*', $route)
            : $route;

        $matches = request()->routeIs($pattern) || request()->routeIs($route) || request()->routeIs($route.'.*');

        if (! $matches) {
            return false;
        }

        if (! isset($link['params']['area'])) {
            return true;
        }

        $current = request()->route('area');
        $expected = $link['params']['area'];

        if ($expected === self::ADMIN) {
            return $current === null || $current === self::ADMIN;
        }

        return $current === $expected;
    }

    /**
     * @return array<int, array{url: string, path: string, label: string, icon: string, external: bool}>
     */
    private static function pulseItem(): array
    {
        if (! class_exists(Pulse::class)) {
            return [];
        }

        $path = trim((string) config('pulse.path', 'pulse'), '/');

        return [[
            'url' => url('/'.$path),
            'path' => $path,
            'label' => __('admin.nav_pulse'),
            'icon' => 'activity',
            'external' => true,
        ]];
    }

    /** Refunds that wait for an admin. */
    private static function openRefunds(): int
    {
        return WalletRefund::query()->whereIn('status', WalletRefund::OPEN)->count();
    }

    /**
     * @return array<string, string>
     */
    private static function routeAreas(): array
    {
        return [
            'admin.schedule' => self::ADMIN,
            'admin.users' => self::ADMIN,
            'admin.listings' => self::ADMIN,
            'admin.catalog' => self::ADMIN,
            'admin.reports' => self::ADMIN,
            'admin.companies' => self::MARKETING,
            'admin.leads' => self::MARKETING,
            'admin.emailer' => self::MARKETING,
            'admin.contact-messages' => self::MARKETING,
            'admin.site-news' => self::MARKETING,
            'admin.funnel' => self::MARKETING,
            'admin.imports' => self::DEVELOPER,
            'admin.settings' => self::DEVELOPER,
            'admin.api-keys' => self::DEVELOPER,
            'admin.logs' => self::DEVELOPER,
            'admin.billing' => self::SALES,
            'admin.movements' => self::SALES,
            'admin.sales' => self::SALES,
            'admin.sponsorships' => self::SALES,
            'admin.payments' => self::SALES,
            'admin.campaigns' => self::SALES,
            'admin.campaign-prices' => self::SALES,
            'admin.listing-prices' => self::SALES,
            'admin.accounting' => self::SALES,
        ];
    }
}
