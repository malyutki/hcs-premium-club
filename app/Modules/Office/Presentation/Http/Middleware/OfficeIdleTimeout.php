<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Http\Middleware;

use App\Modules\Office\Presentation\Support\OfficeSession;
use App\Modules\Office\Presentation\Support\OfficeText;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

// Biuro: wylogowanie po 30 minutach bezczynności (plan etapu B, 5.6), niezależnie od SESSION_LIFETIME.
// Czas ostatniego zapytania leży w sesji; każde zapytanie zalogowanego konta go odświeża.
final class OfficeIdleTimeout
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::guard('office')->check()) {
            if (OfficeSession::idle($request)) {
                Auth::guard('office')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect('/biuro')->with('biuro_error', OfficeText::get('logowanie.bezczynnosc'));
            }
            OfficeSession::touch($request);
        }

        return $next($request);
    }
}
