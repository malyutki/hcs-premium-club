<?php

declare(strict_types=1);

// Akademia HCDS: teksty wklejone znak w znak (poprawki Piotra z 13.11.2026, plik 01, Z3, i plik 03).
// Nazwy warsztatów mogą się zmienić po 22 listopada: zmieniasz je tylko tutaj.
$warsztaty = ['Od wywiadu do decyzji', 'Kobieta 35+ w gabinecie', 'Gabinet, który zarabia', 'Pacjent na lekach'];

return [
    'warsztaty' => $warsztaty,
    'kroki' => [
        ['Warsztaty stacjonarne', 'Dwa dni w małej grupie, na prawdziwych przypadkach. Cztery warsztaty: ' . implode(', ', $warsztaty) . '.'],
        ['Doszkolenie online', 'Krótkie kursy po kilka lekcji, do których wracasz, kiedy potrzebujesz. Każdy obszar zamykasz quizem i checklistą.'],
        ['Premium', 'Praca na przypadkach z superwizją. Dla osób po pierwszym warsztacie i po doszkoleniu online.'],
    ],
    'miasta' => ['Poznań', 'Warszawa', 'Kraków', 'Katowice', 'Wrocław', 'Łódź', 'Gdańsk', 'Lublin', 'Rzeszów', 'Szczecin', 'Białystok', 'Toruń / Bydgoszcz', 'Inne'],
    // Tekst idzie jeszcze do prawnika: podmieniasz go tylko tutaj. Słowa w {link} są linkiem do Polityki prywatności.
    'administrator' => 'Administratorem danych z listy oczekujących jest Piotr Kaczka - Professional Pharma, Body and Health Consulting (PPBHC), ul. Warszawska 39, 35-205 Rzeszów. Twój e-mail i miasto wykorzystamy tylko po to, żeby napisać o terminach i miastach warsztatów. Szczegóły znajdziesz w {Polityce prywatności}.',
    // Wersja tekstu o administratorze, zapisywana przy wpisie na listę (academy_waitlist.consent_text_version). Po zmianie tekstu podnieś numer.
    'administrator_wersja' => 1,
];
