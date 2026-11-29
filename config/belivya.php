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

        /*
         * Default plans, copied into the "plans" table the first time they
         * are needed; afterwards the platform owner manages them in the
         * admin panel. Launch offer: setup fee R$ 497 + R$ 99/month.
         * Higher plans are prepared but not available for sale yet.
         */
        'plans' => [
            'essencial' => [
                'name' => 'Belivya',
                'price_minor' => (int) env('BILLING_PRICE_ESSENCIAL', 9900),
                'setup_fee_minor' => (int) env('BILLING_SETUP_FEE_ESSENCIAL', 49700),
                'staff_limit' => null,
                'whatsapp' => true,
                'features' => ['online_booking', 'clients', 'finance', 'email_reminders', 'whatsapp', 'gallery', 'onboarding'],
                'available' => true,
            ],
            'profissional' => [
                'name' => 'Profissional',
                'price_minor' => (int) env('BILLING_PRICE_PROFISSIONAL', 19900),
                'setup_fee_minor' => (int) env('BILLING_SETUP_FEE_PROFISSIONAL', 49700),
                'staff_limit' => null,
                'whatsapp' => true,
                'features' => ['online_booking', 'clients', 'finance', 'email_reminders', 'whatsapp', 'gallery', 'onboarding', 'priority_support'],
                'available' => false,
            ],
            'premium' => [
                'name' => 'Premium',
                'price_minor' => (int) env('BILLING_PRICE_PREMIUM', 34900),
                'setup_fee_minor' => (int) env('BILLING_SETUP_FEE_PREMIUM', 49700),
                'staff_limit' => null,
                'whatsapp' => true,
                'features' => ['online_booking', 'clients', 'finance', 'email_reminders', 'whatsapp', 'gallery', 'onboarding', 'priority_support'],
                'available' => false,
            ],
        ],
    ],

    'mercadopago' => [
        'base_url' => env('MERCADOPAGO_BASE_URL', 'https://api.mercadopago.com'),
        'access_token' => env('MERCADOPAGO_ACCESS_TOKEN'),
        'webhook_secret' => env('MERCADOPAGO_WEBHOOK_SECRET'),
        'timeout' => (int) env('MERCADOPAGO_TIMEOUT', 15),
    ],

    /*
    |--------------------------------------------------------------------------
    | Sales and demo
    |--------------------------------------------------------------------------
    |
    | The sales WhatsApp and email appear on the landing page only when set
    | (no invented contact data). "demo.enabled" marks a deployment as the
    | separate demonstration environment (fictitious Clínica Bella data, no
    | real emails or WhatsApp, sign-up closed).
    |
    */

    'sales' => [
        'whatsapp' => env('SALES_WHATSAPP'),
        'email' => env('SALES_EMAIL'),
        'demo_url' => env('DEMO_URL'),
    ],

    'admin' => [
        // Platform admins must use two-factor authentication (production).
        'require_two_factor' => (bool) env('ADMIN_REQUIRE_TWO_FACTOR', env('APP_ENV') === 'production'),
    ],

    'demo' => [
        'enabled' => (bool) env('BELIVYA_DEMO_MODE', false),
        'login_email' => env('DEMO_LOGIN_EMAIL', 'demo@clinicabella.demo'),
        'password' => env('DEMO_PASSWORD', 'demo-bella-2026'),
    ],

];
