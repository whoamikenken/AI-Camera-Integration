<?php

return [
    'public_base_url' => env('BOT_PUBLIC_BASE_URL', env('APP_URL', 'http://localhost:8000')),
    'verification_ttl_minutes' => (int) env('BOT_VERIFICATION_TTL_MINUTES', 10),
    'verify_max_attempts' => (int) env('BOT_VERIFY_MAX_ATTEMPTS', 5),
    'verify_decay_seconds' => (int) env('BOT_VERIFY_DECAY_SECONDS', 900), // 15 minutes
    'webhook_rate_limit_per_minute' => (int) env('BOT_WEBHOOK_RATE_LIMIT', 120),
    'discord_timestamp_tolerance_seconds' => 300, // 5 minutes

    'platforms' => ['telegram', 'discord', 'viber'],

    'drivers' => [
        'telegram' => \App\Services\Bots\TelegramBotDriver::class,
        'discord' => \App\Services\Bots\DiscordBotDriver::class,
        'viber' => \App\Services\Bots\ViberBotDriver::class,
    ],

    'eligible_roles' => ['super-admin', 'admin', 'hr-manager', 'security'],

    // '*' means unconstrained (subject to subscription preferences)
    'role_categories' => [
        'super-admin' => ['*'],
        'admin' => ['*'],
        'hr-manager' => ['leave', 'attendance'],
        'security' => ['security', 'device'],
    ],

    'viber' => [
        // Viber remains disabled per-integration until credentials are saved AND is_active=true
        'enabled' => (bool) env('BOT_VIBER_ENABLED', true),
    ],
];
