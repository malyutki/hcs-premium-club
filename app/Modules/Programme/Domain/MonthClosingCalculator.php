<?php

declare(strict_types=1);

namespace App\Modules\Programme\Domain;

/**
 * Zamknięcie miesiąca (plik 02, rozdział 6; plan etapu C, sekcja 5a): z wyników zamykanego miesiąca wylicza poziomy
 * na miesiąc kolejny. Czysta logika, bez bazy.
 *
 * 1. Miesiąc Ochronny: Clinical Expert albo Elite Authority bez progu swojego poziomu, który nie był w Miesiącu
 *    Ochronnym w zamykanym miesiącu, zachowuje poziom i nie zajmuje miejsca w limitach 5 i 25.
 * 2. Ranking: punkty, potem netto, potem opakowania D3+K2 (malejąco). Pełny remis na granicy limitu wymaga decyzji Biura.
 * 3. Elite Authority: najwyżej 5 osób z progiem; nadmiar z progiem Elite przechodzi do puli Clinical Expert.
 * 4. Clinical Expert: najwyżej 25 osób (nadmiar Elite i osoby z progiem Clinical); nadmiar dostaje Active Specialist.
 * 5. Active Specialist: co najmniej 100 punktów. Pozostali: Registered Partner.
 */
final class MonthClosingCalculator
{
    /**
     * @param list<ClosingParticipant> $participants
     * @param array<string, list<int>> $resolutions klucz remisu => identyfikatory Partnerów w kolejności wybranej przez Biuro
     * @return array{decisions: array<int, ClosingDecision>, ties: list<array{tie: ClosingTie, resolved: bool}>}
     */
    public static function compute(array $participants, array $resolutions = []): array
    {
        $decisions = [];
        $ties = [];
        $places = self::places($participants);
        $normal = [];
        foreach ($participants as $p) {
            $level = Level::normalize($p->level);
            if (in_array($level, Level::PROTECTABLE, true) && ! Level::meets($level, $p->pointsTenths, $p->netMinor) && ! $p->protected) {
                $decisions[$p->partnerId] = new ClosingDecision($p->partnerId, $level, true, $places[$p->partnerId], 'miesiac_ochronny');

                continue;
            }
            $normal[] = $p;
        }
        usort($normal, self::compare(...));

        $eliteCandidates = array_values(array_filter($normal, static fn (ClosingParticipant $p): bool => Level::meets(Level::ELITE, $p->pointsTenths, $p->netMinor)));
        [$elite, $eliteOverflow] = self::select($eliteCandidates, Level::LIMITS[Level::ELITE], Level::ELITE, $resolutions, $ties);
        foreach ($elite as $p) {
            $decisions[$p->partnerId] = new ClosingDecision($p->partnerId, Level::ELITE, false, $places[$p->partnerId], 'prog');
        }

        $eliteIds = array_map(static fn (ClosingParticipant $p): int => $p->partnerId, $elite);
        $clinicalCandidates = array_values(array_filter($normal, static fn (ClosingParticipant $p): bool => ! in_array($p->partnerId, $eliteIds, true)
            && Level::meets(Level::CLINICAL, $p->pointsTenths, $p->netMinor)));
        [$clinical] = self::select($clinicalCandidates, Level::LIMITS[Level::CLINICAL], Level::CLINICAL, $resolutions, $ties);
        $overflowIds = array_map(static fn (ClosingParticipant $p): int => $p->partnerId, $eliteOverflow);
        foreach ($clinical as $p) {
            $reason = in_array($p->partnerId, $overflowIds, true) ? 'limit_elite' : 'prog';
            $decisions[$p->partnerId] = new ClosingDecision($p->partnerId, Level::CLINICAL, false, $places[$p->partnerId], $reason);
        }

        foreach ($normal as $p) {
            if (isset($decisions[$p->partnerId])) {
                continue;
            }
            $active = Level::meets(Level::ACTIVE, $p->pointsTenths, $p->netMinor);
            $reason = Level::meets(Level::CLINICAL, $p->pointsTenths, $p->netMinor) ? 'limit_clinical' : ($active ? 'prog' : 'brak_progu');
            $decisions[$p->partnerId] = new ClosingDecision($p->partnerId, $active ? Level::ACTIVE : Level::REGISTERED, false, $places[$p->partnerId], $reason);
        }

        return ['decisions' => $decisions, 'ties' => $ties];
    }

    public static function compare(ClosingParticipant $a, ClosingParticipant $b): int
    {
        return $b->rankingKey() <=> $a->rankingKey() ?: $a->partnerId <=> $b->partnerId;
    }

    /**
     * Miejsca w rankingu zamykanego miesiąca: równy wynik to to samo miejsce (1 + liczba osób z lepszym wynikiem).
     *
     * @param list<ClosingParticipant> $participants
     * @return array<int, int>
     */
    public static function places(array $participants): array
    {
        $places = [];
        foreach ($participants as $p) {
            $better = count(array_filter($participants, static fn (ClosingParticipant $o): bool => $o->rankingKey() > $p->rankingKey()));
            $places[$p->partnerId] = $better + 1;
        }

        return $places;
    }

    /**
     * Wybiera najwyżej $seats osób w kolejności rankingu. Pełny remis na granicy: kolejność z decyzji Biura, a bez niej
     * remis trafia na listę do decyzji (do tego czasu kolejność według identyfikatora, tylko jako podgląd).
     *
     * @param list<ClosingParticipant> $candidates posortowane
     * @param array<string, list<int>> $resolutions
     * @param list<array{tie: ClosingTie, resolved: bool}> $ties
     * @return array{0: list<ClosingParticipant>, 1: list<ClosingParticipant>}
     */
    private static function select(array $candidates, int $seats, string $level, array $resolutions, array &$ties): array
    {
        if (count($candidates) <= $seats) {
            return [$candidates, []];
        }
        $boundary = $candidates[$seats - 1]->rankingKey();
        if ($candidates[$seats]->rankingKey() !== $boundary) {
            return [array_slice($candidates, 0, $seats), array_slice($candidates, $seats)];
        }
        $better = array_values(array_filter($candidates, static fn (ClosingParticipant $p): bool => $p->rankingKey() > $boundary));
        $group = array_values(array_filter($candidates, static fn (ClosingParticipant $p): bool => $p->rankingKey() === $boundary));
        $worse = array_values(array_filter($candidates, static fn (ClosingParticipant $p): bool => $p->rankingKey() < $boundary));
        $tie = new ClosingTie($level, array_map(static fn (ClosingParticipant $p): int => $p->partnerId, $group), $seats - count($better));
        $order = $resolutions[$tie->key()] ?? null;
        $resolved = is_array($order) && self::sameIds($order, $tie->partnerIds);
        if ($resolved) {
            $position = array_flip($order);
            usort($group, static fn (ClosingParticipant $a, ClosingParticipant $b): int => $position[$a->partnerId] <=> $position[$b->partnerId]);
        }
        $ties[] = ['tie' => $tie, 'resolved' => $resolved];

        return [
            array_merge($better, array_slice($group, 0, $tie->seats)),
            array_merge(array_slice($group, $tie->seats), $worse),
        ];
    }

    /** @param list<int> $order @param list<int> $ids */
    private static function sameIds(array $order, array $ids): bool
    {
        $a = array_map('intval', $order);
        $b = $ids;
        sort($a);
        sort($b);

        return $a === $b && count(array_unique($order)) === count($order);
    }
}
