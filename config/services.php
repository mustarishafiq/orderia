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

    // Satu aplikasi EasyParcel untuk semua kedai. Setiap kedai sambung akaun EasyParcel sendiri dalam Tetapan.
    'easyparcel' => [
        'id' => env('EASYPARCEL_CLIENT_ID'),
        'secret' => env('EASYPARCEL_CLIENT_SECRET'),
        // Jawapan contoh tanpa akaun. Diabaikan di server sebenar.
        'demo' => (bool) env('EASYPARCEL_DEMO', false),
    ],

    // Satu aplikasi Shopee Open Platform untuk semua kedai. Setiap kedai sambung akaun penjual sendiri.
    'shopee' => [
        'id' => env('SHOPEE_PARTNER_ID'),
        'key' => env('SHOPEE_PARTNER_KEY'),
        // Kunci berasingan untuk berita daripada Shopee. Kosong bermaksud guna kunci di atas.
        'push_key' => env('SHOPEE_PUSH_KEY'),
        'sandbox' => (bool) env('SHOPEE_SANDBOX', false),
        // Kedai contoh tanpa akaun. Diabaikan di server sebenar.
        'demo' => (bool) env('SHOPEE_DEMO', false),
    ],

    // Satu aplikasi TikTok Shop Partner Center untuk semua kedai.
    'tiktok' => [
        'key' => env('TIKTOK_APP_KEY'),
        'secret' => env('TIKTOK_APP_SECRET'),
        // Nombor servis dalam pautan kebenaran, bukan app key.
        'service' => env('TIKTOK_SERVICE_ID'),
        // Kedai contoh tanpa akaun. Diabaikan di server sebenar.
        'demo' => (bool) env('TIKTOK_DEMO', false),
    ],

    // Satu aplikasi Lazada Open Platform untuk semua kedai.
    'lazada' => [
        'key' => env('LAZADA_APP_KEY'),
        'secret' => env('LAZADA_APP_SECRET'),
        // Kedai contoh tanpa akaun. Diabaikan di server sebenar.
        'demo' => (bool) env('LAZADA_DEMO', false),
    ],

    // Satu aplikasi Shopify Dev Dashboard untuk semua kedai.
    'shopify' => [
        'key' => env('SHOPIFY_CLIENT_ID'),
        'secret' => env('SHOPIFY_CLIENT_SECRET'),
        // Kedai contoh tanpa akaun. Diabaikan di server sebenar.
        'demo' => (bool) env('SHOPIFY_DEMO', false),
    ],

    // WhatsApp Cloud API rasmi Meta. Setiap kedai guna nombor dan token sendiri, disimpan dalam Tetapan.
    'whatsapp' => [
        'version' => env('WHATSAPP_API_VERSION', 'v26.0'),
        // Mesej contoh tanpa akaun. Diabaikan di server sebenar.
        'demo' => (bool) env('WHATSAPP_DEMO', false),
    ],

    // Bayaran online. Setiap kedai guna akaun Billplz atau CHIP sendiri, kuncinya disimpan dalam Tetapan.
    'payments' => [
        // Bank contoh tanpa akaun. Diabaikan di server sebenar.
        'demo' => (bool) env('PAYMENTS_DEMO', false),
    ],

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

];
