<?php

declare(strict_types=1);

namespace App\Modules\Programme\Infrastructure\Shop;

use App\Modules\Programme\Application\ShopOrdersClient;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class HttpShopOrdersClient implements ShopOrdersClient
{
    public function __construct(private readonly string $baseUrl, private readonly string $token)
    {
    }

    public function page(DateTimeImmutable $since, array $codes, ?string $until = null, ?string $after = null): array
    {
        if ($this->baseUrl === '' || $this->token === '') {
            throw new RuntimeException('Brak adresu albo tokenu API sklepu PNB (HCDS_SHOP_API_URL, HCDS_SHOP_API_TOKEN).');
        }
        // Token tylko po HTTPS: przy adresie http poszedłby otwartym tekstem jeszcze przed przekierowaniem.
        if (parse_url($this->baseUrl, PHP_URL_SCHEME) !== 'https') {
            throw new RuntimeException('Adres API sklepu PNB (HCDS_SHOP_API_URL) musi zaczynać się od https://.');
        }
        $response = Http::withToken($this->token)->acceptJson()->withoutRedirecting()->timeout(20)->retry(2, 500, throw: false)
            ->get(rtrim($this->baseUrl, '/') . '/api/hcds/orders', array_filter([
                'since' => $since->format(DateTimeInterface::ATOM),
                'until' => $until,
                'after' => $after,
                'codes' => $codes,
            ], static fn (mixed $value): bool => $value !== null));
        if (! $response->successful()) {
            throw new RuntimeException('API sklepu PNB odpowiedziało kodem ' . $response->status() . '.');
        }
        $body = $response->json();
        if (! is_array($body) || ! is_array($body['orders'] ?? null) || ! is_string($body['as_of'] ?? null)) {
            throw new RuntimeException('Nieoczekiwana odpowiedź API sklepu PNB.');
        }

        /** @var array{orders: list<array{id: string, code: string, code_id?: string, discount_minor?: int, placed_at: string, paid_at: string, cancelled_at: string|null, refunded_at: string|null, lines: list<array{id: int, reference: string, type: string, quantity: int, line_total_minor: int, discount_minor: int|null}>}>, as_of: string, next_after: string|null} $body */
        return $body;
    }
}
