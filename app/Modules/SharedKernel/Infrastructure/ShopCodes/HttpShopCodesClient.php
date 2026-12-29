<?php

declare(strict_types=1);

namespace App\Modules\SharedKernel\Infrastructure\ShopCodes;

use App\Modules\SharedKernel\Domain\ShopCodeResult;
use App\Modules\SharedKernel\Domain\ShopCodesClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class HttpShopCodesClient implements ShopCodesClient
{
    private const array REFUSALS = ['taken', 'retired', 'inactive', 'not_managed', 'reference_mismatch', 'template_invalid'];

    // Panel czeka na odpowiedź sklepu przy wpisywaniu kodu, więc krótko; bez odpowiedzi rozstrzygnie zakładanie kodu.
    private const int NAME_CHECK_SECONDS = 3;

    private const int WRITE_SECONDS = 15;

    public function __construct(private readonly string $baseUrl, private readonly string $token)
    {
    }

    public function configured(): bool
    {
        // Token tylko po HTTPS: przy adresie http poszedłby otwartym tekstem.
        return $this->token !== '' && parse_url($this->baseUrl, PHP_URL_SCHEME) === 'https';
    }

    public function create(string $code, string $reference): ShopCodeResult
    {
        return $this->write(fn (PendingRequest $http): Response => $http->put($this->url($code), ['reference' => $reference]));
    }

    public function retire(string $code, string $reference): ShopCodeResult
    {
        return $this->write(fn (PendingRequest $http): Response => $http->post($this->url($code) . '/retire', ['reference' => $reference]));
    }

    public function nameTaken(string $code): ?bool
    {
        if (! $this->configured()) {
            return null;
        }
        try {
            $response = $this->http(self::NAME_CHECK_SECONDS)->get($this->url($code));
        } catch (ConnectionException) {
            return null;
        }
        $exists = $response->successful() ? $response->json('exists') : null;

        return is_bool($exists) ? $exists : null;
    }

    public function all(): array
    {
        if (! $this->configured()) {
            throw new RuntimeException('Brak adresu https albo tokenu API kodów sklepu PNB (HCDS_SHOP_API_URL, HCDS_SHOP_CODES_API_TOKEN).');
        }
        $codes = [];
        $after = null;
        do {
            $response = $this->http(self::WRITE_SECONDS)->get($this->url(), $after === null ? [] : ['after' => $after]);
            $rows = $response->successful() ? $response->json('codes') : null;
            if (! is_array($rows)) {
                throw new RuntimeException('API kodów sklepu PNB odpowiedziało kodem ' . $response->status() . '.');
            }
            foreach ($rows as $row) {
                $codes[(string) $row['code']] = ['active' => (bool) $row['active'], 'matches_template' => (bool) $row['matches_template']];
            }
            $next = $response->json('next_after');
            // Strona, która nie posuwa się dalej, zapętliłaby porównanie.
            if (is_string($next) && $after !== null && strcmp($next, $after) <= 0) {
                throw new RuntimeException('Nieoczekiwana odpowiedź API kodów sklepu PNB.');
            }
            $after = is_string($next) ? $next : null;
        } while ($after !== null);

        return $codes;
    }

    /** @param callable(PendingRequest): Response $send */
    private function write(callable $send): ShopCodeResult
    {
        if (! $this->configured()) {
            return ShopCodeResult::retry(ShopCodeResult::CONFIGURATION);
        }
        try {
            $response = $send($this->http(self::WRITE_SECONDS));
        } catch (ConnectionException) {
            return ShopCodeResult::retry(ShopCodeResult::NO_ANSWER);
        }
        $reason = $response->json('reason');

        return match (true) {
            $response->ok() && is_string($response->json('code')) => ShopCodeResult::done(),
            in_array($response->status(), [409, 503], true) && in_array($reason, self::REFUSALS, true) => ShopCodeResult::refused($reason),
            // Zły albo brakujący token, limit zapytań, zła prośba: sklep niczego nie zrobił.
            $response->clientError() => ShopCodeResult::retry(ShopCodeResult::CONFIGURATION),
            default => ShopCodeResult::retry(ShopCodeResult::NO_ANSWER),
        };
    }

    // Zapisy bez automatycznego powtarzania: ponawia je zadanie Biura, z zapisanym śladem.
    private function http(int $seconds): PendingRequest
    {
        return Http::withToken($this->token)->acceptJson()->withoutRedirecting()->connectTimeout(min(3, $seconds))->timeout($seconds);
    }

    private function url(string $code = ''): string
    {
        return rtrim($this->baseUrl, '/') . '/api/hcds/codes' . ($code === '' ? '' : '/' . rawurlencode($code));
    }
}
