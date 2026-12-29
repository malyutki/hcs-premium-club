<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Http\Controllers;

use App\Modules\Office\Application\OfficeLogin;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Office\Presentation\Support\OfficeSession;
use App\Modules\Office\Presentation\Support\OfficeText;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Domain\EmailAddress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

// Logowanie do Biura (plan etapu B, 5.6): POST /biuro/logowanie (e-mail i hasło), POST /biuro/wyloguj.
// Sesja regenerowana po zalogowaniu.
final class LoginController
{
    public function password(Request $request, OfficeLogin $login): RedirectResponse
    {
        $email = is_string($request->input('email')) ? (string) EmailAddress::normalize($request->input('email')) : '';
        $password = is_string($request->input('password')) ? $request->input('password') : '';

        $missing = array_filter(['email' => $email === '', 'password' => $password === '']);
        if ($missing !== []) {
            return self::back(array_map(static fn (): string => OfficeText::get('bledy.required'), $missing), $email);
        }

        $ip = $request->ip();
        $known = OfficeUser::query()->where('email', $email)->first();
        if ($known?->isLocked() === true) {
            return self::back(['email' => OfficeText::get('logowanie.blokada')], $email);
        }

        $user = $login->checkPassword($email, $password);
        if ($user === null) {
            $lockedNow = $login->registerFailure($known, $ip);

            return self::back(['email' => OfficeText::get($lockedNow ? 'logowanie.blokada' : 'logowanie.blad')], $email);
        }

        Auth::guard('office')->login($user);
        $request->session()->regenerate();
        OfficeSession::touch($request);
        $login->succeeded($user, $ip);

        return redirect('/biuro');
    }

    public function logout(Request $request, AuditLog $auditLog): RedirectResponse
    {
        $user = $request->user('office');
        if ($user instanceof OfficeUser) {
            $auditLog->record($user, 'office.logged_out', $user, [], $request->ip());
        }

        Auth::guard('office')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/biuro')->with('biuro_status', OfficeText::get('logowanie.wylogowano'));
    }

    /** @param array<string, string> $errors */
    private static function back(array $errors, string $email): RedirectResponse
    {
        return redirect('/biuro')->withErrors($errors, 'logowanie')->withInput(['email' => $email]);
    }
}
