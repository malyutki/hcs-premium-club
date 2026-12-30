<?php

declare(strict_types=1);

// Produkcja: skrzynka LH.pl, port 587 ze STARTTLS (Hetzner blokuje 25 i 465).
// Lokalnie: Mailpit z docker-compose.yml (127.0.0.1:1025, bez szyfrowania) albo MAIL_MAILER=log.
return [
    'default' => env('MAIL_MAILER', 'log'),

    'mailers' => [
        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 587),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            // MAIL_ENCRYPTION=tls: połączenie bez STARTTLS jest odrzucane zamiast wysłane otwartym tekstem.
            'require_tls' => env('MAIL_ENCRYPTION') === 'tls',
            'timeout' => 30,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],
    ],

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
        'name' => env('MAIL_FROM_NAME', 'PNB Premium Club'),
    ],

    // Odpowiedzi trafiają do sekretariatu PRO-NOO-BIOTICS (wytyczne v1, §0.12).
    'reply_to' => [
        'address' => env('MAIL_REPLY_TO_ADDRESS', 'sekretariat@pro-noo-biotics.com'),
        'name' => env('MAIL_REPLY_TO_NAME', 'PNB Premium Club'),
    ],

    'markdown' => [
        'theme' => env('MAIL_MARKDOWN_THEME', 'default'),
        'paths' => [
            resource_path('views/vendor/mail'),
        ],
    ],
];
