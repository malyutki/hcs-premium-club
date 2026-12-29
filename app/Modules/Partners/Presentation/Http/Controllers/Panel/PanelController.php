<?php

declare(strict_types=1);

namespace App\Modules\Partners\Presentation\Http\Controllers\Panel;

use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Partners\Application\CodeAvailability;
use App\Modules\Partners\Application\PartnerInvitation;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Presentation\Support\PanelText;
use App\Modules\Programme\Application\PartnerEarnings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

// GET /panel: bez sesji ekran logowania, po zalogowaniu ekran startowy (plik 02, rozdział 3 i 8).
final class PanelController
{
    public function __invoke(Request $request, CodeAvailability $availability, PartnerEarnings $earnings, \App\Modules\Programme\Application\ProgrammeRanking $ranking): View|RedirectResponse
    {
        $partner = $request->user('partner');
        if (! $partner instanceof Partner) {
            return view('partners::login');
        }

        if ($partner->isLockedOut()) {
            return view('partners::locked');
        }

        if ($partner->invitationPending()) {
            return redirect(PartnerInvitation::path($partner));
        }

        $lengths = $availability->lengths();
        $billing = $partner->billing;
        $pendingCode = $partner->pendingCode();

        return view('partners::dashboard', [
            'partner' => $partner,
            'activeCode' => $partner->activeCode(),
            'pendingCode' => $pendingCode,
            // Biuro zatwierdziło kod i zakłada go w sklepie: Partner widzi stan zamiast formularza poprawy.
            'pendingInSetup' => $pendingCode !== null && OfficeTask::setupInProgress($pendingCode),
            'billingMissing' => $billing === null || blank($billing->nip) || blank($billing->nazwa_firmy) || blank($billing->adres_faktury) || blank($billing->adres_wysylki),
            'codeRules' => PanelText::get('kod.zasady', $lengths),
            'codeMax' => $lengths['max'],
            'codeMessages' => self::codeMessages($lengths),
            'earnings' => $earnings->summary($partner, PartnerEarnings::currentMonth()),
            // Miejsce w rankingu i prognoza poziomu (plik 02, rozdział 8); null poza rankingiem.
            'standing' => $ranking->standing($partner, PartnerEarnings::currentMonth()),
            // Komplet gabinetowy (T17): zadanie Biura istnieje, a po odhaczeniu jest wysłany.
            'kit' => OfficeTask::query()->where('type', \App\Modules\Office\Domain\OfficeTaskType::KompletGabinetowy)
                ->where('subject_type', $partner->getMorphClass())->where('subject_id', $partner->getKey())->latest('id')->first(),
        ]);
    }

    /**
     * Komunikaty sprawdzania kodu dla panel.js.
     *
     * @param  array{min: int, max: int}  $lengths
     * @return array<string, string>
     */
    private static function codeMessages(array $lengths): array
    {
        $messages = ['wolny' => PanelText::get('kod.wolny'), 'sprawdzam' => PanelText::get('kod.sprawdzam')];
        foreach (array_keys((array) PanelText::all()['kod']['powody']) as $reason) {
            $messages[$reason] = PanelText::get('kod.powody.' . $reason, $lengths);
        }

        return $messages;
    }
}
