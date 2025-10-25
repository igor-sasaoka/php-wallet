<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Idempotency System Configuration
    |--------------------------------------------------------------------------
    |
    | Configuration for the idempotency system that prevents duplicate
    | financial transactions through client-generated UUID v4 keys.
    |
    */

    'enabled' => env('IDEMPOTENCY_ENABLED', true),

    'header_name' => 'Idempotency-Key',

    'replay_header_name' => 'X-Idempotency-Replay',

    'expiration_hours' => env('IDEMPOTENCY_EXPIRATION_HOURS', 24),

    'actions' => [
        'deposit' => [
            'enabled' => true,
            'expiration_hours' => 24,
        ],
        'transfer' => [
            'enabled' => true,
            'expiration_hours' => 24,
        ],
    ],

    'rate_limit' => [
        'max_attempts' => 60,
        'decay_minutes' => 60,
    ],

    'cleanup' => [
        'batch_size' => 1000,
        'enabled' => true,
    ],
];