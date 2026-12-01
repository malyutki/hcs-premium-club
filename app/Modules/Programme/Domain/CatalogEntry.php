<?php

declare(strict_types=1);

namespace App\Modules\Programme\Domain;

// Produkt katalogu w chwili naliczenia: to, czego potrzebuje naliczenie faktów (bez stawek prowizji).
final readonly class CatalogEntry
{
    public function __construct(
        public int $productId,
        public string $slug,
        public bool $isShot,
        public int $vatRateBp,
        public int $priceMinor,
        public int $pointsTenths,
    ) {
    }
}
