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

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
    ],

    'onesender' => [
        'alert_email' => env('ONESENDER_ALERT_EMAIL', 'cyberokettechnology@gmail.com'),
        'url' => env('ONESENDER_URL'),
        'key' => env('ONESENDER_KEY'),
        'contact' => env('ONESENDER_CONTACT', '+601157452119'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'google_sheets' => [
        'service_account' => env('GOOGLE_APPLICATION_CREDENTIALS', 'storage/app/google/service-account.json'),
        'wadah_spreadsheet_id' => env('GOOGLE_SHEET_WADAH_ID', ''),
        'wadah_gid' => (int) env('GOOGLE_SHEET_WADAH_GID', 0),
        // Baris sheet dengan No Ahli di bawah nilai ini tidak disentuh langsung.
        'wadah_sync_from' => (int) env('WADAH_SHEET_SYNC_FROM', 2653),
    ],

    'fcm' => [
        // FCM HTTP v1 (disarankan) — path ke fail service account JSON.
        // E.g. storage/firebase/mywap-f6b01-firebase-adminsdk.json
        'service_account' => env('FCM_SERVICE_ACCOUNT', ''),
        // Legacy HTTP API (fallback) — Server key dari console.
        'server_key' => env('FCM_SERVER_KEY', ''),
    ],

];
