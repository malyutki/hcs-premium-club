<?php

declare(strict_types=1);

namespace App\Modules\Partners\Presentation\Http\Controllers\Panel;

use App\Modules\Partners\Domain\Partner;
use App\Modules\Programme\Application\PartnerEarnings;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

// "Zamówienia i prowizja" w Panelu (plik 02, rozdział 7): zamówienia z kodem Partnera w wybranym miesiącu, punkty,
// netto i prowizja wstępna. Tylko własne wpisy księgi zalogowanego Partnera; bez danych klientów (HCDS ich nie ma).
final class EarningsController
{
    public function __invoke(Request $request, PartnerEarnings $earnings): View
    {
        $partner = $request->user('partner');
        assert($partner instanceof Partner);
        $months = self::months();
        $query = $request->query('miesiac');
        $month = is_string($query) ? $query : '';
        if (! in_array($month, $months, true)) {
            $month = $months[0];
        }

        return view('partners::zamowienia', [
            'partner' => $partner,
            'month' => $month,
            'isCurrent' => $month === PartnerEarnings::currentMonth(),
            'months' => $months,
            'summary' => $earnings->summary($partner, $month),
            'orders' => $earnings->orders($partner, $month),
        ]);
    }

    /** @return list<string> miesiące od startu programu do bieżącego, najnowszy pierwszy */
    private static function months(): array
    {
        $start = CarbonImmutable::parse((string) config('hcds.program_start'))->setTimezone(PartnerEarnings::TIMEZONE)->startOfMonth();
        $current = CarbonImmutable::parse(PartnerEarnings::currentMonth() . '-01', PartnerEarnings::TIMEZONE);
        $months = [];
        for ($month = $current; $month->greaterThanOrEqualTo($start); $month = $month->subMonth()) {
            $months[] = $month->format('Y-m');
        }

        return $months === [] ? [PartnerEarnings::currentMonth()] : $months;
    }
}
