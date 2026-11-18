<?php

declare(strict_types=1);

namespace App\Modules\Partners\Presentation\Http\Middleware;

use App\Modules\Partners\Domain\Partner;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Odrzucony, wykluczony albo zamknięty profil widzi tylko ekran informacji na /panel (plan etapu B, 5.3).
final class EnsurePanelAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $partner = $request->user('partner');
        if ($partner instanceof Partner && $partner->isLockedOut()) {
            return $request->expectsJson() ? new JsonResponse(['error' => 'brak_dostepu'], 403) : new RedirectResponse('/panel');
        }

        return $next($request);
    }
}
