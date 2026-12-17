<?php

namespace App\Support;

class AdminNavigation
{
    /**
     * @return array<int, array{route?: string, url?: string, path?: string, label: string, icon: string, external?: bool}>
     */
    public static function items(): array
    {
        return [
            ...self::coreItems(),
            ...self::monitoringItems(),
        ];
    }

    /**
     * @return array<int, array{route: string, label: string, icon: string}>
     */
    private static function coreItems(): array
    {
        return [
            ['route' => 'admin.dashboard', 'label' => __('admin.nav_dashboard'), 'icon' => 'dashboard'],
            ['route' => 'admin.users.index', 'label' => __('admin.nav_users'), 'icon' => 'user'],
            ['route' => 'admin.companies.index', 'label' => __('admin.nav_companies'), 'icon' => 'building'],
            ['route' => 'admin.leads.index', 'label' => __('admin.nav_leads'), 'icon' => 'user'],
            ['route' => 'admin.listings.index', 'label' => __('admin.nav_listings'), 'icon' => 'list'],
            ['route' => 'admin.reports.index', 'label' => __('admin.nav_reports'), 'icon' => 'flag'],
            ['route' => 'admin.contact-messages.index', 'label' => __('admin.nav_contact_messages'), 'icon' => 'send'],
            // Hidden until the mailing template is ready. The /site-news routes stay in place.
            // ['route' => 'admin.site-news.index', 'label' => __('admin.nav_email_campaigns'), 'icon' => 'bell'],
            ['route' => 'admin.api-keys.index', 'label' => __('admin.nav_api_keys'), 'icon' => 'link'],
            ['route' => 'admin.imports.index', 'label' => __('admin.nav_imports'), 'icon' => 'share'],
            ['route' => 'admin.settings.index', 'label' => __('admin.nav_settings'), 'icon' => 'cog'],
        ];
    }

    /**
     * @return array<int, array{url: string, path: string, label: string, icon: string, external: bool}>
     */
    private static function monitoringItems(): array
    {
        $items = [
            ['route' => 'admin.logs.index', 'label' => __('admin.nav_logs'), 'icon' => 'list'],
        ];

        if (class_exists(\Laravel\Pulse\Pulse::class)) {
            $path = trim(config('pulse.path', 'pulse'), '/');

            $items[] = [
                'url' => url('/'.$path),
                'path' => $path,
                'label' => __('admin.nav_pulse'),
                'icon' => 'activity',
                'external' => true,
                'route' => 'pulse'
            ];
        }

        return $items;
    }

    public static function isActive(array $link): bool
    {
        if (isset($link['path'])) {
            return request()->is($link['path'].'*');
        }

        $route = $link['route'];
        $pattern = str_ends_with($route, '.index')
            ? str_replace('.index', '.*', $route)
            : $route;

        return request()->routeIs($pattern) || request()->routeIs($route);
    }
}
