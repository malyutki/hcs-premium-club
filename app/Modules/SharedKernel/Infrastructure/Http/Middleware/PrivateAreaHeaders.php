<?php

declare(strict_types=1);

namespace App\Modules\SharedKernel\Infrastructure\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Panel Partnera i Biuro (plan etapu B, 5.3): poza wyszukiwarkami, bez zapisu w pamięci podręcznej, bez osadzania w ramkach.
final class PrivateAreaHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Frame-Options', 'DENY');

        return $response;
    }
}
