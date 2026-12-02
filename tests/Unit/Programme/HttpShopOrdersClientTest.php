<?php

declare(strict_types=1);

namespace Tests\Unit\Programme;

use App\Modules\Programme\Infrastructure\Shop\HttpShopOrdersClient;
use DateTimeImmutable;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

// Token sklepu idzie wyłącznie po HTTPS (przegląd końcowy, E3).
final class HttpShopOrdersClientTest extends TestCase
{
    #[Test]
    public function refuses_a_plain_http_shop_address_before_sending_the_token(): void
    {
        Http::fake();
        $client = new HttpShopOrdersClient('http://pro-noo-biotics.com', str_repeat('t', 40));

        try {
            $client->page(new DateTimeImmutable('2026-12-01'), ['ANNA']);
            self::fail('Adres http powinien zostać odrzucony.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('https://', $exception->getMessage());
        }
        Http::assertNothingSent();
    }

    #[Test]
    public function sends_the_window_and_codes_to_an_https_shop(): void
    {
        Http::fake(['*' => Http::response(['orders' => [], 'as_of' => '2026-12-10T12:00:00+00:00', 'next_after' => null])]);
        $client = new HttpShopOrdersClient('https://pro-noo-biotics.com/', str_repeat('t', 40));

        $result = $client->page(new DateTimeImmutable('2026-12-01T00:00:00+01:00'), ['ANNA'], '2026-12-10T12:00:00+00:00');

        self::assertSame('2026-12-10T12:00:00+00:00', $result['as_of']);
        Http::assertSent(static fn ($request): bool => str_starts_with($request->url(), 'https://pro-noo-biotics.com/api/hcds/orders?')
            && $request->hasHeader('Authorization', 'Bearer ' . str_repeat('t', 40))
            && $request['until'] === '2026-12-10T12:00:00+00:00'
            && $request['codes'] === ['ANNA']);
    }
}
