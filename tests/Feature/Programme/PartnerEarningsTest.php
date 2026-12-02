<?php

declare(strict_types=1);

namespace Tests\Feature\Programme;

use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeKind;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Programme\Application\CatalogImport;
use App\Modules\Programme\Application\PartnerEarnings;
use App\Modules\Programme\Application\ShopOrdersClient;
use App\Modules\Programme\Application\SyncShopOrders;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Partners\Concerns\BrowsesPanel;
use Tests\Feature\Programme\Concerns\FakeShop;
use Tests\TestCase;

// Zarobki w Panelu (plik 02, rozdziały 7-8; mail z 01.12): punkty, netto i prowizja wstępna według produktu i poziomu.
// Stawki są publiczne (Regulamin v4); punkty w katalogu testowym są fikcyjne.
final class PartnerEarningsTest extends TestCase
{
    use BrowsesPanel;
    use RefreshDatabase;

    private FakeShop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00:00'));
        $this->shop = new FakeShop();
        $this->app->instance(ShopOrdersClient::class, $this->shop);
        $path = tempnam(sys_get_temp_dir(), 'katalog');
        file_put_contents($path, implode("\n", [
            'produkt;flexi-care-biotic;500;1499;3;900;1170;1440;1800',
            'produkt;d3-k2-chaga-biotic-forte;2300;13400;70;1050;1365;1680;2100',
            'produkt;liver-care-biotic;800;16800;11;1050;1365;1680;2100',
            'zestaw;zdrowe-stawy-kosci:recommended;flexi-care-biotic;30;0',
            'zestaw;zdrowe-stawy-kosci:recommended;d3-k2-chaga-biotic-forte;1;0',
        ]));
        $this->app->make(CatalogImport::class)->import($path);
        unlink($path);
    }

    private function partnerWithOrders(string $level = Partner::LEVEL_REGISTERED): Partner
    {
        $partner = $this->makePartner();
        $partner->forceFill(['level' => $level])->save();
        // Poziom miesiąca pochodzi z zamknięcia poprzedniego miesiąca (albo decyzji Biura).
        \App\Modules\Programme\Domain\PartnerMonth::query()->create(['partner_id' => $partner->getKey(), 'month' => '2026-12', 'level' => $level, 'protected' => false, 'level_source' => 'biuro']);
        $code = new DiscountCode(['code' => 'ANNA', 'kind' => DiscountCodeKind::Pierwszy, 'status' => DiscountCodeStatus::Aktywny]);
        $code->forceFill(['partner_id' => $partner->getKey()])->save();
        // T33: Z08 "Realna zmiana" za 549 zł; nowy T8: 10 x LIVER CARE i 30 shotów z kodem.
        $this->shop->add('00000000-0000-7000-8000-000000000801', 'ANNA', '2026-12-03T10:00:00+00:00', [[1, 'bundle', 'zdrowe-stawy-kosci:recommended', 1, 54900, 0]]);
        $this->shop->add('00000000-0000-7000-8000-000000000802', 'ANNA', '2026-12-05T10:00:00+00:00', [
            [2, 'product', 'liver-care-biotic', 10, 168000, 900],
            [3, 'product', 'flexi-care-biotic', 30, 44970, 1170],
        ]);
        $this->shop->asOf = '2026-12-20T12:00:00+00:00';
        $this->app->make(SyncShopOrders::class)->run(CarbonImmutable::parse('2026-12-20 12:00:00'));

        return $partner;
    }

    #[Test]
    public function commission_follows_the_product_rates_of_the_partner_level(): void
    {
        $earnings = $this->app->make(PartnerEarnings::class);

        // Registered Partner: T33 47,01 zł + nowy T8 200,00 zł.
        $summary = $earnings->summary($this->partnerWithOrders(), '2026-12');
        self::assertSame(4701 + 20000, $summary['commission_minor']);
        self::assertSame(40283 + 10246 + 154722 + 41714, $summary['net_minor']);
        self::assertSame(['level' => 'active_specialist', 'points_tenths' => 1000 - $summary['points_tenths'], 'net_minor' => 0], $summary['next']);
    }

    #[Test]
    public function elite_authority_gets_the_elite_rates(): void
    {
        $summary = $this->app->make(PartnerEarnings::class)->summary($this->partnerWithOrders('elite_authority'), '2026-12');

        // T33 przy 18% i 21% oraz nowy T8 dla Elite Authority (400,01 zł).
        self::assertSame(\App\Modules\Programme\Domain\Money::percentOf(40283, 1800) + \App\Modules\Programme\Domain\Money::percentOf(10246, 2100) + 40001, $summary['commission_minor']);
        self::assertNull($summary['next']);
    }

    #[Test]
    public function orders_page_shows_only_the_partners_own_orders_with_totals(): void
    {
        $partner = $this->partnerWithOrders();
        $other = $this->makePartner();
        $this->login($partner)->assertRedirect('/panel');

        $html = (string) $this->visit('GET', '/panel/zamowienia?miesiac=2026-12')->assertOk()->getContent();
        self::assertStringContainsString('1 × Zestaw „Stawy i kości”, Realna zmiana:', $html);
        self::assertStringContainsString('10 × LIVER CARE BIOTIC', $html);
        // Jedno zamówienie to jedna grupa: data tylko raz, na wszystkie pozycje zamówienia.
        self::assertSame(1, substr_count($html, '<td rowspan="2">05.12.2026'));
        self::assertStringContainsString("36,25\u{00A0}zł", $html);
        self::assertStringContainsString("10,76\u{00A0}zł", $html);
        self::assertStringContainsString("247,01\u{00A0}zł", $html);
        self::assertStringContainsString('<caption id="tabela-zamowien">Zamówienia z Twoim kodem, grudzień 2026</caption>', $html);

        // Inny Partner nie widzi cudzych zamówień.
        $this->visit('POST', '/panel/wyloguj');
        $this->login($other)->assertRedirect('/panel');
        $this->visit('GET', '/panel/zamowienia')->assertOk()->assertSee('W wybranym miesiącu nie ma zamówień z Twoim kodem.')->assertDontSee('36,25');
    }

    #[Test]
    public function dashboard_shows_points_and_preliminary_commission_of_the_month(): void
    {
        $partner = $this->partnerWithOrders();
        $this->login($partner)->assertRedirect('/panel');

        $html = (string) $this->visit('GET', '/panel')->assertOk()->getContent();
        self::assertStringContainsString("247,01\u{00A0}zł", $html);
        self::assertStringContainsString('Do poziomu Active Specialist brakuje', $html);
        self::assertStringContainsString('href="/panel/zamowienia"', $html);
    }

    #[Test]
    public function orders_page_requires_login_and_ignores_unknown_months(): void
    {
        $this->visit('GET', '/panel/zamowienia')->assertRedirect('/panel');
        $partner = $this->partnerWithOrders();
        $this->login($partner)->assertRedirect('/panel/zamowienia');
        $this->visit('GET', '/panel/zamowienia?miesiac=1999-01')->assertOk()->assertSee('grudzień 2026');
    }

    #[Test]
    public function a_past_month_is_labelled_with_its_name_and_without_next_level_advice(): void
    {
        $partner = $this->partnerWithOrders();
        $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00:00'));
        $this->login($partner)->assertRedirect('/panel');

        $html = (string) $this->visit('GET', '/panel/zamowienia?miesiac=2026-12')->assertOk()->getContent();
        self::assertStringContainsString('pkt w miesiącu: grudzień 2026', $html);
        self::assertStringContainsString('wstępnie w miesiącu: grudzień 2026', $html);
        self::assertStringNotContainsString('w tym miesiącu', $html);
        self::assertStringNotContainsString('brakuje', $html);
        // Suma roczna minionego miesiąca nazywa swój zakres, nie udaje stanu na dziś.
        self::assertStringContainsString('Od 1 stycznia 2026 do końca miesiąca (grudzień 2026):', $html);
        self::assertStringNotContainsString('Od początku roku:', $html);
        // Bieżący miesiąc (styczeń) bez zamówień.
        $this->visit('GET', '/panel/zamowienia')->assertOk()->assertSee('W wybranym miesiącu nie ma zamówień z Twoim kodem.')->assertSee('pkt w tym miesiącu');
        $this->visit('GET', '/panel/zamowienia?miesiac[]=x')->assertOk();
    }
}
