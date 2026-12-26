<?php

/*
 * The leasing calculator on the car page. It shows an example, never an offer of a bank:
 * art. 25 of the Consumer Credit Act asks for much more information next to a real rate.
 */
return [
    'min_months' => 12,
    'max_months' => 96,
    'default_months' => 60,
    'default_down_payment_percent' => 20,

    // Used until an admin saves another rate in the platform settings.
    'default_annual_rate' => 8.5,
    'max_annual_rate' => 30,
];
