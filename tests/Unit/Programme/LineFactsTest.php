<?php

declare(strict_types=1);

namespace Tests\Unit\Programme;

use App\Modules\Programme\Domain\BundleComponent;
use App\Modules\Programme\Domain\CatalogEntry;
use App\Modules\Programme\Domain\LineFacts;
use App\Modules\Programme\Domain\Money;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

// Naliczanie faktów i kwot (plan etapu C, sekcja 5). Ceny, VAT i stawki są publiczne (sklep, Regulamin v4);
// punkty w tych testach są fikcyjne, bo tabela punktów nie trafia do publicznego repozytorium.
final class LineFactsTest extends TestCase
{
    private static function shot(): CatalogEntry
    {
        return new CatalogEntry(1, 'flexi-care-biotic', true, 500, 1499, 3);
    }

    private static function forte(): CatalogEntry
    {
        return new CatalogEntry(2, 'd3-k2-chaga-biotic-forte', false, 2300, 13400, 70);
    }

    #[Test]
    public function t33_bundle_price_splits_by_catalog_price_and_gives_the_commission_from_the_mail_of_1_december(): void
    {
        // Z08 "Realna zmiana": 30 shotów FLEXI CARE + D3+K2 CHAGA FORTE za 549 zł, bez zniżki z kodu.
        $facts = LineFacts::forBundle([
            new BundleComponent(self::shot(), 30, false),
            new BundleComponent(self::forte(), 1, false),
        ], 1, 54900, 0);

        self::assertSame([40283, 10246], array_map(static fn ($f) => $f->netMinor, $facts));
        // Registered Partner: shoty 9%, D3+K2 CHAGA FORTE 10,5%: 36,25 + 10,76 = 47,01 zł.
        self::assertSame(3625, Money::percentOf($facts[0]->netMinor, 900));
        self::assertSame(1076, Money::percentOf($facts[1]->netMinor, 1050));
        // Punkty: suma składników (fikcyjne 0,3 i 7 pkt), opakowania D3 do rankingu, shoty w zestawie to pełna kuracja.
        self::assertSame([90, 70], array_map(static fn ($f) => $f->pointsTenths, $facts));
        self::assertSame([0, 1], array_map(static fn ($f) => $f->d3Packages, $facts));
        self::assertSame([40283, 10246], array_map(static fn ($f) => $f->cashbackEligibleNetMinor, $facts));
    }

    #[Test]
    public function gift_gets_no_points_and_no_part_of_the_price(): void
    {
        $gift = new CatalogEntry(3, 'pure-omega-3-care', false, 800, 4400, 50);
        $facts = LineFacts::forBundle([
            new BundleComponent(self::forte(), 1, false),
            new BundleComponent($gift, 1, true),
        ], 2, 2 * 20000, 0);

        self::assertCount(1, $facts);
        self::assertSame(2, $facts[0]->productId);
        self::assertSame(Money::netFromGross(40000, 2300), $facts[0]->netMinor);
        self::assertSame(140, $facts[0]->pointsTenths);
        self::assertSame(2, $facts[0]->d3Packages);
    }

    #[Test]
    public function product_line_uses_the_exact_discount_and_single_shots_stay_out_of_the_cashback_base(): void
    {
        // 45 shotów z kodem (0,39 zł za sztukę): do podstawy cashbacku wchodzi 30/45 netto.
        $fact = LineFacts::forProduct(self::shot(), 45, 45 * 1499, 45 * 39);
        self::assertSame(Money::netFromGross(45 * 1460, 500), $fact->netMinor);
        self::assertSame((int) round($fact->netMinor * 30 / 45), $fact->cashbackEligibleNetMinor);
        self::assertSame(135, $fact->pointsTenths);

        self::assertSame(0, LineFacts::forProduct(self::shot(), 29, 29 * 1499, 0)->cashbackEligibleNetMinor);
        $forte = LineFacts::forProduct(self::forte(), 1, 13400, 90);
        self::assertSame(10821, $forte->netMinor);
        self::assertSame($forte->netMinor, $forte->cashbackEligibleNetMinor);
    }

    #[Test]
    public function new_t8_amounts_for_ten_liver_care_and_thirty_shots_with_a_code(): void
    {
        $liver = new CatalogEntry(4, 'liver-care-biotic', false, 800, 16800, 1);
        $liverNet = LineFacts::forProduct($liver, 10, 168000, 900)->netMinor;
        $shotsNet = LineFacts::forProduct(self::shot(), 30, 44970, 1170)->netMinor;
        self::assertSame([154722, 41714], [$liverNet, $shotsNet]);

        $levels = ['registered' => [1050, 900, 20000], 'active' => [1365, 1170, 26001], 'clinical' => [1680, 1440, 32000], 'elite' => [2100, 1800, 40001]];
        foreach ($levels as $level => [$most, $shots, $expected]) {
            self::assertSame($expected, Money::percentOf($liverNet, $most) + Money::percentOf($shotsNet, $shots), $level);
        }
    }

    #[Test]
    public function split_always_adds_up_and_rounds_half_up(): void
    {
        self::assertSame([42297, 12603], Money::split(54900, [44970, 13400]));
        self::assertSame([34, 33, 33], Money::split(100, [1, 1, 1]));
        self::assertSame(100, array_sum(Money::split(100, [7, 13, 29])));
        self::assertSame(13636, Money::netFromGross(14727, 800));
        self::assertSame(5, Money::percentOf(50, 1000));
        self::assertSame(1, Money::percentOf(5, 1000));
    }
}
