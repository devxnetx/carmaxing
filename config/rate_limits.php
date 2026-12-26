<?php

return [
    // Per account and per IP. Normal browsing stays under these.
    'conversations_per_hour' => 10,
    'messages_per_minute' => 20,
    'contacts_per_hour' => 10,
    'reports_per_hour' => 5,
    'bids_per_hour' => 30,
    'favorites_per_minute' => 60,
    // Phone numbers opened, on the website and in the app together.
    'phone_taps_per_minute' => 10,
    'phone_taps_per_hour' => 60,
    'phone_taps_per_day' => 200,

    // Requests of the phone app in a minute: for one signed-in person, and for one internet address with everyone on it.
    'app_per_user' => (int) env('RATE_APP_PER_USER', 120),
    'app_per_address' => (int) env('RATE_APP_PER_ADDRESS', 600),
    'app_auction_per_user' => (int) env('RATE_APP_AUCTION_PER_USER', 180),
    'app_auction_per_address' => (int) env('RATE_APP_AUCTION_PER_ADDRESS', 900),
];
