<?php

/*
 * Payment gateways other than Paddle (which lives in config/services.php). These .env values are the fallback:
 * keys and the sandbox flag saved on Admin → Billing → Payment gateways win (App\Services\Payments\GatewayCredentials).
 */
return [
    // Taka renewals: the invoice goes out this many days before the period ends...
    'invoice_days_before' => (int) env('PAYMENTS_INVOICE_DAYS_BEFORE', 7),
    // ...and an unpaid period keeps its plan this many days after it ends.
    'grace_days' => (int) env('PAYMENTS_GRACE_DAYS', 7),

    'gateways' => [
        'stripe' => [
            'secret_key' => env('STRIPE_SECRET_KEY'),
            'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        ],
        'bkash' => [
            'sandbox' => (bool) env('BKASH_SANDBOX', true),
            'app_key' => env('BKASH_APP_KEY'),
            'app_secret' => env('BKASH_APP_SECRET'),
            'username' => env('BKASH_USERNAME'),
            'password' => env('BKASH_PASSWORD'),
        ],
        'sslcommerz' => [
            'sandbox' => (bool) env('SSLCOMMERZ_SANDBOX', true),
            'store_id' => env('SSLCOMMERZ_STORE_ID'),
            'store_password' => env('SSLCOMMERZ_STORE_PASSWORD'),
        ],
        'eps' => [
            'sandbox' => (bool) env('EPS_SANDBOX', true),
            'username' => env('EPS_USERNAME'),
            'password' => env('EPS_PASSWORD'),
            'hash_key' => env('EPS_HASH_KEY'),
            'merchant_id' => env('EPS_MERCHANT_ID'),
            'store_id' => env('EPS_STORE_ID'),
            // Optional. EPS only accepts return addresses on the website it registered for the merchant; a subdomain of
            // that site pointed at this API (e.g. https://pay.hivelabsbd.com) carries customers back here.
            'return_base' => env('EPS_RETURN_BASE'),
        ],
    ],
];
