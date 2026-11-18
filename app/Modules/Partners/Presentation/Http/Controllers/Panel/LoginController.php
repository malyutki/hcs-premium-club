<?php

declare(strict_types=1);

namespace App\Modules\Partners\Presentation\Http\Controllers\Panel;

use App\Modules\Partners\Application\LoginThrottle;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Presentation\Support\PanelText;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Domain\EmailAddress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

// POST /panel/logowanie: e-mail i hasło, bez "zapamiętaj mnie". Ten sam komunikat przy złym adresie i złym haśle.
final class LoginController
{
    // bcrypt bierze pod uwagę najwyżej 72 bajty; dłuższe hasło nie mogło zostać ustawione.
    private const int PASSWORD_MAX_BYTES = 72;

    public function __invoke(Request $request, LoginThrottle $throttle, AuditLog $auditLog): RedirectResponse
    {
        $email = is_string($request->input('email')) ? (string) EmailAddress::normalize($request->input('email')) : '';
        $password = is_string($request->input('password')) ? $request->input('password') : '';

        $missing = array_filter(['email' => $email === '', 'password' => $password === '']);
        if ($missing !== []) {
            return self::back(array_map(static fn (): string => PanelText::get('bledy.required'), $missing), $email);
        }

        $ip = $request->ip();
        if ($throttle->locked($email, $ip)) {
            return self::back(['email' => PanelText::get('logowanie.blokada')], $email);
        }

        $guard = Auth::guard('partner');
        $valid = strlen($password) <= self::PASSWORD_MAX_BYTES && $guard->attempt(['email' => $email, 'password' => $password]);

        if (! $valid) {
            if ($throttle->failed($email, $ip)) {
                $auditLog->record('system', 'partner.login_locked', Partner::query()->where('email', $email)->first(), [], $ip);

                return self::back(['email' => PanelText::get('logowanie.blokada')], $email);
            }

            return self::back(['email' => PanelText::get('logowanie.blad')], $email);
        }

        $throttle->succeeded($email, $ip);
        $request->session()->regenerate();
        $partner = $guard->user();
        if ($partner instanceof Partner) {
            $auditLog->record($partner, 'partner.logged_in', $partner, [], $ip);
        }

        return redirect()->intended('/panel');
    }

    /** @param array<string, string> $errors */
    private static function back(array $errors, string $email): RedirectResponse
    {
        return redirect('/panel')->withErrors($errors, 'logowanie')->withInput(['email' => $email]);
    }
}
