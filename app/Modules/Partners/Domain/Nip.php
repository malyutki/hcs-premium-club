<?php

declare(strict_types=1);

namespace App\Modules\Partners\Domain;

// NIP: 10 cyfr z cyfrą kontrolną (wagi 6, 5, 7, 2, 3, 4, 5, 6, 7, suma modulo 11).
final class Nip
{
    private const array WEIGHTS = [6, 5, 7, 2, 3, 4, 5, 6, 7];

    // Bez spacji, łączników i prefiksu PL; null, gdy to nie jest poprawny NIP.
    public static function normalize(string $value): ?string
    {
        $digits = preg_replace('/[\s-]/u', '', mb_strtoupper(trim($value))) ?? '';
        if (str_starts_with($digits, 'PL')) {
            $digits = substr($digits, 2);
        }
        if (preg_match('/^\d{10}$/', $digits) !== 1) {
            return null;
        }

        $sum = 0;
        foreach (self::WEIGHTS as $index => $weight) {
            $sum += $weight * (int) $digits[$index];
        }
        $check = $sum % 11;

        return $check !== 10 && $check === (int) $digits[9] ? $digits : null;
    }
}
