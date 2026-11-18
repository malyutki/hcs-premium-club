<?php

declare(strict_types=1);

use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Partners\Domain\Partner;

// Dwa osobne rodzaje kont: Partner (/panel) i Biuro (/biuro). Bez "zapamiętaj mnie".
return [
    'defaults' => [
        'guard' => env('AUTH_GUARD', 'partner'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'partners'),
    ],

    'guards' => [
        'partner' => [
            'driver' => 'session',
            'provider' => 'partners',
        ],

        'office' => [
            'driver' => 'session',
            'provider' => 'office_users',
        ],
    ],

    'providers' => [
        'partners' => [
            'driver' => 'eloquent',
            'model' => Partner::class,
        ],

        'office_users' => [
            'driver' => 'eloquent',
            'model' => OfficeUser::class,
        ],
    ],

    // Odzyskiwanie hasła tylko dla Partnerów: link ważny 60 minut.
    'passwords' => [
        'partners' => [
            'provider' => 'partners',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),
];
