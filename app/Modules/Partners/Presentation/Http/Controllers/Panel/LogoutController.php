<?php

declare(strict_types=1);

namespace App\Modules\Partners\Presentation\Http\Controllers\Panel;

use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Presentation\Support\PanelText;
use App\Modules\SharedKernel\Application\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

// POST /panel/wyloguj: koniec sesji i nowy token CSRF.
final class LogoutController
{
    public function __invoke(Request $request, AuditLog $auditLog): RedirectResponse
    {
        $partner = $request->user('partner');
        if ($partner instanceof Partner) {
            $auditLog->record($partner, 'partner.logged_out', $partner, [], $request->ip());
        }

        Auth::guard('partner')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/panel')->with('panel_status', PanelText::get('logowanie.wylogowano'));
    }
}
