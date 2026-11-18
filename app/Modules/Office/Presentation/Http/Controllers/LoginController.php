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

// Logowanie do Biura (plan etapu B, 5.6): POST /biuro/logowanie (hasło), POST /biuro/kod (kod z e-maila),
// POST /biuro/kod/wyslij (nowy kod), POST /biuro/wyloguj. Sesja regenerowana po haśle i po kodzie.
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
            $lockedNow = $login->registerFailure($known, 'haslo', $ip);

            return self::back(['email' => OfficeText::get($lockedNow ? 'logowanie.blokada' : 'logowanie.blad')], $email);
        }

        $request->session()->regenerate();
        OfficeSession::startPending($request, $user);

        return $this->sendCode($login, $user);
    }

    public function code(Request $request, OfficeLogin $login): RedirectResponse
    {
        $user = OfficeSession::pendingUser($request);
        if ($user === null) {
            return redirect('/biuro')->with('biuro_error', OfficeText::get('logowanie.kod_wygasl'));
        }
        if ($user->isLocked()) {
            OfficeSession::forgetPending($request);

            return redirect('/biuro')->withErrors(['email' => OfficeText::get('logowanie.blokada')], 'logowanie');
        }

        $input = is_string($request->input('kod')) ? $request->input('kod') : '';
        if (trim($input) === '') {
            return redirect('/biuro')->withErrors(['kod' => OfficeText::get('bledy.required')], 'kod');
        }

        if (! $login->verifyCode($user, $input)) {
            if ($login->registerFailure($user, 'kod', $request->ip())) {
                OfficeSession::forgetPending($request);

                return redirect('/biuro')->withErrors(['email' => OfficeText::get('logowanie.blokada')], 'logowanie');
            }

            return redirect('/biuro')->withErrors(['kod' => OfficeText::get('logowanie.kod_blad')], 'kod');
        }

        OfficeSession::forgetPending($request);
        Auth::guard('office')->login($user);
        $request->session()->regenerate();
        OfficeSession::touch($request);
        $login->succeeded($user, $request->ip());

        return redirect('/biuro');
    }

    public function resend(Request $request, OfficeLogin $login): RedirectResponse
    {
        $user = OfficeSession::pendingUser($request);
        if ($user === null) {
            return redirect('/biuro')->with('biuro_error', OfficeText::get('logowanie.kod_wygasl'));
        }
        if ($user->isLocked()) {
            OfficeSession::forgetPending($request);

            return redirect('/biuro')->withErrors(['email' => OfficeText::get('logowanie.blokada')], 'logowanie');
        }

        return $this->sendCode($login, $user);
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

    private function sendCode(OfficeLogin $login, OfficeUser $user): RedirectResponse
    {
        $code = $login->issueCode($user);
        if ($code === null) {
            return redirect('/biuro')->with('biuro_error', OfficeText::get('logowanie.kod_limit'));
        }
        if (! $login->sendCode($user, $code)) {
            return redirect('/biuro')->with('biuro_error', OfficeText::get('logowanie.kod_poczta'));
        }

        return redirect('/biuro')->with('biuro_status', OfficeText::get('logowanie.kod_wyslany'));
    }

    /** @param array<string, string> $errors */
    private static function back(array $errors, string $email): RedirectResponse
    {
        return redirect('/biuro')->withErrors($errors, 'logowanie')->withInput(['email' => $email]);
    }
}
