<?php

declare(strict_types=1);

namespace App\Modules\SharedKernel\Domain;

final class EmailAddress
{
    // Wzór adresu z formularzy v1 (app.js, problem()); serwer sprawdza ten sam.
    public const string FORM_PATTERN = '/^[^\s@]+@[^\s@]+\.[^\s@]+$/u';

    // Jeden zapis adresu w całej bazie: bez spacji na brzegach, małymi literami.
    public static function normalize(?string $email): ?string
    {
        return $email === null ? null : mb_strtolower(trim($email));
    }
}
