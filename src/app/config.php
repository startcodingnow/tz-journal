<?php
declare(strict_types=1);

/**
 * Application configuration.
 *
 * In the Docker sandbox these values come from environment variables.
 * On Hostinger there are no env vars — edit the fallback strings instead.
 */
return [
    'app' => [
        'name' => 'TZ Journal',
        'debug' => (getenv('APP_ENV') ?: 'production') === 'dev',
    ],
    'fees' => [
        // NinjaTrader base commission per side per contract (Free plan micros).
        // The per-account "additional fee per side" (exchange/NFA/clearing)
        // is configured on each account in the app and added on top.
        // If your NT plan changes, edit this value.
        'nt_commission_per_side' => 0.39,
    ],
    'db' => [
        'host' => getenv('DB_HOST') ?: 'localhost',
        'name' => getenv('DB_NAME') ?: 'u000000_tzjournal',
        'user' => getenv('DB_USER') ?: 'u000000_tz',
        'pass' => getenv('DB_PASS') ?: 'CHANGE_ME_ON_HOSTINGER',
    ],
];
