<?php

return [
    'driver' => env('IMAGE_DRIVER', 'gd'),

    // A phone photo is shrunk to 2560 px before upload. This cap stops a
    // larger file from being opened in memory. 2560×2560 is under it.
    'max_pixels' => 12_000_000,

    'listing' => [
        'thumb' => ['max' => 320, 'quality' => 82],
        // Card photo. The grid paints it at about 282×211, so the file stays
        // just above that and is compressed. The ad page uses large.
        'medium' => ['max' => 400, 'quality' => 70],
        'large' => ['max' => 1600, 'quality' => 88],
    ],

    'company_logo' => ['max' => 400, 'quality' => 85],
    'company_cover' => ['max' => 1920, 'quality' => 85],
];
