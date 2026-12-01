<?php

declare(strict_types=1);

namespace App\Modules\Programme\Application;

use DateTimeImmutable;

// Wąskie API sklepu PNB (GET /api/hcds/orders): zamówienia z kodami Partnerów, bez danych klienta.
// Jedna synchronizacja: pierwsza strona bez $until i $after; sklep podaje as_of (swój czas), kolejne strony idą
// z until = as_of i after = next_after. Następna synchronizacja zaczyna od as_of minus zakładka.
interface ShopOrdersClient
{
    /**
     * @param list<string> $codes
     * @return array{orders: list<array{id: string, code: string, code_id?: string, discount_minor?: int, placed_at: string, paid_at: string, cancelled_at: string|null, refunded_at: string|null, lines: list<array{id: int, reference: string, type: string, quantity: int, line_total_minor: int, discount_minor: int|null}>}>, as_of: string, next_after: string|null}
     */
    public function page(DateTimeImmutable $since, array $codes, ?string $until = null, ?string $after = null): array;
}
