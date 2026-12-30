<?php

declare(strict_types=1);

namespace Tests\Feature\Office;

use App\Modules\Knowledge\Domain\CatalogProduct;
use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Programme\Application\SyncShopOrders;
use App\Modules\Programme\Domain\CatalogBundle;
use App\Modules\Programme\Domain\LedgerEntry;
use App\Modules\Programme\Domain\ShopOrder;
use App\Modules\SharedKernel\Domain\AuditLogEntry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Office\Concerns\BrowsesOffice;
use Tests\Feature\Programme\Concerns\ClosedDecember;
use Tests\TestCase;

// Biuro (plan etapu C, C9): zamówienia ze sklepu z korektą Biura widoczną w Panelu, katalog (produkt, zestaw)
// z księgowaniem pozycji spoza katalogu zaraz po zapisie, kod sklepu bez konta powiązany z Partnerem.
final class OfficeOrdersAndCatalogTest extends TestCase
{
    use BrowsesOffice;
    use ClosedDecember;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    #[Test]
    public function office_corrects_a_closed_month_order_in_the_current_month(): void
    {
        $partner = $this->closedDecember();
        $order = ShopOrder::query()->where('shop_order_id', '00000000-0000-7000-8000-000000000802')->sole();
        $liver = CatalogProduct::query()->where('shop_slug', 'liver-care-biotic')->sole();

        $this->loginOffice($this->makeOfficeUser());
        $this->office('GET', '/biuro/zamowienia?miesiac=2026-12')->assertOk()->assertSee('PC_001')->assertSee('ANNA')->assertSee('role="region" aria-labelledby="zamowienia-tabela" tabindex="0"', false);
        $this->office('GET', '/biuro/rozliczenia?miesiac=2026-12')->assertOk()->assertSee('role="region" aria-labelledby="rozliczenia-tabela" tabindex="0"', false);
        $this->office('GET', '/biuro/katalog')->assertOk()->assertSee('role="region" aria-labelledby="produkty-tabela" tabindex="0"', false);
        $this->office('GET', '/biuro/zamowienia?miesiac=2026-12&szukaj=pc_001')->assertOk()->assertSee('PC_001');
        // Wyszukiwanie po kodzie, identyfikatorze i początku numeru zamówienia (uuid); znaki LIKE nie są wzorcem.
        foreach (['anna' => 2, '00000000-0000-7000-8000-000000000802' => 1, '00000000-0000-7000' => 2, 'ABCD' => 0, '%' => 0, '0_' => 0] as $term => $count) {
            $html = $this->office('GET', '/biuro/zamowienia?miesiac=2026-12&szukaj=' . rawurlencode((string) $term))->assertOk()->getContent();
            self::assertSame($count, substr_count($html, 'href="/biuro/zamowienia/'), "szukaj={$term}");
        }
        $page = $this->office('GET', '/biuro/zamowienia/' . $order->id)->assertOk()->assertSee('LIVER CARE BIOTIC')->assertSee('Dodaj korektę')->getContent();
        // Produkt korekty (stawka prowizji) trzeba wybrać; żaden nie jest zaznaczony z góry.
        self::assertStringContainsString('<option value="" disabled selected>Wybierz produkt</option>', $page);
        self::assertStringNotContainsString('" selected>', str_replace('<option value="" disabled selected>', '', $page));
        self::assertStringContainsString('novalidate data-submit-once>', $page);
        self::assertMatchesRegularExpression('~class="hc-office-scroll" role="region" aria-labelledby="wpisy-\d+" tabindex="0">\s*<table class="hc-office-table">\s*<caption class="sr-only" id="wpisy-\d+">~', $page);
        $this->office('POST', '/biuro/zamowienia/' . $order->id . '/korekta', ['punkty' => '1', 'netto' => '0', 'powod' => 'x'])->assertSessionHasErrors(['produkt'], null, 'korekta');

        $back = '/biuro/zamowienia/' . $order->id . '#korekta';
        $this->office('POST', '/biuro/zamowienia/' . $order->id . '/korekta', ['produkt' => $liver->id, 'punkty' => '0', 'netto' => '0', 'powod' => 'x'])
            ->assertRedirect($back)->assertSessionHasErrors(['punkty'], null, 'korekta');
        $this->office('POST', '/biuro/zamowienia/' . $order->id . '/korekta', ['produkt' => $liver->id, 'punkty' => '1,25', 'netto' => '0', 'powod' => 'x'])
            ->assertSessionHasErrors(['punkty'], null, 'korekta');
        $this->office('POST', '/biuro/zamowienia/' . $order->id . '/korekta', ['produkt' => $liver->id, 'punkty' => '-8', 'netto' => '-155,56', 'powod' => 'Zwrot jednej sztuki poza sklepem.'])
            ->assertRedirect($back)->assertSessionHas('biuro_status');

        $entry = LedgerEntry::query()->where('reason', LedgerEntry::REASON_CORRECTION)->sole();
        self::assertSame(['2027-01', '2026-12', -80, -15556, $order->id], [$entry->month, $entry->rateMonth(), $entry->points_tenths, $entry->net_minor, $entry->shop_order_id]);
        self::assertSame(['zamowienie', 'wpis'], array_keys(AuditLogEntry::query()->where('action', 'programme.ledger_corrected')->sole()->changes));
        // Ten sam formularz wysłany drugi raz (ten sam token) nie dubluje korekty.
        $token = '0f6a1d6e-7c1b-4d55-9a3e-2b1f0c9d8e7a';
        foreach ([1, 2] as $attempt) {
            $this->office('POST', '/biuro/zamowienia/' . $order->id . '/korekta', ['produkt' => $liver->id, 'punkty' => '1', 'netto' => '0', 'powod' => 'Ponowienie.', 'token' => $token])->assertSessionHas('biuro_status');
        }
        self::assertSame(1, LedgerEntry::query()->where('operation_token', $token)->count());
        LedgerEntry::query()->where('operation_token', $token)->delete();
        $this->office('GET', '/biuro/zamowienia/' . $order->id)->assertSee('Zwrot jednej sztuki poza sklepem.');

        // Panel: korekta w styczniu z powodem; grudzień (zamknięty) bez zmian.
        $this->login($partner);
        $this->visit('GET', '/panel/zamowienia?miesiac=2027-01')->assertOk()->assertSee('Korekta Biura PNB Premium Club')->assertSee('Zwrot jednej sztuki poza sklepem.')->assertSee('-8');
        $this->visit('GET', '/panel/zamowienia?miesiac=2026-12')->assertOk()->assertDontSee('Korekta Biura PNB Premium Club');
    }

    #[Test]
    public function unknown_shop_item_is_booked_right_after_the_office_adds_it_to_the_catalog(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00:00'));
        $this->importTestCatalog();
        $partner = $this->approvedPartner(1);
        $this->giveCode($partner, 'ANNA');
        $this->shop->add('00000000-0000-7000-8000-000000000901', 'ANNA', '2026-12-10T10:00:00+00:00', [
            [1, 'product', 'gut-care-biotic', 2, 30000, 0],
            [2, 'bundle', 'nowy-zestaw:recommended', 1, 50000, 0],
        ]);
        $this->shop->asOf = '2026-12-20T12:00:00+00:00';
        $this->app->make(SyncShopOrders::class)->run(CarbonImmutable::parse('2026-12-20 12:00:00'));
        self::assertSame(0, LedgerEntry::query()->count());
        self::assertSame(2, OfficeTask::query()->where('type', OfficeTaskType::NieznanaPozycja)->count());

        $this->loginOffice($this->makeOfficeUser());
        $this->office('GET', '/biuro/katalog')->assertOk()->assertSee('gut-care-biotic')->assertSee('nowy-zestaw:recommended');
        $this->office('GET', '/biuro/zadania')->assertOk()->assertSee('Przejdź do Katalogu');

        $fields = ['nazwa' => 'GUT CARE BIOTIC', 'vat' => '8', 'cena' => '150', 'punkty' => '5,5', 'stawka_registered' => '10', 'stawka_active' => '13', 'stawka_clinical' => '16', 'stawka_elite' => '20', 'aktywny' => '1'];
        $this->office('POST', '/biuro/katalog/produkt', ['slug' => 'Gut Care'] + $fields)->assertSessionHasErrors(['slug'], null, 'produkt');
        $this->office('POST', '/biuro/katalog/produkt', ['slug' => 'gut-care-biotic', 'stawka_elite' => '120'] + $fields)->assertSessionHasErrors(['stawka_elite'], null, 'produkt');
        // Granice: punkty i cena muszą zmieścić się w księdze po pomnożeniu przez liczbę sztuk.
        $this->office('POST', '/biuro/katalog/produkt', ['slug' => 'gut-care-biotic', 'punkty' => '10000,1', 'cena' => '100000,01'] + $fields)->assertSessionHasErrors(['punkty', 'cena'], null, 'produkt');
        $this->office('POST', '/biuro/katalog/produkt', ['slug' => 'liver-care-biotic'] + $fields)->assertSessionHasErrors(['slug'], null, 'produkt');
        $this->office('POST', '/biuro/katalog/produkt', ['slug' => 'gut-care-biotic'] + $fields)->assertRedirect();

        $gut = CatalogProduct::query()->where('shop_slug', 'gut-care-biotic')->sole();
        self::assertSame([55, 15000, 800, 1300, true], [$gut->points_tenths, $gut->price_minor, $gut->vat_rate_bp, $gut->rate_bp_active, (bool) $gut->active]);
        // Pozycja zaksięgowana od razu: 2 × 5,5 pkt, netto 300 zł brutto / 1,08.
        $entry = LedgerEntry::query()->where('product_id', $gut->id)->sole();
        self::assertSame([110, 27778, '2026-12'], [$entry->points_tenths, $entry->net_minor, $entry->month]);
        $audit = AuditLogEntry::query()->where('action', 'programme.catalog_product_added')->sole();
        // W dzienniku tylko slug i nazwy zmienionych pól, bez wartości punktów i stawek.
        self::assertSame(['produkt', 'pola'], array_keys($audit->changes));
        self::assertSame('gut-care-biotic', $audit->changes['produkt']);
        self::assertStringNotContainsString('55', json_encode($audit->changes, JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString('1300', json_encode($audit->changes, JSON_THROW_ON_ERROR));

        // Edycja istniejącego produktu nie zmienia sluga.
        $this->office('POST', '/biuro/katalog/produkt/' . $gut->id, ['slug' => 'inny'] + $fields + ['punkty' => '6'])->assertRedirect('/biuro/katalog/produkt/' . $gut->id);
        self::assertSame('gut-care-biotic', $gut->fresh()->shop_slug);

        // Zestaw: co najmniej jeden płatny składnik, potem księgowanie zestawu.
        $flexi = CatalogProduct::query()->where('shop_slug', 'flexi-care-biotic')->sole();
        $this->office('POST', '/biuro/katalog/zestaw', ['zestaw' => 'nowy-zestaw:recommended', 'ilosc' => [$flexi->id => '2'], 'gratis' => [$flexi->id => '1']])->assertSessionHasErrors(['zestaw'], null, 'zestaw');
        $this->office('POST', '/biuro/katalog/zestaw', ['zestaw' => 'nowy-zestaw:recommended', 'ilosc' => [$flexi->id => 'dwa']])->assertSessionHasErrors(null, null, 'zestaw');
        $this->office('POST', '/biuro/katalog/zestaw', ['zestaw' => 'nowy-zestaw:recommended', 'ilosc' => [$flexi->id => '10', $gut->id => '1'], 'gratis' => [$gut->id => '1']])->assertRedirect();
        $bundle = CatalogBundle::query()->with('items')->where('shop_reference', 'nowy-zestaw:recommended')->sole();
        self::assertCount(2, $bundle->items);
        // Gratis w zestawie bez wpisu (bez punktów i bez części ceny): księguje się tylko płatny składnik.
        self::assertSame(1, LedgerEntry::query()->join('shop_order_lines', 'shop_order_lines.id', '=', 'partner_ledger.shop_order_line_id')->where('shop_order_lines.reference', 'nowy-zestaw:recommended')->count());
        self::assertTrue(AuditLogEntry::query()->where('action', 'programme.catalog_bundle_added')->exists());
    }

    #[Test]
    public function shop_code_without_account_is_registered_and_linked_to_a_partner(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00:00'));
        $this->importTestCatalog();
        $partner = $this->approvedPartner(2);
        $this->shop->add('00000000-0000-7000-8000-000000000911', 'GABINET', '2026-12-10T10:00:00+00:00', [[1, 'product', 'liver-care-biotic', 1, 16800, 0]]);

        $this->loginOffice($this->makeOfficeUser());
        $this->office('POST', '/biuro/kody/sklep', ['kod' => ''])->assertRedirect('/biuro/kody#sklep')->assertSessionHasErrors(['kod'], null, 'sklep');
        $this->office('POST', '/biuro/kody/sklep', ['kod' => 'gabinet'])->assertRedirect('/biuro/kody#sklep')->assertSessionHas('biuro_status');
        $this->office('POST', '/biuro/kody/sklep', ['kod' => 'GABINET'])->assertSessionHasErrors(['kod' => 'Kod GABINET jest już w PNB Premium Club.'], null, 'sklep');
        self::assertSame(DiscountCodeStatus::SklepBezKonta, DiscountCode::query()->where('code', 'GABINET')->sole()->status);
        $this->shop->asOf = '2026-12-20T12:00:00+00:00';
        $this->app->make(SyncShopOrders::class)->run(CarbonImmutable::parse('2026-12-20 12:00:00'));
        // Wpisy kodu bez konta: w księdze bez Partnera.
        self::assertSame([11, 0], [(int) LedgerEntry::query()->whereNull('partner_id')->sum('points_tenths'), LedgerEntry::query()->whereNotNull('partner_id')->count()]);

        $this->office('GET', '/biuro/partnerzy/' . $partner->id)->assertOk()->assertSee('GABINET');
        $this->office('POST', '/biuro/partnerzy/' . $partner->id . '/kod', ['kod' => 'GABINET'])->assertSessionHasErrors(['potwierdzenie'], null, 'przypisz');
        $this->office('POST', '/biuro/partnerzy/' . $partner->id . '/kod', ['kod' => 'gabinet', 'potwierdzenie' => '1'])->assertSessionHas('biuro_status');

        $code = DiscountCode::query()->where('code', 'GABINET')->sole();
        self::assertSame([DiscountCodeStatus::Aktywny, $partner->id], [$code->status, $code->partner_id]);
        self::assertSame(11, (int) LedgerEntry::query()->where('partner_id', $partner->id)->sum('points_tenths'));
        self::assertTrue(AuditLogEntry::query()->where('action', 'programme.shop_code_linked')->exists());
        // Lista Partnerów pokazuje punkty bieżącego miesiąca.
        $this->office('GET', '/biuro/partnerzy')->assertOk()->assertSee('1,1');
    }

    #[Test]
    public function office_saves_programme_settings(): void
    {
        $settings = $this->app->make(\App\Modules\SharedKernel\Application\Settings::class);
        $base = ['identifier_prefix' => 'PC_', 'identifier_past_prefixes' => '', 'code_min' => 4, 'code_max' => 16, 'code_pattern' => '^[A-Z0-9]+$', 'regulamin_version' => '3 z 07.10.2026', 'biuro_email' => '', 'shop_codes' => ''];
        $this->loginOffice($this->makeOfficeUser());
        $this->office('GET', '/biuro/ustawienia')->assertOk()->assertSee('emaile_programu', false)->assertSee('faktura_instrukcja', false);

        $this->office('POST', '/biuro/ustawienia', $base + ['emaile_programu' => '1', 'ranking_dzien' => '8'])->assertSessionHasErrors(['ranking_dzien'], null, 'ustawienia');
        self::assertFalse((bool) $settings->get('emaile_programu'));

        $this->office('POST', '/biuro/ustawienia', $base + ['emaile_programu' => '1', 'ranking_dzien' => '5', 'faktura_instrukcja' => 'Nabywca: PNB. Tytuł: {miesiac}, {identyfikator}.'])->assertSessionHasNoErrors();
        self::assertSame([true, 5, 'Nabywca: PNB. Tytuł: {miesiac}, {identyfikator}.'], [(bool) $settings->get('emaile_programu'), (int) $settings->get('ranking_dzien'), $settings->get('faktura_instrukcja')]);

        // Odznaczenie przy błędzie innego pola nie wraca po cichu do zaznaczenia.
        $this->office('POST', '/biuro/ustawienia', ['biuro_email' => 'to nie e-mail'] + $base)->assertSessionHasErrors(['biuro_email'], null, 'ustawienia');
        self::assertDoesNotMatchRegularExpression('~id="ust-emaile-programu"[^>]*checked~', $this->office('GET', '/biuro/ustawienia')->getContent());
        self::assertTrue((bool) $settings->get('emaile_programu'));

        // Pola nieprzesłane zostają; wyłączenie e-maili to brak zaznaczenia.
        $this->office('POST', '/biuro/ustawienia', $base)->assertSessionHasNoErrors();
        self::assertSame([false, 5], [(bool) $settings->get('emaile_programu'), (int) $settings->get('ranking_dzien')]);
    }

    #[Test]
    public function correction_reason_survives_linking_a_shop_code_after_the_month_closed(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00:00'));
        $this->importTestCatalog();
        $partner = $this->approvedPartner(3);
        $office = $this->makeOfficeUser();
        $this->app->make(\App\Modules\Programme\Application\ShopCodesWithoutAccount::class)->register('GABINET', $office);
        $this->shop->add('00000000-0000-7000-8000-000000000921', 'GABINET', '2026-12-10T10:00:00+00:00', [[1, 'product', 'liver-care-biotic', 1, 16800, 0]]);
        $this->shop->asOf = '2026-12-20T12:00:00+00:00';
        $this->app->make(SyncShopOrders::class)->run(CarbonImmutable::parse('2026-12-20 12:00:00'));
        $order = ShopOrder::query()->sole();
        $liver = CatalogProduct::query()->where('shop_slug', 'liver-care-biotic')->sole();
        $this->app->make(\App\Modules\Programme\Application\LedgerCorrections::class)->add($order, $liver, 5, 1000, true, 'Brakująca sztuka z reklamacji.', $office);

        $this->travelTo(CarbonImmutable::parse('2027-01-02 10:00:00', 'Europe/Warsaw'));
        $this->app->make(\App\Modules\Programme\Application\MonthClosings::class)->apply('2026-12');
        $this->app->make(\App\Modules\Programme\Application\ShopCodesWithoutAccount::class)->link('GABINET', $partner, $office);

        $correction = LedgerEntry::query()->where('reason', LedgerEntry::REASON_CORRECTION)->sole();
        self::assertSame([$partner->id, '2027-01', '2026-12'], [$correction->partner_id, $correction->month, $correction->rateMonth()]);
        self::assertSame('Brakująca sztuka z reklamacji. (po zamknięciu 2026-12)', $correction->note);
        self::assertSame('po zamknięciu 2026-12', LedgerEntry::query()->where('reason', LedgerEntry::REASON_ORDER)->sole()->note);
    }
}
