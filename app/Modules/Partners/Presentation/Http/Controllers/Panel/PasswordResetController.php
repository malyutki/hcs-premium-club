<?php

declare(strict_types=1);

namespace App\Modules\Partners\Presentation\Http\Controllers\Panel;

use App\Modules\Partners\Application\SendPasswordResetLink;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Presentation\Http\PanelRules;
use App\Modules\Partners\Presentation\Support\PanelText;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Domain\EmailAddress;
use App\Modules\SharedKernel\Infrastructure\Http\PublicFormLimits;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;

// Odzyskiwanie hasła (plik 02, rozdział 3; plan etapu B, 5.3). Po zmianie hasła pozostałe sesje Partnera wygasają,
// bo AuthenticateSession porównuje skrót hasła zapisany w sesji z obecnym.
final class PasswordResetController
{
    private const int REQUESTS_PER_IP = 10;

    private const int REQUEST_WINDOW_SECONDS = 15 * 60;

    public function requestForm(): View
    {
        return view('partners::password-request');
    }

    public function sendLink(Request $request, SendPasswordResetLink $sendLink): RedirectResponse
    {
        $validator = Validator::make($request->only('email'), [
            'email' => ['required', 'string', 'max:255', 'regex:' . EmailAddress::FORM_PATTERN],
        ], PanelRules::messages());
        if ($validator->fails()) {
            return redirect('/panel/haslo')->withErrors($validator, 'haslo')->withInput($request->only('email'));
        }

        $key = 'panel-haslo:' . PublicFormLimits::ipKey($request->ip());
        if (RateLimiter::tooManyAttempts($key, self::REQUESTS_PER_IP)) {
            return redirect('/panel/haslo')->withErrors(['email' => PanelText::get('bledy.limit')], 'haslo')->withInput($request->only('email'));
        }
        RateLimiter::hit($key, self::REQUEST_WINDOW_SECONDS);

        $sendLink->handle((string) $validator->validated()['email'], $request->ip());

        return redirect('/panel/haslo')->with('panel_status', PanelText::get('haslo.wyslano'));
    }

    public function resetForm(Request $request, string $token): View
    {
        $email = is_string($request->query('email')) ? (string) EmailAddress::normalize($request->query('email')) : '';
        $partner = $email === '' ? null : Partner::query()->where('email', $email)->first();
        $valid = $partner !== null && self::broker()->tokenExists($partner, $token);

        return view('partners::password-reset', ['token' => $token, 'email' => $email, 'valid' => $valid]);
    }

    public function reset(Request $request, AuditLog $auditLog): RedirectResponse
    {
        $input = $request->only('token', 'email', 'password');
        $validator = Validator::make($input, [
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'max:255'],
            'password' => PanelRules::newPassword(),
        ], PanelRules::messages());

        if ($validator->errors()->hasAny(['token', 'email'])) {
            return redirect('/panel/haslo')->with('panel_error', PanelText::get('haslo.link_niewazny'));
        }
        if ($validator->fails()) {
            return redirect('/panel/haslo/' . rawurlencode((string) $input['token']) . '?email=' . rawurlencode((string) $input['email']))
                ->withErrors($validator, 'nowe_haslo');
        }

        $updated = null;
        $status = self::broker()->reset([
            'email' => (string) EmailAddress::normalize((string) $input['email']),
            'token' => (string) $input['token'],
            'password' => (string) $input['password'],
        ], static function (Partner $partner, string $password) use (&$updated): void {
            $partner->forceFill(['password' => $password])->save();
            $updated = $partner;
        });

        if ($status !== PasswordBroker::PASSWORD_RESET || ! $updated instanceof Partner) {
            return redirect('/panel/haslo')->with('panel_error', PanelText::get('haslo.link_niewazny'));
        }

        // Świeża sesja tylko dla tej przeglądarki; inne sesje odrzuci AuthenticateSession (inny skrót hasła).
        $request->session()->invalidate();
        Auth::guard('partner')->login($updated);
        $request->session()->regenerate();
        $auditLog->record($updated, 'partner.password_reset', $updated, [], $request->ip());

        return redirect('/panel')->with('panel_status', PanelText::get('haslo.zmienione'));
    }

    private static function broker(): PasswordBroker
    {
        $broker = Password::broker('partners');
        assert($broker instanceof PasswordBroker);

        return $broker;
    }
}
