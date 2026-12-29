<?php

declare(strict_types=1);

namespace App\Modules\Partners\Presentation\Http\Controllers\Panel;

use App\Modules\Partners\Application\PartnerInvitation;
use App\Modules\Partners\Presentation\Http\PanelRules;
use App\Modules\Partners\Presentation\Support\PanelText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

// Zaproszenie od Biura: osoba ustawia hasło i sama zaznacza zgody z rejestracji (resources/content/zgody.php).
// Podpis sprawdzamy tutaj, a nie w middleware signed, żeby wygasły link pokazał ekran z wyjaśnieniem.
final class InvitationController
{
    private const array CONSENTS = ['zgoda_regulamin', 'oswiadczenie_apz', 'zgoda_dane'];

    public function show(Request $request, int $id, string $hash): Response
    {
        $partner = $request->hasValidSignature(false) ? PartnerInvitation::find($id, $hash) : null;
        if ($partner === null) {
            return self::invalid();
        }

        return response()->view('partners::zaproszenie', ['email' => $partner->email, 'action' => self::self($request), 'consents' => self::CONSENTS]);
    }

    public function store(Request $request, int $id, string $hash, PartnerInvitation $invitation): RedirectResponse|Response
    {
        if (! $request->hasValidSignature(false) || PartnerInvitation::find($id, $hash) === null) {
            return self::invalid();
        }

        $messages = PanelRules::messages();
        $messages['accepted'] = PanelText::get('zaproszenie.zgoda_wymagana');
        $validator = Validator::make($request->only('password', ...self::CONSENTS), [
            'password' => PanelRules::newPassword(),
        ] + array_fill_keys(self::CONSENTS, ['accepted']), $messages);
        if ($validator->fails()) {
            return redirect(self::self($request))->withErrors($validator, 'zaproszenie')->withInput($request->only('newsletter', ...self::CONSENTS));
        }

        $partner = $invitation->accept($id, $hash, (string) $validator->validated()['password'], $request->boolean('newsletter'), $request->ip());
        if ($partner === null) {
            return self::invalid();
        }

        // Świeża sesja, także gdy w tej przeglądarce był zalogowany ktoś inny.
        $request->session()->invalidate();
        Auth::guard('partner')->login($partner);
        $request->session()->regenerate();

        return redirect('/panel')->with('panel_status', PanelText::get('zaproszenie.gotowe'));
    }

    private static function invalid(): Response
    {
        return response()->view('partners::zaproszenie-niewazne', [], 403);
    }

    // Ten sam adres z podpisem: formularz wraca na niego po błędzie.
    private static function self(Request $request): string
    {
        return '/' . ltrim($request->path(), '/') . '?' . $request->getQueryString();
    }
}
