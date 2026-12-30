<?php

declare(strict_types=1);

return [
    // Wersja robocza zostaje poza wyszukiwarkami, dopóki Piotr nie zaakceptuje publikacji.
    'noindex' => (bool) env('HCDS_NOINDEX', true),
    'canonical_base' => 'https://premiumclub.pro-noo-biotics.com',
    // Adresy formularzy: domyślnie endpointy modułów Partners i Academy. Zmienna środowiska nadpisuje adres, pusta zostawia domyślny.
    'rejestracja_endpoint' => env('HCDS_REJESTRACJA_ENDPOINT') ?: '/api/rejestracja',
    'lista_endpoint' => env('HCDS_LISTA_ENDPOINT') ?: '/api/lista-akademii',
    // API sklepu PNB z zamówieniami na kody Partnerów (GET /api/hcds/orders), bez danych klienta.
    'shop_api_url' => env('HCDS_SHOP_API_URL', ''),
    'shop_api_token' => env('HCDS_SHOP_API_TOKEN', ''),
    // API kodów w tym samym sklepie (/api/hcds/codes): osobny token. Pusty: HCDS nie pyta sklepu o kody.
    'shop_codes_api_token' => env('HCDS_SHOP_CODES_API_TOKEN', ''),
    // Automat zakłada i wyłącza kody Partnerów w sklepie. Podgląd łączy się z produkcyjnym sklepem: kod zatwierdzony
    // w Biurze, także dla konta próbnego, staje się tam prawdziwym kodem.
    'shop_codes_auto' => (bool) env('HCDS_SHOP_CODES_AUTO', false),
    // Kody HCDS działają w sklepie od 01.12.2026; wcześniejszych zamówień nie pobieramy.
    'program_start' => '2026-12-01T00:00:00+01:00',
    // Adres Biura dla powiadomień o nowych profilach.
    'biuro_email' => env('HCDS_BIURO_EMAIL', ''),

    // Wartości domyślne ustawień Biura (tabela settings nadpisuje każdy klucz osobno).
    'settings' => [
        // Od 1 do 8 liter A-Z i opcjonalny znak _ (SettingsController::PREFIX_PATTERN): numer dopisuje się do prefiksu (Partner::identifierFor).
        'identifier_prefix' => 'PC_',
        // Dawne prefiksy identyfikatorów: kod nie może ich naśladować (T29).
        'identifier_past_prefixes' => ['HCDS'],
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
        // Ostatnia udana synchronizacja zamówień ze sklepu (ISO 8601).
        'zamowienia_kursor' => null,
        // E-maile programu (poziom, Miesiąc Ochronny, zestawienie prowizji, komplet, ranking tygodniowy; plik 02,
        // rozdział 16): wyłączone, dopóki Piotr nie zatwierdzi treści szablonów.
        'emaile_programu' => false,
        // Dzień wysyłki rankingu tygodniowego: 1 = poniedziałek ... 7 = niedziela.
        'ranking_dzien' => 1,
        // Data ostatniej wysyłki rankingu tygodniowego (RRRR-MM-DD), żeby nie wysłać go dwa razy tego samego dnia.
        'ranking_wyslany' => null,
        // Instrukcja faktury prowizyjnej w Panelu (plik 02, rozdział 7). Dane odbiorcy faktury poda Piotr.
        'faktura_instrukcja' => "Wystaw fakturę na kwotę prowizji netto za ten miesiąc. Dane odbiorcy faktury i termin płatności przekaże Biuro PNB Premium Club. W opisie wpisz: prowizja PNB Premium Club za {miesiac}, identyfikator {identyfikator}.",
    ],
];
