<?php

return [
    // Provisional local limits; confirm the operating policy before release.
    'invitation_days' => (int) env('TEAM_INVITATION_DAYS', 7),
    'file_max_kb' => (int) env('FILE_MAX_KB', 10240),
    // Minutes before a hearing/meeting at which reminders are created. Owner policy is a release input.
    'reminder_minutes' => array_map('intval', explode(',', env('REMINDER_MINUTES', '1440,60'))),
    'email_notices' => (bool) env('EMAIL_NOTICES', true),
    // PL-01: authenticator-app sign-in is optional and off until the owner enables it. Accounts that already enrolled are always challenged.
    'mfa_enabled' => (bool) env('MFA_ENABLED', false),
    // SA-03: lets Admin record a plan term after a payment was verified outside the platform. Off until the owner approves it; provider-verified payments will not need it.
    'admin_plan_assignment' => (bool) env('ADMIN_PLAN_ASSIGNMENT', false),
    // TX: 'none' until the owner supplies approved ICICI access. 'simulated' works only when APP_ENV is local or testing and every screen says so.
    'payments_driver' => env('PAYMENTS_DRIVER', 'none'),
    // Testing phase on a hosted server: also allow the simulator outside local/testing. Anyone signed in can then "pay" without money.
    'allow_simulated_payments' => (bool) env('ALLOW_SIMULATED_PAYMENTS', false),
    // Simulation-only values. They are not owner-approved policy and must be replaced by approved settings before any real provider is enabled.
    // Off by default: the payer sees the checkout and its payment window. Set true to skip both and complete every simulated payment at once.
    'simulator_autopay' => (bool) env('SIMULATOR_AUTOPAY', false),
    'simulated_tax_percent' => (float) env('SIMULATED_TAX_PERCENT', 18),
    'simulated_platform_fee_percent' => (float) env('SIMULATED_PLATFORM_FEE_PERCENT', 10),
    'reservation_minutes' => (int) env('RESERVATION_MINUTES', 15),
    // Minimum password length. 6 by owner request for testing; raise it (for example 12) before real use.
    'show_verify_link' => (bool) env('SHOW_VERIFY_LINK', false), // testing aid; local env shows it regardless
    'password_min' => (int) env('PASSWORD_MIN_LENGTH', 6),
    // PUSH: 'none' sends nothing (default). 'fake' records messages and works only when APP_ENV is local or testing. 'fcm' delivers through Firebase.
    'push_driver' => env('PUSH_DRIVER', 'none'),
    // Backend only, secret: the Firebase service-account JSON, base64-encoded.
    'firebase_credentials' => env('FIREBASE_CREDENTIALS'),
    // Website only, public: the Firebase web app config (JSON or base64) and the Web Push (VAPID) key. Either empty = no browser notifications.
    'firebase_web_config' => env('FIREBASE_WEB_CONFIG'),
    'firebase_vapid_key' => env('FIREBASE_VAPID_KEY'),
    // SEC-02: command-line tools used by platform:backup and platform:restore-check.
    'mysqldump_binary' => env('MYSQLDUMP_BINARY', 'mysqldump'),
    'mysql_binary' => env('MYSQL_BINARY', 'mysql'),
    'token_days' => (int) env('API_TOKEN_DAYS', 30),
    'display_timezone' => env('DISPLAY_TIMEZONE', 'Asia/Kolkata'),
];
