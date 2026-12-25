<?php

return [
    // A car that the import has not seen for this long is treated as gone.
    'stale_after_days' => (int) env('US_AUCTIONS_STALE_AFTER_DAYS', 3),

    // The page of an ended car stays up this long, then the car is deleted.
    'delete_after_days' => (int) env('US_AUCTIONS_DELETE_AFTER_DAYS', 30),

    // Admins get one email when no import has finished for this long.
    'alert_after_hours' => (int) env('US_AUCTIONS_ALERT_AFTER_HOURS', 24),
];
