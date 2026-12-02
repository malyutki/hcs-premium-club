<?php

declare(strict_types=1);

namespace App\Modules\Programme\Application;

use App\Modules\Partners\Domain\Partner;
use App\Modules\Programme\Domain\ClosingParticipant;
use App\Modules\Programme\Domain\LedgerEntry;
use App\Modules\Programme\Domain\Level;
use App\Modules\Programme\Domain\MonthClosingCalculator;
use App\Modules\Programme\Domain\PartnerMonth;

/**
 * Ranking programu (plik 02, rozdział 8): wszyscy Partnerzy z identyfikatorem, także z zerem punktów, bez zamkniętych
 * i wykluczonych kont. "Miesiąc" układa według wyniku miesiąca (punkty, netto, D3+K2, jak przy zamknięciu),
 * "rok" według punktów od 1 stycznia. Prognoza: wynik zamknięcia, gdyby miesiąc skończył się teraz.
 */
final class ProgrammeRanking
{
    public const string VIEW_MONTH = 'miesiac';
    public const string VIEW_YEAR = 'rok';

    /** @var array<string, array{participants: list<ClosingParticipant>, year: array<int, int>}> */
    private array $cache = [];

    public function __construct(private readonly MonthClosings $closings)
    {
    }

    /**
     * Wiersze rankingu. partner_id służy tylko do oznaczenia "to Ty" i nie trafia do widoku Partnera.
     *
     * @return list<array{partner_id: int, identifier: string, place: int, points_tenths: int, year_points_tenths: int, level: string}>
     */
    public function table(string $month, string $view = self::VIEW_MONTH): array
    {
        ['participants' => $participants, 'year' => $year] = $this->data($month);
        if ($view === self::VIEW_YEAR) {
            usort($participants, static fn (ClosingParticipant $a, ClosingParticipant $b): int => ($year[$b->partnerId] ?? 0) <=> ($year[$a->partnerId] ?? 0) ?: $a->partnerId <=> $b->partnerId);
            // Miejsca tylko wśród uczestników rankingu (bez wykluczonych i zamkniętych kont, które też mają wpisy w księdze).
            $points = array_map(static fn (ClosingParticipant $p): int => $year[$p->partnerId] ?? 0, $participants);
            $places = [];
            foreach ($participants as $p) {
                $mine = $year[$p->partnerId] ?? 0;
                $places[$p->partnerId] = 1 + count(array_filter($points, static fn (int $other): bool => $other > $mine));
            }
        } else {
            $places = MonthClosingCalculator::places($participants);
            usort($participants, MonthClosingCalculator::compare(...));
        }

        return array_map(static fn (ClosingParticipant $p): array => [
            'partner_id' => $p->partnerId,
            'identifier' => $p->identifier,
            'place' => $places[$p->partnerId],
            'points_tenths' => $p->pointsTenths,
            'year_points_tenths' => $year[$p->partnerId] ?? 0,
            'level' => $p->level,
        ], $participants);
    }

    /**
     * Miejsce Partnera w rankingu miesiąca, liczba uczestników i prognoza poziomu na kolejny miesiąc;
     * null, gdy Partner nie jest w rankingu (bez identyfikatora, konto zamknięte albo wykluczone).
     *
     * @return array{place: int, count: int, forecast_level: string, forecast_protected: bool}|null
     */
    public function standing(Partner $partner, string $month): ?array
    {
        $participants = $this->data($month)['participants'];
        $id = (int) $partner->getKey();
        if (! in_array($id, array_map(static fn (ClosingParticipant $p): int => $p->partnerId, $participants), true)) {
            return null;
        }
        $decision = MonthClosingCalculator::compute($participants)['decisions'][$id];
        // Poziom na kolejny miesiąc ustawiony już przez Biuro wygrywa z wynikiem zamknięcia.
        $office = PartnerMonth::query()->where('partner_id', $id)->where('month', PartnerMonth::next($month))
            ->where('level_source', PartnerMonth::SOURCE_OFFICE)->first();

        return [
            'place' => MonthClosingCalculator::places($participants)[$id],
            'count' => count($participants),
            'forecast_level' => $office !== null ? Level::normalize($office->level) : $decision->level,
            'forecast_protected' => $office !== null ? (bool) $office->protected : $decision->protected,
        ];
    }

    /** @return array{participants: list<ClosingParticipant>, year: array<int, int>} */
    private function data(string $month): array
    {
        if (isset($this->cache[$month])) {
            return $this->cache[$month];
        }
        $year = LedgerEntry::query()->whereNotNull('partner_id')
            ->where('month', '>=', substr($month, 0, 4) . '-01')->where('month', '<=', $month)
            ->groupBy('partner_id')->selectRaw('partner_id, SUM(points_tenths) AS points')
            ->pluck('points', 'partner_id')->map(static fn ($points): int => (int) $points)->all();

        return $this->cache[$month] = ['participants' => $this->closings->participants($month), 'year' => $year];
    }
}
