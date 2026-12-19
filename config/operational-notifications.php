<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Transactional delivery
    |--------------------------------------------------------------------------
    |
    | Email uses Laravel's configured mailer. The default mail configuration
    | intentionally remains log-based until an owner configures a real
    | production mail transport. SMS is disabled by default: enabling it
    | requires an approved provider adapter and account configuration.
    |
    */
    'queue' => env('OPERATIONAL_NOTIFICATION_QUEUE', 'notifications'),

    'email' => [
        'enabled' => env('OPERATIONAL_EMAIL_ENABLED', true),
    ],

    'sms' => [
        'enabled' => env('OPERATIONAL_SMS_ENABLED', false),
        'driver' => env('OPERATIONAL_SMS_DRIVER', 'disabled'),
        // The simulation driver is bound only in local/testing. It writes to
        // an isolated private log and is deliberately unavailable in production.
        'simulation_log_channel' => env('OPERATIONAL_SMS_SIMULATION_LOG_CHANNEL', 'sms-simulation'),
    ],
];
