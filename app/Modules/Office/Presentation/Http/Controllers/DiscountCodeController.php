<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Http\Controllers;

use App\Modules\Office\Application\DiscountCodeDecisions;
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

        return view('office::codes', ['codes' => $codes]);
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
        return OfficeRedirect::back($request, '/biuro/kody')
            ->with($ok ? 'biuro_status' : 'biuro_error', OfficeText::get('kody.wyniki.' . $result, ['kod' => $code->code]));
    }

    private static function user(Request $request): OfficeUser
    {
        $user = $request->user('office');
        assert($user instanceof OfficeUser);

        return $user;
    }
}
