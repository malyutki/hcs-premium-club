<?php

declare(strict_types=1);

namespace App\Modules\Partners\Presentation\Http\Controllers\Panel;

use App\Modules\Partners\Application\SendVerificationEmail;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Presentation\Support\PanelText;
use App\Modules\SharedKernel\Application\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

// POST /panel/weryfikacja/wyslij: ponowny link "Potwierdź adres" (najwyżej 1 na 15 minut i 3 na dobę na adres).
final class ResendVerificationController
{
    public function __invoke(Request $request, SendVerificationEmail $verificationEmail, AuditLog $auditLog): RedirectResponse
    {
        $partner = $request->user('partner');
        assert($partner instanceof Partner);

        if ($partner->hasVerifiedEmail()) {
            return redirect('/panel');
        }

        if (! $verificationEmail->resend($partner)) {
            return redirect('/panel')->with('panel_error', PanelText::get('weryfikacja.limit'));
        }

        $auditLog->record($partner, 'partner.verification_resent', $partner, [], $request->ip());

        return redirect('/panel')->with('panel_status', PanelText::get('weryfikacja.wyslano'));
    }
}
