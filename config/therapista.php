<?php

return [
    'timezone' => 'Africa/Johannesburg',
    'currency' => 'ZAR',

    // Version recorded with every consent. Change it when the legal text changes.
    'terms_version' => '2026-12',

    // The web server or load balancer in front of the application, separated by commas.
    'trusted_proxies' => env('TRUSTED_PROXIES', '127.0.0.1'),

    'payfast' => [
        'sandbox' => env('PAYFAST_SANDBOX', true),
        'merchant_id' => env('PAYFAST_MERCHANT_ID'),
        'merchant_key' => env('PAYFAST_MERCHANT_KEY'),
        'passphrase' => env('PAYFAST_PASSPHRASE'),
        // Where payment notifications may come from. The addresses the hosts resolve to count as well.
        'ip_ranges' => env('PAYFAST_IP_RANGES', '197.97.145.144/28,41.74.179.192/27,102.216.36.0/28,102.216.36.128/28,144.126.193.139/32'),
        'hosts' => ['www.payfast.co.za', 'w1w.payfast.co.za', 'w2w.payfast.co.za', 'sandbox.payfast.co.za', 'ips.payfast.co.za'],
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
    ],

    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
    ],

    'sms' => [
        'driver' => env('SMS_DRIVER'),
        'bulksms' => [
            'token_id' => env('BULKSMS_TOKEN_ID'),
            'token_secret' => env('BULKSMS_TOKEN_SECRET'),
        ],
    ],

    'clamav' => [
        'host' => env('CLAMAV_HOST'),
        'port' => (int) env('CLAMAV_PORT', 3310),
    ],

    'ops_email' => env('OPS_ALERT_EMAIL'),

    /*
     * Settings administrators can change. The value here is the default until
     * someone saves another one. "type" drives the form and the cast.
     */
    'settings' => [
        'billing.grace_days' => ['group' => 'Billing', 'label' => 'Grace period after a failed renewal (days)', 'type' => 'integer', 'default' => 7],
        'billing.retry_days' => ['group' => 'Billing', 'label' => 'Days after the due date to retry a failed payment', 'type' => 'string', 'default' => '1,3,5', 'help' => 'Comma-separated, for example 1,3,5.'],
        'billing.reminder_days' => ['group' => 'Billing', 'label' => 'Days before an annual renewal or trial end to send a reminder', 'type' => 'integer', 'default' => 7],
        'billing.company_name' => ['group' => 'Billing', 'label' => 'Company name on invoices', 'type' => 'string', 'default' => 'Therapista'],
        'billing.company_address' => ['group' => 'Billing', 'label' => 'Company address on invoices', 'type' => 'text', 'default' => ''],
        'billing.vat_number' => ['group' => 'Billing', 'label' => 'VAT number', 'type' => 'string', 'default' => '', 'help' => 'Leave empty if not VAT registered.'],
        'billing.vat_percent' => ['group' => 'Billing', 'label' => 'VAT included in prices (%)', 'type' => 'integer', 'default' => 0],

        'listing.unverified' => ['group' => 'Listings', 'label' => 'Practitioners awaiting verification', 'type' => 'select', 'default' => 'hidden', 'options' => ['hidden' => 'Not listed until verified', 'limited' => 'Limited listing: enquiries only, marked as pending'], 'help' => 'A limited listing never shows the verified badge and cannot take bookings.'],
        'listing.registration_reminder_days' => ['group' => 'Listings', 'label' => 'Days before a registration expires to remind the practitioner', 'type' => 'integer', 'default' => 45],
        'seo.min_inventory' => ['group' => 'Search engines', 'label' => 'Practitioners needed before a landing page is indexed', 'type' => 'integer', 'default' => 3],

        'home.headline' => ['group' => 'Homepage', 'label' => 'Headline', 'type' => 'string', 'default' => 'Find the Right Therapist for Your Journey.'],
        'home.subheading' => ['group' => 'Homepage', 'label' => 'Supporting text', 'type' => 'text', 'default' => 'Connect with qualified therapists and wellness professionals across South Africa. Explore specialists, compare services and find the support that suits your needs.'],

        'contact.email' => ['group' => 'Contact and compliance', 'label' => 'Public support email', 'type' => 'string', 'default' => 'support@therapista.co.za'],
        'contact.phone' => ['group' => 'Contact and compliance', 'label' => 'Public support telephone', 'type' => 'string', 'default' => ''],
        'privacy.officer_name' => ['group' => 'Contact and compliance', 'label' => 'Information Officer', 'type' => 'string', 'default' => ''],
        'privacy.officer_email' => ['group' => 'Contact and compliance', 'label' => 'Information Officer email', 'type' => 'string', 'default' => 'privacy@therapista.co.za'],
        'privacy.enquiry_retention_months' => ['group' => 'Contact and compliance', 'label' => 'Months to keep enquiries', 'type' => 'integer', 'default' => 24],
        'privacy.booking_message_retention_months' => ['group' => 'Contact and compliance', 'label' => 'Months to keep booking messages after the appointment', 'type' => 'integer', 'default' => 12],

        'crisis.suicide_line' => ['group' => 'Emergency information', 'label' => 'Suicide Crisis Helpline', 'type' => 'string', 'default' => '0800 567 567', 'help' => 'SADAG. Checked at sadag.org on 25 December 2026.'],
        'crisis.mental_health_line' => ['group' => 'Emergency information', 'label' => 'Mental health helpline (24 hours)', 'type' => 'string', 'default' => '0800 456 789', 'help' => 'Cipla / SADAG. Checked at sadag.org on 25 December 2026.'],
    ],
];
