<?php

use Illuminate\Support\Str;

$adsenseClient = env('ADSENSE_CLIENT');
$adsenseOn = is_string($adsenseClient) && preg_match('/^ca-pub-\d+$/', $adsenseClient) === 1;

return [

    // Version 2 asks again once AdSense is switched on. Older choices never covered marketing cookies.
    'consent_version' => $adsenseOn ? 2 : 1,

    'consent_cookie' => 'carmaxing_consent',

    'consent_max_age_days' => 365,

    'categories' => [
        'necessary' => [
            'required' => true,
        ],
        'functional' => [
            'required' => false,
        ],
        'analytics' => [
            'required' => false,
            'enabled' => false,
        ],
        'marketing' => [
            'required' => false,
            'enabled' => $adsenseOn,
        ],
    ],

    'inventory' => [
        [
            'name' => 'carmaxing_consent',
            'category' => 'necessary',
            'provider' => 'CARMAXING',
            'purpose_key' => 'cookie_inventory_consent_purpose',
            'duration_key' => 'cookie_inventory_consent_duration',
        ],
        [
            // The same name as in config/session.php.
            'name' => env('SESSION_COOKIE', Str::slug((string) env('APP_NAME', 'laravel')).'-session'),
            'category' => 'necessary',
            'provider' => 'CARMAXING',
            'purpose_key' => 'cookie_inventory_session_purpose',
            'duration_key' => 'cookie_inventory_session_duration',
        ],
        [
            'name' => 'XSRF-TOKEN',
            'category' => 'necessary',
            'provider' => 'CARMAXING',
            'purpose_key' => 'cookie_inventory_csrf_purpose',
            'duration_key' => 'cookie_inventory_csrf_duration',
        ],
        [
            'name' => 'locale',
            'category' => 'functional',
            'provider' => 'CARMAXING',
            'purpose_key' => 'cookie_inventory_locale_purpose',
            'duration_key' => 'cookie_inventory_locale_duration',
        ],
        [
            'name' => 'theme',
            'category' => 'functional',
            'provider' => 'CARMAXING',
            'purpose_key' => 'cookie_inventory_theme_purpose',
            'duration_key' => 'cookie_inventory_theme_duration',
        ],
        [
            'name' => 'remember_web_*',
            'category' => 'necessary',
            'provider' => 'CARMAXING',
            'purpose_key' => 'cookie_inventory_remember_purpose',
            'duration_key' => 'cookie_inventory_remember_duration',
        ],
        [
            'name' => 'auth_accounts',
            'category' => 'necessary',
            'provider' => 'CARMAXING',
            'purpose_key' => 'cookie_inventory_accounts_purpose',
            'duration_key' => 'cookie_inventory_accounts_duration',
        ],
        [
            // Session storage of the browser, set only on the API docs page.
            'name' => 'carmaxing_api_key',
            'category' => 'necessary',
            'provider' => 'CARMAXING',
            'purpose_key' => 'cookie_inventory_api_key_purpose',
            'duration_key' => 'cookie_inventory_api_key_duration',
        ],
    ],

];
