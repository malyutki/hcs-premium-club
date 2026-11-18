<?php

declare(strict_types=1);

namespace App\Modules\Partners\Presentation\Http\Controllers;

use App\Modules\Partners\Application\EmailVerificationLink;
use App\Modules\Partners\Domain\Partner;
use App\Modules\SharedKernel\Application\AuditLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

// Link z e-maila "Potwierdź adres" (podpis sprawdza middleware signed:relative). Potwierdza adres, ale nie loguje.
final class VerifyEmailController
{
    public function __invoke(Request $request, int $id, string $hash, AuditLog $auditLog): RedirectResponse
    {
        $partner = Partner::query()->find($id);
        if ($partner === null || ! hash_equals(EmailVerificationLink::hash($partner), $hash)) {
            abort(403);
        }

        if (! $partner->hasVerifiedEmail()) {
            $partner->forceFill(['email_verified_at' => now()])->save();
            $auditLog->record($partner, 'partner.email_verified', $partner, [], $request->ip());
        }

        return new RedirectResponse(rtrim((string) config('app.url'), '/') . '/panel');
    }
}
