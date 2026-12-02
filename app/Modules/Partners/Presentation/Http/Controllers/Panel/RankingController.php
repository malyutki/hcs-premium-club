<?php

declare(strict_types=1);

namespace App\Modules\Partners\Presentation\Http\Controllers\Panel;

use App\Modules\Partners\Domain\Partner;
use App\Modules\Programme\Application\PartnerEarnings;
use App\Modules\Programme\Application\ProgrammeRanking;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

// Ranking w Panelu (plik 02, rozdział 8; T21): do widoku trafiają tylko miejsce, identyfikator, punkty, poziom
// i znacznik "to Ty". Bez imion, e-maili, kodów zniżkowych i id Partnerów.
final class RankingController
{
    public function __invoke(Request $request, ProgrammeRanking $ranking): View
    {
        $partner = $request->user('partner');
        assert($partner instanceof Partner);
        $view = $request->query('widok') === ProgrammeRanking::VIEW_YEAR ? ProgrammeRanking::VIEW_YEAR : ProgrammeRanking::VIEW_MONTH;
        $month = PartnerEarnings::currentMonth();
        $rows = array_map(static fn (array $row): array => [
            'place' => $row['place'],
            'identifier' => $row['identifier'],
            'points_tenths' => $row['points_tenths'],
            'year_points_tenths' => $row['year_points_tenths'],
            'level' => $row['level'],
            'me' => $row['partner_id'] === (int) $partner->getKey(),
        ], $ranking->table($month, $view));

        return view('partners::ranking', [
            'rows' => $rows,
            'view' => $view,
            'month' => $month,
            'inRanking' => in_array(true, array_column($rows, 'me'), true),
        ]);
    }
}
