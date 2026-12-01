<?php

declare(strict_types=1);

namespace Tests\Feature\Programme;

use App\Modules\Programme\Application\CatalogImport;
use App\Modules\Programme\Application\ProgrammeCatalog;
use App\Modules\Programme\Domain\LineFacts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

// Przypadki T5-T7, T26, T33 i T36 z pliku 02 na prawdziwym katalogu. Katalog i oczekiwane wyniki są poza gitem
// (docs/sources), bo zdradzają tabelę punktów; bez tych plików test jest pomijany.
final class SpecPointsTest extends TestCase
{
    use RefreshDatabase;

    private const string DIR = 'docs/sources/HCDS_KODY_2026-12-01/';

    #[Test]
    public function points_of_the_spec_test_cases_match_file_02(): void
    {
        $catalogFile = base_path(self::DIR . 'katalog-hcds.csv');
        $expectedFile = base_path(self::DIR . 'oczekiwane-punkty.json');
        if (! is_file($catalogFile) || ! is_file($expectedFile)) {
            self::markTestSkipped('Brak katalogu albo oczekiwanych wyników spoza repozytorium.');
        }
        $this->app->make(CatalogImport::class)->import($catalogFile);
        $catalog = $this->app->make(ProgrammeCatalog::class);
        $catalog->forget();
        /** @var array{przypadki: list<array{nr: string, pozycje: list<array{0: string, 1: string, 2: int}>, punkty_dziesiate: int}>} $expected */
        $expected = json_decode((string) file_get_contents($expectedFile), true, flags: JSON_THROW_ON_ERROR);

        foreach ($expected['przypadki'] as $case) {
            $points = 0;
            foreach ($case['pozycje'] as [$kind, $reference, $quantity]) {
                if ($kind === 'product') {
                    $product = $catalog->product($reference);
                    self::assertNotNull($product, $case['nr'] . ': ' . $reference);
                    $points += LineFacts::forProduct($product, $quantity, $product->priceMinor * $quantity, 0)->pointsTenths;
                } else {
                    $components = $catalog->bundle($reference);
                    self::assertNotNull($components, $case['nr'] . ': ' . $reference);
                    foreach (LineFacts::forBundle($components, $quantity, 100000 * $quantity, 0) as $fact) {
                        $points += $fact->pointsTenths;
                    }
                }
            }
            self::assertSame($case['punkty_dziesiate'], $points, $case['nr']);
        }
    }
}
