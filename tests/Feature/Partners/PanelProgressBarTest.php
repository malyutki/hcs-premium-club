<?php

declare(strict_types=1);

namespace Tests\Feature\Partners;

use App\Modules\Partners\Domain\Partner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

// Pasek postępu w polu "Moje punkty" (Start i bieżący miesiąc Zamówień): ozdobny, ale nie może sugerować
// spełnionego progu, gdy go nie ma (Elite Authority z 0 pkt), ani pojawiać się dla minionego miesiąca.
final class PanelProgressBarTest extends TestCase
{
    /** @return iterable<string, array{0: string, 1: int, 2: array{level: string, points_tenths: int, net_minor: int}|null, 3: bool, 4: int|null, 5?: string}> */
    public static function cases(): iterable
    {
        $next = static fn (string $level, int $points, int $net = 0): array => ['level' => $level, 'points_tenths' => $points, 'net_minor' => $net];

        yield 'Elite Authority, 0 pkt' => ['elite_authority', 0, null, false, null];
        yield 'Elite Authority, 2 000 pkt' => ['elite_authority', 20000, null, false, null];
        yield 'wszystkie progi spełnione' => ['active_specialist', 12000, null, false, 100];
        yield 'początek miesiąca' => ['registered_partner', 0, $next('active_specialist', 1000), false, 0];
        yield 'ujemne punkty po zwrotach' => ['registered_partner', -1100, $next('active_specialist', 2100), false, 0];
        yield '55 z 400 pkt' => ['active_specialist', 550, $next('clinical_expert', 3450, 192685), false, 13];
        yield 'brakuje tylko netto' => ['registered_partner', 4500, $next('clinical_expert', 0, 10000), false, null];
        yield 'miniony miesiąc' => ['registered_partner', 550, $next('active_specialist', 450), true, null];
        // Awans na Elite w miesiącu, zanim zamknięcie zaktualizuje partners.level.
        yield 'Elite w miesiącu, konto jeszcze Clinical' => ['elite_authority', 0, null, false, null, 'clinical_expert'];
        // Odwrotnie: konto jeszcze Elite, a miesiąc już na niższym poziomie ze spełnionymi progami.
        yield 'konto Elite, miesiąc Active ze spełnionymi progami' => ['active_specialist', 12000, null, false, 100, 'elite_authority'];
    }

    /** @param array{level: string, points_tenths: int, net_minor: int}|null $next */
    #[Test]
    #[DataProvider('cases')]
    public function progress_bar_matches_the_points_state(string $level, int $points, ?array $next, bool $past, ?int $width, ?string $accountLevel = null): void
    {
        $partner = new Partner();
        $partner->level = $accountLevel ?? $level;
        $earnings = ['points_tenths' => $points, 'net_minor' => 0, 'commission_minor' => 0, 'cashback_minor' => 0, 'year_points_tenths' => $points, 'next' => $next, 'level' => $level, 'protected' => false, 'closed' => false];

        $html = view('partners::partials.earnings-cards', ['earnings' => $earnings, 'partner' => $partner] + ($past ? ['monthLabel' => 'listopad 2026', 'yearLabel' => '2026'] : []))->render();

        if ($width === null) {
            self::assertStringNotContainsString('hc-panel-progress', $html);
        } else {
            self::assertStringContainsString('<div class="hc-panel-progress" aria-hidden="true"><span style="width: ' . $width . '%"></span></div>', $html);
        }
    }
}
