<?php

declare(strict_types=1);

// Teksty zgód z formularza rejestracji (v1, sekcja 18.2), bez zmiany brzmienia (plik 03).
// Przy koncie zapisuje się 'wersja' (partners.consents_version): po każdej zmianie tekstu podnieś numer.
// Słowa w {nawiasach} są linkiem do /regulamin.
return [
    'wersja' => 1,
    'teksty' => [
        'zgoda_regulamin' => 'Akceptuję {regulamin programu}. (wymagane)',
        'oswiadczenie_apz' => 'Oświadczam, że nie współpracuję z siecią APZ i nie uczestniczę w programie Liga Ekspertów PNB. (wymagane)',
        'zgoda_dane' => 'Zgoda na przetwarzanie danych w celu prowadzenia konta. (wymagane)',
        'newsletter' => 'Chcę dostawać newsletter merytoryczny. (opcjonalnie)',
    ],
];
