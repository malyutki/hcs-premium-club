<?php

declare(strict_types=1);

namespace App\Modules\Partners\Presentation\Http\Controllers\Panel;

use App\Modules\Partners\Domain\Nip;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Domain\PartnerBilling;
use App\Modules\Partners\Presentation\Http\PanelRules;
use App\Modules\Partners\Presentation\Support\PanelText;
use App\Modules\SharedKernel\Application\AuditLog;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

// Dane do rozliczeń po uruchomieniu kodu (plik 02, rozdział 4 pkt 4): NIP, nazwa firmy, adres do faktury, adres do wysyłki.
final class BillingController
{
    private const array FIELDS = ['nip', 'nazwa_firmy', 'adres_faktury', 'adres_wysylki'];

    public function edit(Request $request): View|RedirectResponse
    {
        $partner = self::partner($request);
        if ($partner->activeCode() === null) {
            return redirect('/panel')->with('panel_error', PanelText::get('rozliczenia.niedostepne'));
        }

        return view('partners::billing', ['billing' => $partner->billing ?? new PartnerBilling()]);
    }

    public function update(Request $request, AuditLog $auditLog): RedirectResponse
    {
        $partner = self::partner($request);
        if ($partner->activeCode() === null) {
            return redirect('/panel')->with('panel_error', PanelText::get('rozliczenia.niedostepne'));
        }

        $validator = Validator::make($request->only(self::FIELDS), [
            'nip' => ['required', 'string', 'max:32', self::nip()],
            'nazwa_firmy' => ['required', 'string', 'max:255'],
            'adres_faktury' => ['required', 'string', 'max:1000'],
            'adres_wysylki' => ['required', 'string', 'max:1000'],
        ], PanelRules::messages());
        if ($validator->fails()) {
            return redirect('/panel/rozliczenia')->withErrors($validator, 'rozliczenia')->withInput($request->only(self::FIELDS));
        }

        $data = $validator->validated();
        $data['nip'] = Nip::normalize((string) $data['nip']);

        $billing = $partner->billing ?? new PartnerBilling();
        $billing->fill($data);
        $changed = array_keys($billing->getDirty());
        $partner->billing()->save($billing);

        if ($changed !== []) {
            // W dzienniku tylko nazwy pól: dane do faktury to dane osobowe.
            $auditLog->record($partner, 'partner.billing_updated', $partner, ['fields' => $changed], $request->ip());
        }

        return redirect('/panel/rozliczenia')->with('panel_status', PanelText::get('rozliczenia.zapisano'));
    }

    private static function partner(Request $request): Partner
    {
        $partner = $request->user('partner');
        assert($partner instanceof Partner);

        return $partner;
    }

    private static function nip(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || Nip::normalize($value) === null) {
                $fail(PanelText::get('bledy.nip'));
            }
        };
    }
}
