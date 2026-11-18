<?php

declare(strict_types=1);

namespace App\Modules\SharedKernel\Infrastructure\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Panel Partnera i Biuro tylko przez HTTPS (plan etapu B, 5.3). W produkcji zapytanie po http dostaje stałe przekierowanie.
// Adres docelowy budujemy z hosta z APP_URL, nie z nagłówka Host. Schemat z tunelu: X-Forwarded-Proto (bootstrap/app.php).
final class RequireHttps
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->secure() || ! app()->environment('production')) {
            return $next($request);
        }

        $url = parse_url((string) config('app.url'));
        $host = $url['host'] ?? $request->getHost();
        // Port z APP_URL tylko przy adresie https; port adresu http do https nie pasuje.
        if (isset($url['port']) && ($url['scheme'] ?? '') === 'https') {
            $host .= ':' . $url['port'];
        }

        return new RedirectResponse('https://' . $host . $request->getRequestUri(), 301);
    }
}
