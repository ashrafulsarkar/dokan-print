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

    // Online subscription payments (§10.4). Empty store id = online payment hidden.
    'sslcommerz' => [
        'store_id' => env('SSLCOMMERZ_STORE_ID'),
        'store_password' => env('SSLCOMMERZ_STORE_PASSWORD'),
        'sandbox' => env('SSLCOMMERZ_SANDBOX', true),
    ],

    // One platform bot for every shop (Phase 4). Webhook: php artisan telegram:webhook
    'telegram' => [
        'bot_token' => env('TELEGRAM_BOT_TOKEN'),
        'bot_username' => env('TELEGRAM_BOT_USERNAME'),
        'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET'),
    ],

    // SMS for order news (Phase 5), paid by the platform; each plan has sms_per_month.
    'bulksmsbd' => [
        'api_key' => env('BULKSMSBD_API_KEY'),
        'sender_id' => env('BULKSMSBD_SENDER_ID'),
        'url' => env('BULKSMSBD_URL', 'https://bulksmsbd.net/api/smsapi'),
    ],

    // WhatsApp Cloud API through the platform's Meta app (Tech Provider). Each shop connects
    // its own number with Embedded Signup. Off until app id, secret and config id are set.
    'whatsapp' => [
        'app_id' => env('META_APP_ID'),
        'app_secret' => env('META_APP_SECRET'),
        'config_id' => env('WHATSAPP_CONFIG_ID'),
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
        'graph_version' => env('WHATSAPP_GRAPH_VERSION', 'v21.0'),
        // Approved utility templates for messages after the 24 h window; body {{1}} = token, {{2}} = shop.
        'templates' => [
            'ready' => env('WHATSAPP_TEMPLATE_READY'),
            'needs_customer' => env('WHATSAPP_TEMPLATE_NEEDS_CUSTOMER'),
            'cancelled' => env('WHATSAPP_TEMPLATE_CANCELLED'),
        ],
        'template_language' => env('WHATSAPP_TEMPLATE_LANGUAGE', 'bn'),
    ],

];
