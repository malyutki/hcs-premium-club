<?php

declare(strict_types=1);

namespace App\Modules\Partners\Presentation\Http\Controllers\Panel;

use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Presentation\Http\PanelRules;
use App\Modules\Partners\Presentation\Support\PanelText;
use App\Modules\SharedKernel\Application\AuditLog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

// Ustawienia konta (plik 02, rozdział 17; plan etapu B, 5.8): dane, hasło, newsletter, prośba o usunięcie konta.
// Adres e-mail zmienia Biuro HCDS (poza etapem B).
final class SettingsController
{
    private const array PROFILE_FIELDS = ['imie_nazwisko', 'telefon', 'profil_url'];

    public function show(Request $request): View
    {
        return view('partners::settings', ['partner' => self::partner($request)]);
    }

    public function updateProfile(Request $request, AuditLog $auditLog): RedirectResponse
    {
        $partner = self::partner($request);
        $validator = Validator::make($request->only(self::PROFILE_FIELDS), [
            'imie_nazwisko' => ['required', 'string', 'max:255'],
            'telefon' => ['nullable', 'string', 'max:32'],
            // Osoba dodana przez Biuro mogła nie mieć linku; podanego linku nie da się usunąć.
            'profil_url' => [$partner->profil_url === null ? 'nullable' : 'required', 'string', 'max:2048', PanelRules::httpUrl()],
        ], PanelRules::messages());
        if ($validator->fails()) {
            return redirect('/panel/ustawienia')->withErrors($validator, 'dane')->withInput($request->only(self::PROFILE_FIELDS));
        }

        $data = $validator->validated();
        $partner->fill([
            'imie_nazwisko' => $data['imie_nazwisko'],
            'telefon' => $data['telefon'] ?? null,
            'profil_url' => isset($data['profil_url']) ? trim((string) $data['profil_url']) : null,
        ]);
        $changed = array_keys($partner->getDirty());
        $partner->save();
        if ($changed !== []) {
            // W dzienniku tylko nazwy pól, bez wartości.
            $auditLog->record($partner, 'partner.profile_updated', $partner, ['fields' => $changed], $request->ip());
        }

        return redirect('/panel/ustawienia')->with('panel_status', PanelText::get('ustawienia.dane_zapisano'));
    }

    public function updatePassword(Request $request, AuditLog $auditLog): RedirectResponse
    {
        $partner = self::partner($request);
        $validator = Validator::make($request->only('current_password', 'password'), [
            'current_password' => ['required', 'string'],
            'password' => PanelRules::newPassword(),
        ], PanelRules::messages());
        $validator->after(static function ($validator) use ($partner, $request): void {
            $current = $request->input('current_password');
            if (is_string($current) && $current !== '' && ! Hash::check($current, (string) $partner->password)) {
                $validator->errors()->add('current_password', PanelText::get('bledy.obecne_haslo'));
            }
        });
        if ($validator->fails()) {
            return redirect('/panel/ustawienia')->withErrors($validator, 'haslo');
        }

        // Ten sam obiekt co w strażniku: AuthenticateSession zapisze w tej sesji skrót nowego hasła,
        // a pozostałe sesje Partnera wygasną przy następnym zapytaniu.
        $partner->forceFill(['password' => (string) $validator->validated()['password']])->save();
        $auditLog->record($partner, 'partner.password_changed', $partner, [], $request->ip());

        return redirect('/panel/ustawienia')->with('panel_status', PanelText::get('ustawienia.haslo_zapisano'));
    }

    public function updateNewsletter(Request $request, AuditLog $auditLog): RedirectResponse
    {
        $partner = self::partner($request);
        $wants = $request->boolean('newsletter');

        if ($wants !== ($partner->newsletter_consent_at !== null)) {
            $partner->forceFill(['newsletter_consent_at' => $wants ? now() : null])->save();
            $auditLog->record($partner, $wants ? 'partner.newsletter_on' : 'partner.newsletter_off', $partner, [], $request->ip());
        }

        return redirect('/panel/ustawienia')->with('panel_status', PanelText::get($wants ? 'ustawienia.newsletter_wlaczony' : 'ustawienia.newsletter_wylaczony'));
    }

    public function requestDeletion(Request $request, AuditLog $auditLog): RedirectResponse
    {
        $partner = self::partner($request);
        $validator = Validator::make($request->only('potwierdzenie'), ['potwierdzenie' => ['accepted']], PanelRules::messages());
        if ($validator->fails()) {
            return redirect('/panel/ustawienia')->withErrors($validator, 'usuniecie');
        }

        if ($partner->deletion_requested_at === null) {
            DB::transaction(function () use ($partner, $request, $auditLog): void {
                $task = new OfficeTask(['type' => OfficeTaskType::ProsbaOUsuniecie]);
                $task->subject()->associate($partner);
                $task->save();
                $partner->forceFill(['deletion_requested_at' => now()])->save();
                $auditLog->record($partner, 'partner.deletion_requested', $partner, [], $request->ip());
            });
        }

        return redirect('/panel/ustawienia')->with('panel_status', PanelText::get('ustawienia.usuniecie_wyslano'));
    }

    private static function partner(Request $request): Partner
    {
        $partner = $request->user('partner');
        assert($partner instanceof Partner);

        return $partner;
    }
}
