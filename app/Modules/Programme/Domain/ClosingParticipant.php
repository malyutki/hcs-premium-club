<?php

declare(strict_types=1);

namespace App\Modules\Programme\Domain;

// Uczestnik zamknięcia miesiąca: wynik z zamykanego miesiąca i poziom, który w nim miał.
final readonly class ClosingParticipant
{
    public function __construct(
        public int $partnerId,
        public string $identifier,
        // Poziom w zamykanym miesiącu i czy był to Miesiąc Ochronny.
        public string $level,
        public bool $protected,
        public int $pointsTenths,
        public int $netMinor,
        public int $d3Packages,
    ) {
    }

    /** @return array{int, int, int} klucz rankingu: punkty, netto, opakowania D3+K2 (malejąco) */
    public function rankingKey(): array
    {
        return [$this->pointsTenths, $this->netMinor, $this->d3Packages];
    }
}
