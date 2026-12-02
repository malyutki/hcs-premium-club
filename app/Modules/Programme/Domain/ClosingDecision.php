<?php

declare(strict_types=1);

namespace App\Modules\Programme\Domain;

// Wynik zamknięcia dla jednej osoby: poziom na kolejny miesiąc i miejsce w rankingu zamykanego miesiąca.
final readonly class ClosingDecision
{
    public function __construct(
        public int $partnerId,
        public string $level,
        public bool $protected,
        public int $place,
        public string $reason,
    ) {
    }
}
