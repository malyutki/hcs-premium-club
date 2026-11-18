<?php

declare(strict_types=1);

namespace App\Modules\Partners\Presentation\Http\Middleware;

use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Presentation\Support\PanelText;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Kod dla pacjentów tylko z potwierdzonym adresem e-mail (plan etapu B, 1 i 5.3): chroni przed kontem na cudzy adres.
final class EnsureEmailVerified
{
    public function handle(Request $request, Closure $next): Response
    {
        $partner = $request->user('partner');
        if ($partner instanceof Partner && ! $partner->hasVerifiedEmail()) {
            if ($request->expectsJson()) {
                return new JsonResponse(['wolny' => false, 'powod' => 'weryfikacja'], 403);
            }

            return redirect('/panel')->with('panel_error', PanelText::get('weryfikacja.wymagana'));
        }

        return $next($request);
    }
}
