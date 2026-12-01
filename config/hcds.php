<?php

declare(strict_types=1);

return [
    // Wersja robocza zostaje poza wyszukiwarkami, dopóki Piotr nie zaakceptuje publikacji.
    'noindex' => (bool) env('HCDS_NOINDEX', true),
    'canonical_base' => 'https://hcds.pl',
    // Adresy formularzy: domyślnie endpointy modułów Partners i Academy. Zmienna środowiska nadpisuje adres, pusta zostawia domyślny.
    'rejestracja_endpoint' => env('HCDS_REJESTRACJA_ENDPOINT') ?: '/api/rejestracja',
    'lista_endpoint' => env('HCDS_LISTA_ENDPOINT') ?: '/api/lista-akademii',
    // Adres Biura dla powiadomień o nowych profilach.
    'biuro_email' => env('HCDS_BIURO_EMAIL', ''),

    // Wartości domyślne ustawień Biura (tabela settings nadpisuje każdy klucz osobno).
    'settings' => [
        // Same litery A-Z, od 1 do 8 (SettingsController::PREFIX_PATTERN): numer identyfikatora dopisuje się do prefiksu.
        'identifier_prefix' => 'HCDS',
        // Dawne prefiksy identyfikatorów: kod nie może ich naśladować (T29).
        'identifier_past_prefixes' => [],
        'code_min' => 4,
        'code_max' => 16,
        'code_pattern' => '^[A-Z0-9]+$',
        'regulamin_version' => '4 z 01.12.2026',
        // Wersja tekstów zgód z resources/content/zgody.php.
        'consents_version' => (require __DIR__ . '/../resources/content/zgody.php')['wersja'],
        'biuro_email' => env('HCDS_BIURO_EMAIL', ''),
        // Lista kodów założonych w sklepie, wklejana przez Biuro (eksport z admina sklepu), do czasu API sklepu.
        'shop_codes' => [],
        'shop_codes_updated_at' => null,
        // Piątkowa Klinika PNB (plik 02, rozdział 10): najbliższe spotkanie wpisuje Biuro (plik 00, "Co jeszcze jest otwarte").
        'klinika_data' => null,
        'klinika_temat' => '',
        'klinika_link' => '',
    ],
];
