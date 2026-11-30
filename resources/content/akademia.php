<?php

declare(strict_types=1);

// Akademia HCDS: lista miast i tekst o administratorze danych (poprawki Piotra z 13.11.2026, plik 01, Z3, i plik 03).
// Od 26.11.2026 (plik 06, Z16) karta mówi tylko o warsztatach stacjonarnych; jej tekst jest w widoku sekcji.

return [
    'miasta' => ['Poznań', 'Warszawa', 'Kraków', 'Katowice', 'Wrocław', 'Łódź', 'Gdańsk', 'Lublin', 'Rzeszów', 'Szczecin', 'Białystok', 'Toruń / Bydgoszcz', 'Inne'],
    // Tekst idzie jeszcze do prawnika: podmieniasz go tylko tutaj. Słowa w {link} są linkiem do Polityki prywatności.
    'administrator' => 'Administratorem danych z listy oczekujących jest Piotr Kaczka - Professional Pharma, Body and Health Consulting (PPBHC), ul. Warszawska 39, 35-205 Rzeszów. Twój e-mail i miasto wykorzystamy tylko po to, żeby napisać o terminach i miastach warsztatów. Szczegóły znajdziesz w {Polityce prywatności}.',
    // Wersja tekstu o administratorze, zapisywana przy wpisie na listę (academy_waitlist.consent_text_version). Po zmianie tekstu podnieś numer.
    'administrator_wersja' => 1,
];
