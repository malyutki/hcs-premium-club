<?php

declare(strict_types=1);

namespace App\Modules\Programme\Domain;

// Fakt z jednej pozycji zamówienia dla jednego produktu (składnika zestawu albo produktu kupionego osobno).
final readonly class LineFact
{
    public function __construct(
        public int $productId,
        public int $pointsTenths,
        public int $netMinor,
        // Netto, od którego prowizja wchodzi do podstawy cashbacku (bez shotów kupionych pojedynczo).
        public int $cashbackEligibleNetMinor,
        // Opakowania D3+K2 CHAGA i CHAGA FORTE (trzecie kryterium rankingu).
        public int $d3Packages,
    ) {
    }
}
