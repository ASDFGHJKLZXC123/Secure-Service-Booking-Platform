<?php

return [
    'driver' => env('PAYMENT_DRIVER', 'fake'),
    'currency' => env('PAYMENT_CURRENCY', 'usd'),
    'refund_cutoff_hours' => (int) env('PAYMENT_REFUND_CUTOFF_HOURS', 24),
    'stripe' => [
        'secret' => env('STRIPE_SECRET'),
    ],
];
