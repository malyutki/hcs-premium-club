<?php

declare(strict_types=1);

namespace App\Modules\Programme\Domain;

// Arytmetyka w groszach na liczbach całkowitych, zaokrąglenie do grosza połówkami w górę (plan etapu C, sekcja 5).
final class Money
{
    // Netto z brutto przy stawce VAT w setnych procentu (8% = 800).
    public static function netFromGross(int $grossMinor, int $vatRateBp): int
    {
        return self::divideRounded($grossMinor * 10000, 10000 + $vatRateBp);
    }

    // Procent kwoty, stawka w setnych procentu (13,65% = 1365).
    public static function percentOf(int $minor, int $rateBp): int
    {
        return self::divideRounded($minor * $rateBp, 10000);
    }

    /**
     * Podział kwoty proporcjonalnie do wag metodą największej reszty: części sumują się dokładnie do kwoty.
     * Przy równych resztach pierwszeństwo ma wcześniejsza pozycja.
     *
     * @param list<int> $weights
     * @return list<int>
     */
    public static function split(int $totalMinor, array $weights): array
    {
        $sum = array_sum($weights);
        if ($sum <= 0) {
            throw new \InvalidArgumentException('Wagi podziału muszą być dodatnie.');
        }
        $parts = [];
        $remainders = [];
        foreach ($weights as $index => $weight) {
            $parts[$index] = intdiv($totalMinor * $weight, $sum);
            $remainders[$index] = ($totalMinor * $weight) % $sum;
        }
        $left = $totalMinor - array_sum($parts);
        $order = array_keys($remainders);
        usort($order, static fn (int $a, int $b): int => [$remainders[$b], $a] <=> [$remainders[$a], $b]);
        foreach (array_slice($order, 0, $left) as $index) {
            $parts[$index]++;
        }

        return $parts;
    }

    private static function divideRounded(int $numerator, int $denominator): int
    {
        $sign = $numerator < 0 ? -1 : 1;

        return $sign * intdiv(abs($numerator) * 2 + $denominator, 2 * $denominator);
    }
}
