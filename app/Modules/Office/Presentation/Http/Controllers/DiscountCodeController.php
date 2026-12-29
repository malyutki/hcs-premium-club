<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Http\Controllers;

use App\Modules\Office\Application\DiscountCodeDecisions;
use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Office\Presentation\Support\OfficeRedirect;
use App\Modules\Office\Presentation\Support\OfficeText;
use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

// Kody do zatwierdzenia (plik 02, rozdział 4; plan etapu B, 5.4 i 5.5): zatwierdź (zadanie "załóż w sklepie") albo odeślij do poprawy.
final class DiscountCodeController
{
    private const int MAX_REASON = 2000;

    // GET /biuro/kody: propozycje (pierwszy kod i zmiany), najstarsze na górze.
    public function index(): View
    {
        $codes = DiscountCode::query()
            ->where('status', DiscountCodeStatus::Proponowany)
            ->whereNotNull('partner_id')
            ->with('partner.discountCodes')
            ->orderBy('updated_at')
            ->orderBy('id')
            ->get();

        return view('office::codes', [
            'codes' => $codes,
            // Kody założone w sklepie przed kontem HCDS (plan etapu C, sekcja 3): zamówienia już się synchronizują.
            'shopCodes' => DiscountCode::query()->where('status', DiscountCodeStatus::SklepBezKonta)->orderBy('code')->get(),
            'shopOrders' => \App\Modules\Programme\Domain\ShopOrder::query()->whereIn('discount_code_id', DiscountCode::query()->where('status', DiscountCodeStatus::SklepBezKonta)->select('id'))
                ->groupBy('discount_code_id')->selectRaw('discount_code_id, COUNT(*) AS liczba')->pluck('liczba', 'discount_code_id'),
        ]);
    }

    // POST /biuro/kody/sklep: kod założony w sklepie bez konta HCDS (jak polecenie hcds:kod-sklepu).
    public function registerShop(Request $request, \App\Modules\Programme\Application\ShopCodesWithoutAccount $codes): RedirectResponse
    {
        $validator = Validator::make($request->only('kod'), ['kod' => ['required', 'string', 'max:32']], ProfileController::messages());
        if ($validator->fails()) {
            return redirect('/biuro/kody#sklep')->withErrors($validator, 'sklep')->withInput();
        }
        try {
            $code = $codes->register((string) $validator->validated()['kod'], self::user($request), $request->ip());
        } catch (\InvalidArgumentException $exception) {
            return redirect('/biuro/kody#sklep')->withErrors(['kod' => $exception->getMessage()], 'sklep')->withInput();
        }

        return redirect('/biuro/kody#sklep')->with('biuro_status', OfficeText::get('kody.sklep_zapisany', ['kod' => $code->code]));
    }

    // POST /biuro/partnerzy/{partner}/kod-sklepu: kod sklepu bez konta staje się działającym kodem Partnera, a zamówienia
    // z tym kodem przechodzą na jego konto (zakładka "Kod ze sklepu" na karcie Partnera).
    public function linkShop(Request $request, \App\Modules\Programme\Application\ShopCodesWithoutAccount $codes, \App\Modules\Partners\Domain\Partner $partner): RedirectResponse
    {
        $back = '/biuro/partnerzy/' . $partner->getKey() . '#kod-sklepu';
        if ($request->input('potwierdzenie') !== '1') {
            return redirect($back)->withErrors(['potwierdzenie' => OfficeText::get('bledy.potwierdzenie')], 'kod_sklepu')->withInput();
        }
        try {
            $code = $codes->link((string) $request->input('kod', ''), $partner, self::user($request), $request->ip());
        } catch (\InvalidArgumentException $exception) {
            return redirect($back)->with('biuro_error', $exception->getMessage());
        }

        return redirect($back)->with('biuro_status', OfficeText::get('kody.sklep_powiazany', ['kod' => $code->code, 'partner' => (string) $partner->identifier]));
    }

    public function approve(Request $request, DiscountCode $code, DiscountCodeDecisions $decisions): RedirectResponse
    {
        $result = $decisions->approve($code, self::user($request), $request->ip());

        return $this->done($request, $code, $result, $result === DiscountCodeDecisions::APPROVED);
    }

    public function sendBack(Request $request, DiscountCode $code, DiscountCodeDecisions $decisions): RedirectResponse
    {
        $validator = Validator::make($request->only('powod'), ['powod' => ['required', 'string', 'max:' . self::MAX_REASON]], ProfileController::messages());
        if ($validator->fails()) {
            return OfficeRedirect::back($request, '/biuro/kody')->withErrors($validator, 'popraw_' . $code->getKey())->withInput();
        }

        $result = $decisions->sendBack($code, self::user($request), trim((string) $validator->validated()['powod']), $request->ip());

        return $this->done($request, $code, $result, $result === DiscountCodeDecisions::SENT_BACK);
    }

    private function done(Request $request, DiscountCode $code, string $result, bool $ok): RedirectResponse
    {
        // Dwa komunikaty mówią o odhaczaniu zadań, więc przy włączonym automacie sklepu mają swoją wersję.
        $automatic = match ($result) {
            DiscountCodeDecisions::APPROVED => OfficeTask::shopAutomationEnabled(),
            DiscountCodeDecisions::SETUP_STARTED => OfficeTask::setupIsAutomatic($code),
            default => false,
        };

        return OfficeRedirect::back($request, '/biuro/kody')
            ->with($ok ? 'biuro_status' : 'biuro_error', OfficeText::get('kody.wyniki.' . $result . ($automatic ? '_automat' : ''), ['kod' => $code->code]));
    }

    private static function user(Request $request): OfficeUser
    {
        $user = $request->user('office');
        assert($user instanceof OfficeUser);

        return $user;
    }
}
