<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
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

    'exchangerate' => [
        'api_key' => env('EXCHANGERATE_API_KEY'),
    ],

    // Browser/phone notifications. Optional: without them the keys are made once and kept in the settings table.
    'webpush' => [
        'public_key' => env('WEBPUSH_PUBLIC_KEY'),
        'private_key' => env('WEBPUSH_PRIVATE_KEY'),
    ],

    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'bot_username' => env('TELEGRAM_BOT_USERNAME', 'exchange_adbtrk_bot'),
    ],

    // kontor86.com dealer API (ZNET). Requires API permission + the server's static IP registered with kontor86.
    'kontor' => [
        'base_url' => env('KONTOR_API_URL', 'https://bayi.kontor86.com/servis'),
        'dealer_code' => env('KONTOR_DEALER_CODE'),
        'password' => env('KONTOR_API_PASSWORD'),
        'timeout' => (int) env('KONTOR_API_TIMEOUT', 30),
    ],

    // telekomtl.com dealer API: same ZNET software and endpoints as kontor86, another account.
    // HTTP only (the server resets HTTPS connections, checked 2026-11-22).
    'telekomtl' => [
        'base_url' => env('TELEKOMTL_API_URL', 'http://bayi.telekomtl.com/servis'),
        'dealer_code' => env('TELEKOMTL_DEALER_CODE'),
        'password' => env('TELEKOMTL_API_PASSWORD'),
        'timeout' => (int) env('TELEKOMTL_API_TIMEOUT', 30),
    ],

    'sim' => [
        // Remaining data/days of a SIM (by query code, order number or last 6-7 ICCID digits). Asked by OUR server
        // (SimBalanceLookupService): the public page never shows or loads it, so no visitor sees who answers.
        'balance_api_url' => env('SIM_BALANCE_API_URL', 'https://esimqrcode.web.app/api/esim/query'),
        // WhatsApp number for "buy a package" on the public balance page (same as on receipts)
        'support_whatsapp' => env('SIM_SUPPORT_WHATSAPP', '+306945232316'),
    ],

];
