<?php

declare(strict_types=1);

namespace App\Modules\Programme\Domain;

// Poziomy programu (plik 02, rozdziały 6-7; mail z 01.12.2026): progi z jednego miesiąca, limity miejsc, cashback.
// Stawki prowizji są przy produkcie w katalogu (kolumna według poziomu).
final class Level
{
    public const string REGISTERED = 'registered_partner';
    public const string ACTIVE = 'active_specialist';
    public const string CLINICAL = 'clinical_expert';
    public const string ELITE = 'elite_authority';

    // Od najniższego.
    public const array ORDER = [self::REGISTERED, self::ACTIVE, self::CLINICAL, self::ELITE];

    // Progi: punkty w dziesiątych, netto w groszach (oba warunki łącznie).
    public const array THRESHOLDS = [
        self::ACTIVE => ['points' => 1000, 'net' => 0],
        self::CLINICAL => ['points' => 4000, 'net' => 350000],
        self::ELITE => ['points' => 10000, 'net' => 1000000],
    ];

    // Limity miejsc dla osób z bieżącego rankingu (Miesiąc Ochronny jest ponad limitem).
    public const array LIMITS = [self::CLINICAL => 25, self::ELITE => 5];

    // Cashback: procent prowizji (setne procentu), od podstawy bez shotów kupionych pojedynczo.
    public const array CASHBACK_BP = [self::REGISTERED => 0, self::ACTIVE => 500, self::CLINICAL => 2000, self::ELITE => 5000];

    public const array RATE_COLUMNS = [
        self::REGISTERED => 'rate_bp_registered',
        self::ACTIVE => 'rate_bp_active',
        self::CLINICAL => 'rate_bp_clinical',
        self::ELITE => 'rate_bp_elite',
    ];

    // Poziomy chronione Miesiącem Ochronnym.
    public const array PROTECTABLE = [self::CLINICAL, self::ELITE];

    public static function normalize(?string $level): string
    {
        return in_array($level, self::ORDER, true) ? $level : self::REGISTERED;
    }

    public static function meets(string $level, int $points, int $net): bool
    {
        if ($level === self::REGISTERED) {
            return true;
        }
        $threshold = self::THRESHOLDS[$level];

        return $points >= $threshold['points'] && $net >= $threshold['net'];
    }

    public static function rank(string $level): int
    {
        return (int) array_search(self::normalize($level), self::ORDER, true);
    }
}
