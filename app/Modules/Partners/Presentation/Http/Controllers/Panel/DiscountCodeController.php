<?php

declare(strict_types=1);

namespace App\Modules\Partners\Presentation\Http\Controllers\Panel;

use App\Modules\Partners\Application\CodeAvailability;
use App\Modules\Partners\Application\ProposeDiscountCode;
use App\Modules\Partners\Domain\CodeVerdict;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Presentation\Support\PanelText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

// Kod dla pacjentów (plik 02, rozdział 4; plan etapu B, 5.4): sprawdzanie na żywo i zapis propozycji.
final class DiscountCodeController
{
    // Dłuższego wpisu nie sprawdzamy: i tak przekracza każdą sensowną długość kodu.
    private const int MAX_INPUT = 64;

    // GET /panel/kod/sprawdz?kod=: {"wolny": bool, "powod": kod komunikatu albo null}.
    public function check(Request $request, CodeAvailability $availability): JsonResponse
    {
        $verdict = $this->verdict($request, $availability);

        return new JsonResponse(['wolny' => $verdict->isFree(), 'powod' => $verdict->reason]);
    }

    // POST /panel/kod: pierwszy kod, poprawka propozycji albo prośba o zmianę działającego kodu.
    public function store(Request $request, ProposeDiscountCode $propose, CodeAvailability $availability): RedirectResponse
    {
        $partner = $request->user('partner');
        assert($partner instanceof Partner);

        $input = is_string($request->input('kod')) ? $request->input('kod') : '';
        if (mb_strlen($input) > self::MAX_INPUT) {
            return self::rejected(CodeVerdict::rejected(CodeAvailability::normalize(mb_substr($input, 0, self::MAX_INPUT)), CodeVerdict::LENGTH), $availability);
        }

        ['verdict' => $verdict, 'result' => $result] = $propose->handle($partner, $input, $request->ip());
        if ($result === null) {
            return self::rejected($verdict, $availability);
        }

        return redirect('/panel')->with('panel_status', PanelText::get('kod.' . $result));
    }

    private function verdict(Request $request, CodeAvailability $availability): CodeVerdict
    {
        $partner = $request->user('partner');
        assert($partner instanceof Partner);
        $input = is_string($request->query('kod')) ? $request->query('kod') : '';

        return mb_strlen($input) > self::MAX_INPUT
            ? CodeVerdict::rejected('', CodeVerdict::LENGTH)
            : $availability->checkWithShop($input, $partner);
    }

    private static function rejected(CodeVerdict $verdict, CodeAvailability $availability): RedirectResponse
    {
        return redirect('/panel')
            ->withErrors(['kod' => PanelText::get('kod.powody.' . $verdict->reason, $availability->lengths())], 'kod')
            ->withInput(['kod' => $verdict->code]);
    }
}
