<?php

declare(strict_types=1);

// Domyślne treści e-maili (plan etapu B, §2 pkt 7 i §5.7). Biuro może je nadpisać w tabeli email_templates.
// WERSJE ROBOCZE: treści napisze Piotr (plik 02, wiersz 296). Nie wysyłamy ich prawdziwym osobom przed akceptacją.
// Znaczniki: {imie}, {kod}, {link}, {powod}, {identyfikator}; e-maile programu także {poziom}, {miesiac}, {kwota},
// {miejsce}, {punkty}, {punkty_rok}, {brakuje}. E-maile programu wysyłają się dopiero po włączeniu w ustawieniach Biura. Tylko zwykły łącznik "-", bez długich myślników.
return [
    'potwierdz_adres' => [
        'label' => 'Potwierdź adres',
        'subject' => 'Potwierdź adres e-mail w PNB Premium Club',
        'body' => <<<'TXT'
            Dzień dobry {imie},

            dziękujemy za założenie konta Partnera PNB Premium Club. Potwierdź, proszę, swój adres e-mail, klikając w link:

            {link}

            Link jest ważny przez 48 godzin. Po potwierdzeniu adresu ustalisz w Panelu Partnera swój kod dla pacjentów.

            Jeśli konto zostało założone bez Twojej wiedzy, zignoruj tę wiadomość.

            Zespół PNB Premium Club
            TXT,
    ],
    'kod_dziala' => [
        'label' => 'Twój kod działa',
        'subject' => 'Twój kod działa',
        'body' => <<<'TXT'
            Dzień dobry {imie},

            Twój kod dla pacjentów {kod} działa już w sklepie PRO-NOO-BIOTICS. Pacjent wpisuje go przy zamówieniu.

            Twój identyfikator Partnera: {identyfikator}.

            Uzupełnij, proszę, w Panelu Partnera dane do rozliczeń: NIP, dane do faktury i adres wysyłki.

            {link}

            Zespół PNB Premium Club
            TXT,
    ],
    'popraw_kod' => [
        'label' => 'Popraw swój kod',
        'subject' => 'Popraw swój kod',
        'body' => <<<'TXT'
            Dzień dobry {imie},

            nie możemy uruchomić kodu {kod}. Powód: {powod}

            Zaloguj się do Panelu Partnera i wpisz nowy kod:

            {link}

            Zespół PNB Premium Club
            TXT,
    ],
    'uzupelnienie' => [
        'label' => 'Potrzebujemy uzupełnienia',
        'subject' => 'Potrzebujemy uzupełnienia',
        'body' => <<<'TXT'
            Dzień dobry {imie},

            zanim zatwierdzimy Twój profil, potrzebujemy uzupełnienia: {powod}

            Odpowiedz na tę wiadomość albo zaloguj się do Panelu Partnera:

            {link}

            Zespół PNB Premium Club
            TXT,
    ],
    'odzyskiwanie_hasla' => [
        'label' => 'Odzyskiwanie hasła',
        'subject' => 'Ustaw nowe hasło do Panelu Partnera',
        'body' => <<<'TXT'
            Dzień dobry {imie},

            otrzymaliśmy prośbę o ustawienie nowego hasła do Panelu Partnera PNB Premium Club. Nowe hasło ustawisz pod tym linkiem:

            {link}

            Link jest ważny przez 60 minut i działa jeden raz. Jeśli to nie Ty, zignoruj tę wiadomość. Hasło pozostanie bez zmian.

            Zespół PNB Premium Club
            TXT,
    ],
    'biuro_nowy_profil' => [
        'label' => 'Powiadomienie Biura o nowym profilu',
        'subject' => 'Nowy profil Partnera do oceny',
        'body' => <<<'TXT'
            Nowy profil Partnera czeka na ocenę.

            Imię i nazwisko: {imie}

            Kolejka profili w Biurze PNB Premium Club:

            {link}
            TXT,
    ],
    'masz_juz_konto' => [
        'label' => 'Masz już konto',
        'subject' => 'Masz już konto Partnera PNB Premium Club',
        'body' => <<<'TXT'
            Dzień dobry {imie},

            ktoś próbował założyć konto Partnera PNB Premium Club na ten adres e-mail, ale konto już istnieje. Zaloguj się do Panelu Partnera:

            {link}

            Jeśli nie pamiętasz hasła, ustaw nowe na stronie logowania. Jeśli to nie Ty, zignoruj tę wiadomość.

            Zespół PNB Premium Club
            TXT,
    ],
    'poziom_na_miesiac' => [
        'label' => 'Twój poziom na ten miesiąc',
        'subject' => 'Twój poziom w programie PNB Premium Club: {miesiac}',
        'body' => <<<'TXT'
            Dzień dobry {imie},

            zamknęliśmy poprzedni miesiąc. Twój poziom w miesiącu {miesiac}: {poziom}.

            Punkty, prowizję i ranking zobaczysz w Panelu Partnera:

            {link}

            Zespół PNB Premium Club
            TXT,
    ],
    'miesiac_ochronny' => [
        'label' => 'Miesiąc Ochronny',
        'subject' => 'Miesiąc Ochronny w programie PNB Premium Club',
        'body' => <<<'TXT'
            Dzień dobry {imie},

            w poprzednim miesiącu nie udało się utrzymać progu poziomu {poziom}. W miesiącu {miesiac} zachowujesz poziom {poziom} w ramach Miesiąca Ochronnego.

            Żeby utrzymać poziom na kolejny miesiąc, w tym miesiącu potrzebny jest próg poziomu. Szczegóły w Panelu Partnera:

            {link}

            Zespół PNB Premium Club
            TXT,
    ],
    'zestawienie_prowizji' => [
        'label' => 'Zestawienie prowizji',
        'subject' => 'Zestawienie prowizji za {miesiac}',
        'body' => <<<'TXT'
            Dzień dobry {imie},

            Twoja prowizja za {miesiac} wynosi {kwota} netto.

            Zestawienie zamówień, instrukcję wystawienia faktury i miejsce na jej wgranie znajdziesz w Panelu Partnera:

            {link}

            Zespół PNB Premium Club
            TXT,
    ],
    'komplet_gabinetowy' => [
        'label' => 'Komplet gabinetowy w drodze',
        'subject' => 'Komplet gabinetowy w drodze',
        'body' => <<<'TXT'
            Dzień dobry {imie},

            dziękujemy za trzy miesiące z rzędu powyżej poziomu Registered Partner. Wysłaliśmy Ci komplet gabinetowy na adres do wysyłki z Panelu Partnera.

            {link}

            Zespół PNB Premium Club
            TXT,
    ],
    'ranking_tygodniowy' => [
        'label' => 'Twoje miejsce w rankingu',
        'subject' => 'Twoje miejsce w rankingu PNB Premium Club',
        'body' => <<<'TXT'
            Dzień dobry {imie},

            Twoje miejsce w rankingu tego miesiąca: {miejsce} (identyfikator {identyfikator}).

            Punkty w tym miesiącu: {punkty}. Od początku roku: {punkty_rok}.
            {brakuje}

            Pełny ranking w Panelu Partnera:

            {link}

            Zespół PNB Premium Club
            TXT,
    ],
];
