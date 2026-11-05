<?php

declare(strict_types=1);

return [
    // Wersja robocza zostaje poza wyszukiwarkami, dopóki Piotr nie zaakceptuje publikacji.
    'noindex' => (bool) env('HCDS_NOINDEX', true),
    'canonical_base' => 'https://hcds.pl',
    // Puste adresy: wersja robocza kończy się stanem sukcesu bez zapisu danych.
    'rejestracja_endpoint' => env('HCDS_REJESTRACJA_ENDPOINT', ''),
    'lista_endpoint' => env('HCDS_LISTA_ENDPOINT', ''),
];
