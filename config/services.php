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

    // Error-tracking integration point (NFR-OBS-3): a tracker (e.g. Sentry)
    // can be enabled by setting the DSN; the application is inert without it.
    // An empty env value (as shipped in .env.example) means "not configured".
    'error_tracking' => [
        'dsn' => env('ERROR_TRACKING_DSN') ?: null,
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

    /*
     * Scheduler/queue trigger for serverless hosting (Vercel Schedules send
     * "Authorization: Bearer <CRON_SECRET>").
     */
    'cron' => [
        'secret' => env('CRON_SECRET'),
        'queue_seconds' => (int) env('CRON_QUEUE_SECONDS', 45),
        // The worker stops (exit code 12) once the PHP process passes this.
        'queue_memory_mb' => (int) env('CRON_QUEUE_MEMORY_MB', 512),
    ],

    /*
     * WhatsApp Business Platform, Cloud API (Meta). Each clinic stores its
     * own phone number id and access token in the clinic settings; the app
     * secret and verify token below belong to the Belivya Meta app that
     * receives the status webhooks for every clinic.
     */
    'whatsapp' => [
        'graph_url' => env('WHATSAPP_GRAPH_URL', 'https://graph.facebook.com'),
        'api_version' => env('WHATSAPP_API_VERSION', 'v21.0'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        'webhook_verify_token' => env('WHATSAPP_WEBHOOK_VERIFY_TOKEN'),
        'timeout' => (int) env('WHATSAPP_TIMEOUT', 15),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
