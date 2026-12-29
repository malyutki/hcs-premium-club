<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Http\Controllers;

use App\Modules\Office\Application\AssignPartnerCode;
use App\Modules\Office\Application\DiscountCodeDecisions;
use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Office\Presentation\Support\OfficeRedirect;
use App\Modules\Office\Presentation\Support\OfficeText;
use App\Modules\Partners\Application\CodeAvailability;
use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Partners\Domain\Partner;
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

    // POST /biuro/partnerzy/{partner}/kod: kod ze sklepu bez konta albo nowy kod (karta Partnera, "Przypisz kod").
    public function assign(Request $request, AssignPartnerCode $codes, Partner $partner): RedirectResponse
    {
        $back = '/biuro/partnerzy/' . $partner->getKey() . '#przypisz';
        $input = is_string($request->input('kod')) ? trim($request->input('kod')) : '';
        $errors = array_filter([
            'kod' => $input === '' ? OfficeText::get('bledy.required') : (mb_strlen($input) > 32 ? OfficeText::get('bledy.za_dlugie') : null),
            'potwierdzenie' => $request->input('potwierdzenie') !== '1' ? OfficeText::get('bledy.potwierdzenie') : null,
        ]);
        if ($errors === []) {
            $result = $codes->handle($partner, $input, self::user($request), $request->ip());
            if (self::assigned($result)) {
                return redirect($back)->with('biuro_status', self::assignText($result, $input));
            }
            // Przy takim stanie konta karta nie pokazuje już formularza, więc komunikat idzie nad kartę.
            if (AssignPartnerCode::partnerProblem($partner->refresh()) !== null) {
                return redirect($back)->with('biuro_error', self::assignText($result, $input));
            }
            $errors = ['kod' => self::assignText($result, $input)];
        }

        return redirect($back)->withErrors($errors, 'przypisz')->withInput($request->only('kod', 'potwierdzenie'));
    }

    public static function assigned(string $result): bool
    {
        return in_array($result, [AssignPartnerCode::LINKED, AssignPartnerCode::ASSIGNED], true);
    }

    // Komunikat wyniku AssignPartnerCode; przy włączonym automacie nowy kod nie wymaga odhaczania zadań.
    public static function assignText(string $result, string $code): string
    {
        $automatic = $result === AssignPartnerCode::ASSIGNED && OfficeTask::shopAutomationEnabled();
        ['min' => $min, 'max' => $max] = app(CodeAvailability::class)->lengths();

        return OfficeText::get('kody.przypisanie.' . $result . ($automatic ? '_automat' : ''), ['kod' => CodeAvailability::normalize($code), 'min' => $min, 'max' => $max]);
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
