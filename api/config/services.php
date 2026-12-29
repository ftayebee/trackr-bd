<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
        // Signing secret (whsec_...) of the webhook that reports bounces and complaints to /resend/webhook.
        'webhook_secret' => env('RESEND_WEBHOOK_SECRET'),
    ],

    // SMSFlow BD sends phone codes and follow-up SMS. Without a key, messages are written to the log instead.
    'smsflow' => [
        'key' => env('SMSFLOW_API_KEY'),
        'url' => env('SMSFLOW_URL', 'https://smsflow.bd/api/v1/sms/send'),
        // The most phone-confirmation codes sent in a day, to everyone together. Past it, no code is sent.
        'daily_codes' => (int) env('SMS_DAILY_CODE_LIMIT', 300),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Paddle Billing. The same env vars Laravel Cashier (Paddle) reads; kept in .env, never editable in the UI.
    'paddle' => [
        'sandbox' => (bool) env('PADDLE_SANDBOX', true),
        'api_key' => env('PADDLE_API_KEY'),
        'client_side_token' => env('PADDLE_CLIENT_SIDE_TOKEN'),
        'webhook_secret' => env('PADDLE_WEBHOOK_SECRET'),
    ],

];
