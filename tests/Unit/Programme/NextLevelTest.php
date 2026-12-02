<?php

declare(strict_types=1);

namespace Tests\Unit\Programme;

use App\Modules\Programme\Application\PartnerEarnings;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

// "Ile brakuje do progu kolejnego poziomu" (plik 02, rozdziały 6 i 8): najbliższy wyższy próg niespełniony w miesiącu.
final class NextLevelTest extends TestCase
{
    /** @return iterable<string, array{string, int, int, array{level: string, points_tenths: int, net_minor: int}|null}> */
    public static function cases(): iterable
    {
        yield 'początek' => ['registered_partner', 0, 0, ['level' => 'active_specialist', 'points_tenths' => 1000, 'net_minor' => 0]];
        yield '450 pkt, 3 400 zł (T10)' => ['registered_partner', 4500, 340000, ['level' => 'clinical_expert', 'points_tenths' => 0, 'net_minor' => 10000]];
        yield '1 050 pkt, 9 000 zł (T12)' => ['active_specialist', 10500, 900000, ['level' => 'elite_authority', 'points_tenths' => 0, 'net_minor' => 100000]];
        yield 'Clinical Expert, 200 pkt' => ['clinical_expert', 2000, 0, ['level' => 'elite_authority', 'points_tenths' => 8000, 'net_minor' => 1000000]];
        yield 'wszystkie progi' => ['registered_partner', 12000, 1200000, null];
        yield 'Elite Authority' => ['elite_authority', 0, 0, null];
        yield 'ujemne netto po zwrotach' => ['registered_partner', -1100, -15472, ['level' => 'active_specialist', 'points_tenths' => 2100, 'net_minor' => 0]];
        yield '120 pkt przy ujemnym netto' => ['registered_partner', 1200, -5000, ['level' => 'clinical_expert', 'points_tenths' => 2800, 'net_minor' => 355000]];
    }

    /** @param array{level: string, points_tenths: int, net_minor: int}|null $expected */
    #[Test]
    #[DataProvider('cases')]
    public function points_and_net_missing_to_the_nearest_unmet_threshold(string $level, int $points, int $net, ?array $expected): void
    {
        self::assertSame($expected, PartnerEarnings::nextLevel($level, $points, $net));
    }
}
