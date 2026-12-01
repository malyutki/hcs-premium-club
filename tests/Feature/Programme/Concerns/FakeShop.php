<?php

declare(strict_types=1);

namespace Tests\Feature\Programme\Concerns;

use App\Modules\Programme\Application\ShopOrdersClient;
use DateTimeImmutable;

// Sklep PNB w testach: zwraca zadane zamówienia i zapamiętuje zapytania.
final class FakeShop implements ShopOrdersClient
{
    /** @var list<array<string, mixed>> */
    public array $orders = [];

    /** @var list<array{since: string, codes: list<string>, until: string|null, after: string|null}> */
    public array $requests = [];

    // Czas sklepu podawany jako as_of; strony po $perPage zamówień w kolejności id.
    public string $asOf = '2026-12-10T12:00:00+00:00';

    public int $perPage = 200;

    public function page(DateTimeImmutable $since, array $codes, ?string $until = null, ?string $after = null): array
    {
        $this->requests[] = ['since' => $since->format(DATE_ATOM), 'codes' => $codes, 'until' => $until, 'after' => $after];
        $matching = array_values(array_filter($this->orders, static fn (array $order): bool => in_array($order['code'], $codes, true) && ($after === null || strcmp($order['id'], $after) > 0)));
        usort($matching, static fn (array $a, array $b): int => strcmp($a['id'], $b['id']));
        $more = count($matching) > $this->perPage;
        $matching = array_slice($matching, 0, $this->perPage);

        /** @var array{orders: list<array{id: string, code: string, placed_at: string, paid_at: string, cancelled_at: string|null, refunded_at: string|null, lines: list<array{id: int, reference: string, type: string, quantity: int, line_total_minor: int, discount_minor: int|null}>}>, as_of: string, next_after: string|null} */
        return ['orders' => $matching, 'as_of' => $until ?? $this->asOf, 'next_after' => $more ? end($matching)['id'] : null];
    }

    /** @param list<array{0: int, 1: string, 2: string, 3: int, 4: int, 5: int|null}> $lines [id, type, reference, quantity, gross, discount] */
    public function add(string $id, string $code, string $paidAt, array $lines, ?string $cancelledAt = null, ?string $refundedAt = null): void
    {
        $this->orders = array_values(array_filter($this->orders, static fn (array $order): bool => $order['id'] !== $id));
        $this->orders[] = [
            'id' => $id,
            'code' => $code,
            'placed_at' => $paidAt,
            'paid_at' => $paidAt,
            'cancelled_at' => $cancelledAt,
            'refunded_at' => $refundedAt,
            'lines' => array_map(static fn (array $l): array => [
                'id' => $l[0], 'type' => $l[1], 'reference' => $l[2], 'quantity' => $l[3], 'line_total_minor' => $l[4], 'discount_minor' => $l[5],
            ], $lines),
        ];
    }
}
