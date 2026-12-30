<?php

declare(strict_types=1);

namespace Tests\Unit\Programme;

use App\Modules\Partners\Domain\Partner;
use App\Modules\Programme\Domain\ClosingParticipant;
use App\Modules\Programme\Domain\Level;
use App\Modules\Programme\Domain\MonthClosingCalculator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

// Przypadki testowe z pliku 02 (rozdział 18) dla zamknięcia miesiąca: T10-T16, T30, T35. Punkty w dziesiątych,
// netto w groszach.
final class MonthClosingCalculatorTest extends TestCase
{
    private static function p(int $id, int $points, int $netZl, string $level = Level::REGISTERED, bool $protected = false, int $d3 = 0): ClosingParticipant
    {
        return new ClosingParticipant($id, Partner::identifierFor('PC_', $id), $level, $protected, $points * 10, $netZl * 100, $d3);
    }

    /** @param list<ClosingParticipant> $participants @return array<int, string> */
    private static function levels(array $participants, array $resolutions = []): array
    {
        return array_map(static fn ($d) => $d->level . ($d->protected ? '+MO' : ''), MonthClosingCalculator::compute($participants, $resolutions)['decisions']);
    }

    #[Test]
    public function t10_450_points_without_3500_net_is_active_specialist(): void
    {
        self::assertSame([1 => Level::ACTIVE], self::levels([self::p(1, 450, 3400)]));
    }

    #[Test]
    public function t11_450_points_and_3600_net_is_clinical_expert(): void
    {
        self::assertSame([1 => Level::CLINICAL], self::levels([self::p(1, 450, 3600)]));
    }

    #[Test]
    public function t12_1050_points_and_9000_net_is_clinical_expert(): void
    {
        self::assertSame([1 => Level::CLINICAL], self::levels([self::p(1, 1050, 9000)]));
    }

    #[Test]
    public function t13_six_elite_qualifiers_give_five_elite_and_one_clinical(): void
    {
        $people = array_map(static fn (int $i): ClosingParticipant => self::p($i, 1100 - $i, 12000), range(1, 6));
        $levels = self::levels($people);

        self::assertSame(Level::CLINICAL, $levels[6]);
        self::assertSame(5, count(array_filter($levels, static fn (string $l): bool => $l === Level::ELITE)));
    }

    #[Test]
    public function t14_equal_points_rank_by_net_then_d3_and_a_full_tie_on_the_boundary_needs_a_decision(): void
    {
        // Przy równych punktach wyżej wyższe netto, potem więcej opakowań D3+K2.
        $places = MonthClosingCalculator::places([self::p(1, 500, 4000), self::p(2, 500, 5000), self::p(3, 500, 5000, d3: 2)]);
        self::assertSame([1 => 3, 2 => 2, 3 => 1], $places);

        // Szósta i piąta osoba z progiem Elite z identycznym wynikiem: remis na granicy limitu 5.
        $people = array_map(static fn (int $i): ClosingParticipant => self::p($i, 1100 - min($i, 5), 12000), range(1, 6));
        $result = MonthClosingCalculator::compute($people);
        self::assertCount(1, $result['ties']);
        self::assertFalse($result['ties'][0]['resolved']);
        self::assertSame([5, 6], $result['ties'][0]['tie']->partnerIds);
        self::assertSame(1, $result['ties'][0]['tie']->seats);

        // Decyzja Biura: miejsce dostaje szósty.
        $levels = self::levels($people, [$result['ties'][0]['tie']->key() => [6, 5]]);
        self::assertSame(Level::ELITE, $levels[6]);
        self::assertSame(Level::CLINICAL, $levels[5]);
    }

    #[Test]
    public function full_ties_below_the_boundary_do_not_need_a_decision(): void
    {
        $result = MonthClosingCalculator::compute([self::p(1, 0, 0), self::p(2, 0, 0), self::p(3, 150, 0), self::p(4, 150, 0)]);

        self::assertSame([], $result['ties']);
    }

    #[Test]
    public function t15_and_t16_protected_month_first_then_the_level_from_results(): void
    {
        // Marzec: Clinical Expert z 200 punktami. Kwiecień: Clinical Expert w Miesiącu Ochronnym.
        self::assertSame([1 => Level::CLINICAL . '+MO'], self::levels([self::p(1, 200, 0, Level::CLINICAL)]));
        // Kwiecień (Miesiąc Ochronny) znów 200 punktów. Maj: Active Specialist.
        self::assertSame([1 => Level::ACTIVE], self::levels([self::p(1, 200, 0, Level::CLINICAL, protected: true)]));
    }

    #[Test]
    public function t30_five_qualifiers_plus_a_protected_elite_give_six_elite(): void
    {
        $people = array_map(static fn (int $i): ClosingParticipant => self::p($i, 1100 + $i, 12000), range(1, 5));
        $people[] = self::p(6, 300, 2000, Level::ELITE);
        $levels = self::levels($people);

        self::assertSame(Level::ELITE . '+MO', $levels[6]);
        self::assertSame(5, count(array_filter($levels, static fn (string $l): bool => $l === Level::ELITE)));
    }

    #[Test]
    public function t35_two_protected_elite_and_seven_qualifiers(): void
    {
        $people = array_map(static fn (int $i): ClosingParticipant => self::p($i, 1200 - $i, 12000), range(1, 7));
        $people[] = self::p(8, 100, 0, Level::ELITE);
        $people[] = self::p(9, 100, 0, Level::ELITE);
        $levels = self::levels($people);

        self::assertSame([Level::ELITE, Level::ELITE, Level::ELITE, Level::ELITE, Level::ELITE, Level::CLINICAL, Level::CLINICAL], array_map(static fn (int $i): string => $levels[$i], range(1, 7)));
        self::assertSame(Level::ELITE . '+MO', $levels[8]);
        self::assertSame(Level::ELITE . '+MO', $levels[9]);
    }

    #[Test]
    public function elite_who_meets_the_threshold_but_is_sixth_gets_clinical_not_protection(): void
    {
        // Założenie z planu (do potwierdzenia przez Piotra): próg spełniony, więc nie ma Miesiąca Ochronnego.
        $people = array_map(static fn (int $i): ClosingParticipant => self::p($i, 1200 - $i, 12000), range(1, 5));
        $people[] = self::p(6, 1050, 11000, Level::ELITE);

        self::assertSame(Level::CLINICAL, self::levels($people)[6]);
    }

    #[Test]
    public function clinical_limit_of_twenty_five_sends_the_rest_to_active_specialist(): void
    {
        $people = array_map(static fn (int $i): ClosingParticipant => self::p($i, 900 - $i, 5000), range(1, 27));
        $levels = self::levels($people);

        self::assertSame(25, count(array_filter($levels, static fn (string $l): bool => $l === Level::CLINICAL)));
        self::assertSame(Level::ACTIVE, $levels[26]);
        self::assertSame(Level::ACTIVE, $levels[27]);
    }

    #[Test]
    public function partner_without_orders_is_registered_partner(): void
    {
        self::assertSame([1 => Level::REGISTERED], self::levels([self::p(1, 0, 0, Level::ACTIVE)]));
    }
}
