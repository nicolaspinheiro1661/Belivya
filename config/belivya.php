<?php

/*
|--------------------------------------------------------------------------
| Belivya: legal, privacy and billing settings
|--------------------------------------------------------------------------
|
| Company data shown in the Terms of Use and the Privacy Policy comes from
| the environment so production never shows invented data. Missing values
| are reported by `php artisan belivya:production-check`.
|
*/

return [

    'legal' => [
        'company_name' => env('LEGAL_COMPANY_NAME'),
        'cnpj' => env('LEGAL_CNPJ'),
        'address' => env('LEGAL_ADDRESS'),
        'privacy_email' => env('LEGAL_PRIVACY_EMAIL'),
        'dpo_name' => env('LEGAL_DPO_NAME'),
        'jurisdiction_city' => env('LEGAL_JURISDICTION_CITY'),

        // Bump when the text changes materially; users accept the version.
        'terms_version' => '2026-11-28',
        'privacy_version' => '2026-11-28',
    ],

    'privacy' => [
        // LGPD art. 19: answer access requests within 15 days.
        'response_days' => 15,
        // Unverified data requests are removed after this many days.
        'unverified_request_days' => 7,
    ],

    /*
    |--------------------------------------------------------------------------
    | Billing
    |--------------------------------------------------------------------------
    |
    | Plans are billed monthly in BRL through Mercado Pago subscriptions.
    | Prices (in centavos) and limits are business decisions and can be set
    | per environment. "enforced" turns plan limits and access control on;
    | the test suite turns it off except in the billing tests.
    |
    */

    'billing' => [
        'enforced' => (bool) env('BILLING_ENFORCED', true),
        'trial_days' => (int) env('BILLING_TRIAL_DAYS', 14),
        'grace_days' => (int) env('BILLING_GRACE_DAYS', 7),

        'plans' => [
            'essencial' => [
                'name' => 'Essencial',
                'price_minor' => (int) env('BILLING_PRICE_ESSENCIAL', 9700),
                'staff_limit' => 2,
                'whatsapp' => false,
                'features' => ['online_booking', 'clients', 'finance', 'email_reminders'],
            ],
            'profissional' => [
                'name' => 'Profissional',
                'price_minor' => (int) env('BILLING_PRICE_PROFISSIONAL', 19700),
                'staff_limit' => 6,
                'whatsapp' => true,
                'features' => ['online_booking', 'clients', 'finance', 'email_reminders', 'whatsapp', 'gallery'],
            ],
            'premium' => [
                'name' => 'Premium',
                'price_minor' => (int) env('BILLING_PRICE_PREMIUM', 34700),
                'staff_limit' => null,
                'whatsapp' => true,
                'features' => ['online_booking', 'clients', 'finance', 'email_reminders', 'whatsapp', 'gallery', 'priority_support'],
            ],
        ],
    ],

    'mercadopago' => [
        'base_url' => env('MERCADOPAGO_BASE_URL', 'https://api.mercadopago.com'),
        'access_token' => env('MERCADOPAGO_ACCESS_TOKEN'),
        'webhook_secret' => env('MERCADOPAGO_WEBHOOK_SECRET'),
        'timeout' => (int) env('MERCADOPAGO_TIMEOUT', 15),
    ],

];
