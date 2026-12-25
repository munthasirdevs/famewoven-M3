<?php

return [
    'passkey_enrollment' => env('AUTH_PASSKEY_ENROLLMENT', false),
    'authenticator_enrollment' => env('AUTH_AUTHENTICATOR_ENROLLMENT', false),
    'single_device_login' => filter_var(env('AUTH_SINGLE_DEVICE_LOGIN', true), FILTER_VALIDATE_BOOL),

    'ip_blocklist' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('SECURITY_IP_BLOCKLIST', ''))
    ))),

    'admin_ip_allowlist' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) env('SECURITY_ADMIN_IP_ALLOWLIST', ''))
    ))),

    'trust_country_headers' => filter_var(env('SECURITY_TRUST_COUNTRY_HEADERS', true), FILTER_VALIDATE_BOOL),
    'country_headers' => ['CF-IPCountry', 'X-AppEngine-Country', 'X-Geo-Country'],

    'suspicious_ip' => [
        'window_minutes' => max(1, (int) env('SECURITY_SUSPICIOUS_WINDOW_MINUTES', 10)),
        'failure_threshold' => max(2, (int) env('SECURITY_SUSPICIOUS_FAILURE_THRESHOLD', 8)),
        'distinct_email_threshold' => max(2, (int) env('SECURITY_SUSPICIOUS_DISTINCT_EMAILS', 5)),
        'auto_block_enabled' => filter_var(env('SECURITY_AUTO_BLOCK_ENABLED', false), FILTER_VALIDATE_BOOL),
        'auto_block_failure_threshold' => max(5, (int) env('SECURITY_AUTO_BLOCK_THRESHOLD', 50)),
        'auto_block_minutes' => max(5, (int) env('SECURITY_AUTO_BLOCK_MINUTES', 60)),
    ],

    'rate_limits' => [
        'public_forms_per_minute' => max(1, (int) env('RATE_LIMIT_PUBLIC_FORMS', 10)),
        'telemetry_per_minute' => max(10, (int) env('RATE_LIMIT_TELEMETRY', 60)),
        'admin_reauth_per_minute' => max(1, (int) env('RATE_LIMIT_ADMIN_REAUTH', 6)),
        'password_update_per_minute' => max(1, (int) env('RATE_LIMIT_PASSWORD_UPDATE', 6)),
        'staff_invite_per_minute' => max(1, (int) env('RATE_LIMIT_STAFF_INVITE', 15)),
        'public_custom_forms_per_minute' => max(1, (int) env('RATE_LIMIT_CUSTOM_FORMS', 20)),
    ],

    'headers' => [
        'x_frame_options' => env('SECURITY_X_FRAME_OPTIONS', 'DENY'),
        'x_content_type_options' => 'nosniff',
        'referrer_policy' => env('SECURITY_REFERRER_POLICY', 'strict-origin-when-cross-origin'),
        'permissions_policy' => env(
            'SECURITY_PERMISSIONS_POLICY',
            'camera=(), microphone=(), geolocation=(), payment=(), usb=()'
        ),
        'csp' => env(
            'SECURITY_CSP',
            "default-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; object-src 'none'; connect-src 'self'; img-src 'self' data: https:; font-src 'self' data: https://fonts.gstatic.com https://fonts.bunny.net; style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://fonts.bunny.net; script-src 'self' 'unsafe-inline'"
        ),
    ],
];
