<?php

declare(strict_types=1);

namespace App\Modules\SharedKernel\Infrastructure\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Ochrona formularzy bez ciasteczek (zamiast CSRF): nagłówek Origin musi być dokładnie adresem z APP_URL.
// Brak nagłówka też odrzucamy, bo przeglądarka wysyła go przy każdym fetch POST.
final class RequireSameOrigin
{
    public function handle(Request $request, Closure $next): Response
    {
        $origin = $request->headers->get('Origin');
        $expected = self::expectedOrigin((string) config('app.url'));

        if ($origin === null || $expected === null || strtolower($origin) !== $expected) {
            return new JsonResponse(['error' => 'origin'], 403);
        }

        return $next($request);
    }

    public static function expectedOrigin(string $appUrl): ?string
    {
        $parts = parse_url($appUrl);
        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }
        $scheme = strtolower($parts['scheme']);
        $port = $parts['port'] ?? null;
        $defaultPort = ['http' => 80, 'https' => 443][$scheme] ?? null;

        return $scheme . '://' . strtolower($parts['host']) . ($port !== null && $port !== $defaultPort ? ':' . $port : '');
    }
}
