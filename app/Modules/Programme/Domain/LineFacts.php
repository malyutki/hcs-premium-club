<?php

declare(strict_types=1);

namespace App\Modules\Programme\Domain;

// Naliczanie z pliku 02 (rozdział 5) po zmianach z maila z 01.12.2026 (plan etapu C, sekcja 5).
final class LineFacts
{
    public const int SHOT_COURSE = 30;

    public const array D3_SLUGS = ['d3-k2-chaga-biotic', 'd3-k2-chaga-biotic-forte'];

    // Produkt kupiony osobno: netto z całej pozycji po rabacie, punkty za sztukę; z pozycji shotów do podstawy
    // cashbacku wchodzi tyle sztuk, ile mieści pełnych trzydziestek.
    public static function forProduct(CatalogEntry $product, int $quantity, int $grossMinor, int $discountMinor): LineFact
    {
        $net = Money::netFromGross($grossMinor - $discountMinor, $product->vatRateBp);
        $eligible = $net;
        if ($product->isShot) {
            $courses = intdiv($quantity, self::SHOT_COURSE) * self::SHOT_COURSE;
            $eligible = $quantity > 0 ? intdiv($net * $courses * 2 + $quantity, 2 * $quantity) : 0;
        }

        return new LineFact(
            $product->productId,
            $product->pointsTenths * $quantity,
            $net,
            $eligible,
            in_array($product->slug, self::D3_SLUGS, true) ? $quantity : 0,
        );
    }

    /**
     * Zestaw: cena po rabacie dzielona między płatne składniki proporcjonalnie do ceny katalogowej brutto razy ilość
     * (metoda największej reszty), każda część na netto według VAT składnika. Gratis bez punktów i bez części ceny.
     * Shoty w zestawach to pełne kuracje, więc całe wchodzą do podstawy cashbacku.
     *
     * @param list<BundleComponent> $components
     * @return list<LineFact>
     */
    public static function forBundle(array $components, int $quantity, int $grossMinor, int $discountMinor): array
    {
        $paid = array_values(array_filter($components, static fn (BundleComponent $c): bool => ! $c->isGift));
        if ($paid === []) {
            return [];
        }
        $parts = Money::split($grossMinor - $discountMinor, array_map(
            static fn (BundleComponent $c): int => $c->product->priceMinor * $c->quantity,
            $paid,
        ));
        $facts = [];
        foreach ($paid as $index => $component) {
            $net = Money::netFromGross($parts[$index], $component->product->vatRateBp);
            $units = $component->quantity * $quantity;
            $facts[] = new LineFact(
                $component->product->productId,
                $component->product->pointsTenths * $units,
                $net,
                $net,
                in_array($component->product->slug, self::D3_SLUGS, true) ? $units : 0,
            );
        }

        return $facts;
    }
}
