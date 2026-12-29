<?php

declare(strict_types=1);

namespace App\Modules\SharedKernel\Domain;

// API kodów Partnerów w sklepie PNB (/api/hcds/codes; docs/etap-c/PLAN_KODY_W_SKLEPIE.md, 4.2). HCDS podaje tylko nazwę
// kodu i jego tajny identyfikator (reference): ile kod daje zniżki, wie wyłącznie sklep.
interface ShopCodesClient
{
    // Czy jest adres i token. Bez nich HCDS nie pyta sklepu o kody w żadnym miejscu.
    public function configured(): bool;

    // Zakłada działający kod. Powtórzenie z tym samym identyfikatorem niczego nie zmienia.
    public function create(string $code, string $reference): ShopCodeResult;

    // Wyłącza kod na stałe. Kodu, który nigdy nie powstał, też już nie da się potem założyć.
    public function retire(string $code, string $reference): ShopCodeResult;

    // Czy nazwa jest w sklepie zajęta; null, gdy sklep nie odpowiedział w krótkim czasie.
    public function nameTaken(string $code): ?bool;

    /**
     * Kody HCDS w sklepie, bez wycofanych. Rzuca wyjątek, gdy lista jest niepełna.
     *
     * @return array<string, array{active: bool, matches_template: bool}>
     */
    public function all(): array;
}
