<?php

return [

    'seller' => [
        'name' => env('INVOICE_SELLER_NAME', 'CARMAXING'),
    ],

    /*
     * Turnover that makes VAT registration mandatory (чл. 96 ЗДДС), in cents, by calendar year.
     * 2027 to 2029 come from the change in State Gazette 110 of 8 December 2026.
     * A later year uses the last row. Check the numbers with the accountant every January.
     */
    'vat_thresholds' => [
        2026 => 5113000,
        2027 => 6000000,
        2028 => 7000000,
        2029 => 7500000,
    ],

    // Days a pro forma can be paid.
    'proforma_days' => 14,

    // Days a private person has to withdraw from a distance contract (чл. 50 ЗЗП).
    'withdrawal_days' => 14,

    // Country of the virtual IBAN that Stripe gives for bank transfers: DE, FR, IE or NL.
    'stripe_iban_country' => env('STRIPE_BANK_TRANSFER_COUNTRY', 'IE'),

    'nra' => [
        // Annex 38 to Наредба Н-18. 1 is a shop on its own domain, 2 is a shop on a platform.
        'eshop_type' => 1,
        // How a sale was paid: 1 bank transfer, 2 virtual POS, 4 payment service provider.
        'payment_codes' => [
            'STRIPE_CARD' => (int) env('NRA_CARD_PAYMENT_CODE', 4),
            'BANK_TRANSFER' => 1,
        ],
        // How money went back: 1 bank account, 2 card.
        'refund_codes' => [
            'STRIPE_CARD' => 2,
            'BANK_TRANSFER' => 1,
        ],
        'processor' => env('NRA_PAYMENT_PROCESSOR', 'Stripe Payments Europe, Limited'),
    ],

];
