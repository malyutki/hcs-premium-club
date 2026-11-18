<?php

declare(strict_types=1);

namespace App\Modules\SharedKernel\Infrastructure\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Tylko application/json: zwykły formularz z obcej strony (bez zapytania wstępnego CORS) nie przejdzie.
final class RequireJson
{
    public function handle(Request $request, Closure $next): Response
    {
        $type = strtolower(trim(explode(';', (string) $request->headers->get('Content-Type'))[0]));

        if ($type !== 'application/json') {
            return new JsonResponse(['error' => 'content_type'], 415);
        }

        return $next($request);
    }
}
