<?php

declare(strict_types=1);

namespace Tests\Feature\Programme;

use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeKind;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Programme\Application\CatalogImport;
use App\Modules\Programme\Application\ShopOrdersClient;
use App\Modules\Programme\Application\SyncShopOrders;
use App\Modules\Programme\Domain\LedgerEntry;
use App\Modules\Programme\Domain\Money;
use App\Modules\SharedKernel\Application\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Partners\Concerns\BrowsesPanel;
use Tests\Feature\Programme\Concerns\FakeShop;
use Tests\TestCase;

// Synchronizacja zamówień ze sklepu i księga faktów (plan etapu C, sekcje 4-5). Punkty w katalogu testowym są fikcyjne.
final class ShopOrderSyncTest extends TestCase
{
    use BrowsesPanel;
    use RefreshDatabase;

    private FakeShop $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = new FakeShop();
        $this->app->instance(ShopOrdersClient::class, $this->shop);
        $this->importCatalog(<<<'CSV'
            # katalog testowy, punkty fikcyjne
            produkt;flexi-care-biotic;500;1499;3;900;1170;1440;1800
            produkt;d3-k2-chaga-biotic-forte;2300;13400;70;1050;1365;1680;2100
            produkt;pure-omega-3-care;800;4400;20;670;871;1072;1340
            zestaw;zdrowe-stawy-kosci:recommended;flexi-care-biotic;30;0
            zestaw;zdrowe-stawy-kosci:recommended;d3-k2-chaga-biotic-forte;1;0
            zestaw;zdrowe-stawy-kosci:full;flexi-care-biotic;30;0
            zestaw;zdrowe-stawy-kosci:full;d3-k2-chaga-biotic-forte;1;0
            zestaw;zdrowe-stawy-kosci:full;pure-omega-3-care;1;1
            CSV);
    }

    private function importCatalog(string $csv): void
    {
        $path = tempnam(sys_get_temp_dir(), 'katalog');
        file_put_contents($path, implode("\n", array_map('trim', explode("\n", $csv))));
        $this->app->make(CatalogImport::class)->import($path);
        unlink($path);
    }

    private function code(string $code, DiscountCodeStatus $status, ?int $partnerId = null): DiscountCode
    {
        $row = new DiscountCode(['code' => $code, 'kind' => DiscountCodeKind::Pierwszy, 'status' => $status]);
        $row->forceFill(['partner_id' => $partnerId])->save();

        return $row;
    }

    private function sync(string $now = '2026-12-10 12:00:00'): array
    {
        return $this->app->make(SyncShopOrders::class)->run(CarbonImmutable::parse($now));
    }

    /** @return array<string, int> */
    private function sums(?int $partnerId, string $month): array
    {
        $query = LedgerEntry::query()->where('month', $month);
        $partnerId === null ? $query->whereNull('partner_id') : $query->where('partner_id', $partnerId);

        return [
            'points' => (int) $query->clone()->sum('points_tenths'),
            'net' => (int) $query->clone()->sum('net_minor'),
            'cashback' => (int) $query->clone()->sum('cashback_eligible_net_minor'),
            'd3' => (int) $query->clone()->sum('d3_packages'),
        ];
    }

    #[Test]
    public function paid_orders_become_ledger_facts_for_the_partner_in_the_month_of_payment(): void
    {
        $partner = $this->makePartner();
        $this->code('ANNA', DiscountCodeStatus::Aktywny, $partner->getKey());
        // 2 shoty i Forte z kodem (rabaty ze sklepu) oraz Z08 "Realna zmiana" za 549 zł, opłacone 30.12 o 23:30 czasu polskiego.
        $this->shop->add('00000000-0000-7000-8000-000000000001', 'ANNA', '2026-12-30T22:30:00+00:00', [
            [1, 'product', 'flexi-care-biotic', 2, 2998, 78],
            [2, 'product', 'd3-k2-chaga-biotic-forte', 1, 13400, 90],
            [3, 'bundle', 'zdrowe-stawy-kosci:recommended', 1, 54900, 0],
        ]);

        $result = $this->sync();

        self::assertSame(['orders' => 1, 'entries' => 4], $result);
        $sums = $this->sums($partner->getKey(), '2026-12');
        self::assertSame(2 * 3 + 70 + 30 * 3 + 70, $sums['points']);
        self::assertSame(Money::netFromGross(2920, 500) + Money::netFromGross(13310, 2300) + 40283 + 10246, $sums['net']);
        // Dwa pojedyncze shoty nie wchodzą do podstawy cashbacku; shoty z zestawu tak.
        self::assertSame(Money::netFromGross(13310, 2300) + 40283 + 10246, $sums['cashback']);
        self::assertSame(2, $sums['d3']);
        // Kursor to czas sklepu (as_of), nie zegar HCDS.
        self::assertSame('2026-12-10T12:00:00+00:00', $this->app->make(Settings::class)->get('zamowienia_kursor'));
    }

    #[Test]
    public function a_second_run_adds_nothing_and_reads_from_the_cursor_with_an_overlap(): void
    {
        $partner = $this->makePartner();
        $this->code('ANNA', DiscountCodeStatus::Aktywny, $partner->getKey());
        $this->shop->add('00000000-0000-7000-8000-000000000002', 'ANNA', '2026-12-05T10:00:00+00:00', [[10, 'product', 'pure-omega-3-care', 1, 4400, 90]]);

        $this->sync('2026-12-10 12:00:00');
        $this->shop->asOf = '2026-12-10T12:15:00+00:00';
        $second = $this->sync('2026-12-10 12:15:00');

        self::assertSame(['orders' => 1, 'entries' => 0], $second);
        self::assertSame(1, LedgerEntry::query()->count());
        self::assertSame('2026-12-01T00:00:00+01:00', $this->shop->requests[0]['since']);
        self::assertSame('2026-12-09T12:00:00+00:00', $this->shop->requests[1]['since']);
    }

    #[Test]
    public function all_pages_of_one_sync_use_the_shop_time_of_the_first_page(): void
    {
        $partner = $this->makePartner();
        $this->code('ANNA', DiscountCodeStatus::Aktywny, $partner->getKey());
        $this->shop->perPage = 2;
        foreach ([1, 2, 3, 4, 5] as $n) {
            $this->shop->add(sprintf('00000000-0000-7000-8000-0000000001%02d', $n), 'ANNA', '2026-12-05T10:00:00+00:00', [[100 + $n, 'product', 'pure-omega-3-care', 1, 4400, 90]]);
        }

        self::assertSame(5, $this->sync()['orders']);
        self::assertCount(3, $this->shop->requests);
        self::assertSame([null, '2026-12-10T12:00:00+00:00', '2026-12-10T12:00:00+00:00'], array_column($this->shop->requests, 'until'));
        self::assertSame([null, '00000000-0000-7000-8000-000000000102', '00000000-0000-7000-8000-000000000104'], array_column($this->shop->requests, 'after'));
    }

    #[Test]
    public function cancellation_and_refund_reverse_the_facts_in_the_month_they_happen(): void
    {
        $partner = $this->makePartner();
        $this->code('ANNA', DiscountCodeStatus::Aktywny, $partner->getKey());
        $this->shop->add('00000000-0000-7000-8000-000000000003', 'ANNA', '2026-12-20T10:00:00+00:00', [[20, 'product', 'd3-k2-chaga-biotic-forte', 5, 67000, 450]]);
        $this->shop->asOf = '2026-12-21T12:00:00+00:00';
        $this->sync('2026-12-21 12:00:00');
        self::assertSame(350, $this->sums($partner->getKey(), '2026-12')['points']);
        $this->shop->asOf = '2027-01-03T12:00:00+00:00';

        // Zwrot w styczniu: plus zostaje w grudniu, minus w styczniu (plik 02, rozdział 5).
        $this->shop->add('00000000-0000-7000-8000-000000000003', 'ANNA', '2026-12-20T10:00:00+00:00', [[20, 'product', 'd3-k2-chaga-biotic-forte', 5, 67000, 450]], refundedAt: '2027-01-03T09:00:00+00:00');
        $this->sync('2027-01-03 12:00:00');
        $this->sync('2027-01-03 12:15:00');

        self::assertSame(350, $this->sums($partner->getKey(), '2026-12')['points']);
        self::assertSame(-350, $this->sums($partner->getKey(), '2027-01')['points']);
        self::assertSame(-5, $this->sums($partner->getKey(), '2027-01')['d3']);
        self::assertSame(2, LedgerEntry::query()->count());
    }

    #[Test]
    public function order_seen_only_after_its_refund_still_gets_both_entries(): void
    {
        $partner = $this->makePartner();
        $this->code('ANNA', DiscountCodeStatus::Aktywny, $partner->getKey());
        $this->shop->add('00000000-0000-7000-8000-000000000004', 'ANNA', '2026-12-02T10:00:00+00:00', [[30, 'product', 'pure-omega-3-care', 2, 8800, 180]], cancelledAt: '2026-12-04T09:00:00+00:00');

        $this->sync('2026-12-10 12:00:00');

        self::assertSame(['order', 'reversal'], LedgerEntry::query()->orderBy('id')->pluck('reason')->all());
        self::assertSame(0, $this->sums($partner->getKey(), '2026-12')['points']);
    }

    #[Test]
    public function shop_code_without_an_account_is_synced_without_a_partner(): void
    {
        $mirella = $this->code('MIRELLA', DiscountCodeStatus::SklepBezKonta);
        $this->shop->add('00000000-0000-7000-8000-000000000005', 'MIRELLA', '2026-12-02T10:00:00+00:00', [[40, 'bundle', 'zdrowe-stawy-kosci:full', 1, 61900, 0]]);

        $this->sync();

        self::assertSame(['MIRELLA'], $this->shop->requests[0]['codes']);
        // Gratis (OMEGA-3 w "Pełnej ścieżce") bez punktów i bez części ceny.
        self::assertSame(2, LedgerEntry::query()->where('discount_code_id', $mirella->getKey())->whereNull('partner_id')->count());
        self::assertSame(30 * 3 + 70, $this->sums(null, '2026-12')['points']);
    }

    #[Test]
    public function unknown_shop_item_opens_one_office_task_and_is_booked_after_the_catalog_is_filled(): void
    {
        $partner = $this->makePartner();
        $this->code('ANNA', DiscountCodeStatus::Aktywny, $partner->getKey());
        $this->shop->add('00000000-0000-7000-8000-000000000006', 'ANNA', '2026-12-02T10:00:00+00:00', [
            [50, 'product', 'magnesium-care-biotic', 1, 4900, 90],
            [51, 'product', 'pure-omega-3-care', 1, 4400, 90],
        ]);

        $this->sync('2026-12-10 12:00:00');
        $this->sync('2026-12-10 12:15:00');

        self::assertSame(1, LedgerEntry::query()->count());
        self::assertSame(1, OfficeTask::query()->where('type', OfficeTaskType::NieznanaPozycja)->count());
        self::assertSame('magnesium-care-biotic', OfficeTask::query()->where('type', OfficeTaskType::NieznanaPozycja)->value('payload')['code']);

        $this->importCatalog('produkt;magnesium-care-biotic;800;4900;13;600;780;960;1200');
        $this->sync('2026-12-10 12:30:00');

        self::assertSame(2, LedgerEntry::query()->count());
    }

    #[Test]
    public function linking_a_shop_code_moves_its_code_and_ledger_entries_to_the_partner(): void
    {
        $codes = $this->app->make(\App\Modules\Programme\Application\ShopCodesWithoutAccount::class);
        $codes->register('mirella', 'system');
        $this->shop->add('00000000-0000-7000-8000-000000000201', 'MIRELLA', '2026-12-02T10:00:00+00:00', [[60, 'product', 'pure-omega-3-care', 1, 4400, 90]]);
        $this->sync();
        $partner = $this->makePartner();
        $partner->forceFill(['profile_status' => \App\Modules\Partners\Domain\ProfileStatus::Zatwierdzony, 'identifier' => 'HCDS7', 'identifier_number' => 7])->save();

        $codes->link('MIRELLA', $partner, 'system');

        self::assertSame('MIRELLA', $partner->refresh()->activeCode()?->code);
        self::assertSame(20, $this->sums($partner->getKey(), '2026-12')['points']);
        self::assertSame(0, LedgerEntry::query()->whereNull('partner_id')->count());
        $this->expectException(InvalidArgumentException::class);
        $codes->register('MIRELLA', 'system');
    }

    #[Test]
    public function a_shop_code_is_linked_only_to_an_approved_partner_without_a_code(): void
    {
        $codes = $this->app->make(\App\Modules\Programme\Application\ShopCodesWithoutAccount::class);
        $codes->register('ZDROWOMYSLE', 'system');
        $partner = $this->makePartner();

        try {
            $codes->link('ZDROWOMYSLE', $partner, 'system');
            self::fail('Profil niezatwierdzony.');
        } catch (InvalidArgumentException) {
            self::assertNull($partner->refresh()->activeCode());
        }
        $partner->forceFill(['profile_status' => \App\Modules\Partners\Domain\ProfileStatus::Zatwierdzony, 'identifier' => 'HCDS8', 'identifier_number' => 8])->save();
        $this->code('ANNA', DiscountCodeStatus::Aktywny, $partner->getKey());
        $this->expectException(InvalidArgumentException::class);
        $codes->link('ZDROWOMYSLE', $partner, 'system');
    }

    #[Test]
    public function office_task_for_an_unknown_item_explains_the_item_not_a_partner(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $this->code('ANNA', DiscountCodeStatus::Aktywny, $this->makePartner()->getKey());
        $this->shop->add('00000000-0000-7000-8000-000000000301', 'ANNA', '2026-12-02T10:00:00+00:00', [[70, 'product', 'nowy-produkt', 1, 1000, 0]]);
        $this->sync();
        $office = \App\Modules\Office\Domain\OfficeUser::query()->create(['name' => 'Biuro', 'email' => 'biuro-p@example.com', 'password' => 'haslo-biura-12345', 'role' => 'biuro']);
        $this->visit('POST', '/biuro/logowanie', ['email' => $office->email, 'password' => 'haslo-biura-12345'], 'b', ip: '198.51.100.20');
        $mail = \Illuminate\Support\Facades\Mail::sent(\App\Modules\SharedKernel\Infrastructure\Mail\TemplateMail::class)->last();
        $this->visit('POST', '/biuro/kod', ['kod' => $mail->values['kod']], 'b', ip: '198.51.100.20');

        $html = (string) $this->visit('GET', '/biuro/zadania', [], 'b', ip: '198.51.100.20')->assertOk()->getContent();
        self::assertStringContainsString('Pozycja sklepu:', $html);
        self::assertStringContainsString('nowy-produkt', $html);
        self::assertStringNotContainsString('dane osoby usunięte', $html);
    }

    #[Test]
    public function booked_facts_stay_frozen_after_a_catalog_change_and_a_refund_nets_to_zero(): void
    {
        $partner = $this->makePartner();
        $this->code('ANNA', DiscountCodeStatus::Aktywny, $partner->getKey());
        $this->shop->add('00000000-0000-7000-8000-000000000401', 'ANNA', '2026-12-05T10:00:00+00:00', [[80, 'bundle', 'zdrowe-stawy-kosci:full', 1, 61900, 0]]);
        $this->sync('2026-12-10 12:00:00');
        $december = $this->sums($partner->getKey(), '2026-12');

        // Biuro zmienia katalog: gratis staje się płatny, punkty innego składnika rosną.
        $this->importCatalog("produkt;flexi-care-biotic;500;1499;9;900;1170;1440;1800\nzestaw;zdrowe-stawy-kosci:full;flexi-care-biotic;30;0\nzestaw;zdrowe-stawy-kosci:full;d3-k2-chaga-biotic-forte;1;0\nzestaw;zdrowe-stawy-kosci:full;pure-omega-3-care;1;0");
        $this->shop->asOf = '2027-01-03T12:00:00+00:00';
        $this->shop->add('00000000-0000-7000-8000-000000000401', 'ANNA', '2026-12-05T10:00:00+00:00', [[80, 'bundle', 'zdrowe-stawy-kosci:full', 1, 61900, 0]], refundedAt: '2027-01-03T09:00:00+00:00');
        $this->sync('2027-01-03 12:00:00');

        self::assertSame($december, $this->sums($partner->getKey(), '2026-12'));
        $january = $this->sums($partner->getKey(), '2027-01');
        self::assertSame(array_map(static fn (int $v): int => -$v, $december), $january);
        self::assertSame(4, LedgerEntry::query()->count());
    }

    #[Test]
    public function a_code_added_later_gets_its_orders_from_the_start_of_the_programme(): void
    {
        $partner = $this->makePartner();
        $this->code('ANNA', DiscountCodeStatus::Aktywny, $partner->getKey());
        $this->sync('2026-12-05 12:00:00');
        $this->shop->asOf = '2026-12-10T12:00:00+00:00';
        $this->sync('2026-12-10 12:00:00');

        $this->app->make(\App\Modules\Programme\Application\ShopCodesWithoutAccount::class)->register('MIRELLA', 'system');
        $this->shop->add('00000000-0000-7000-8000-000000000501', 'MIRELLA', '2026-12-02T10:00:00+00:00', [[90, 'product', 'pure-omega-3-care', 1, 4400, 90]]);
        $this->shop->asOf = '2026-12-10T12:15:00+00:00';
        $result = $this->sync('2026-12-10 12:15:00');

        self::assertSame(1, $result['orders']);
        $mirella = array_values(array_filter($this->shop->requests, static fn (array $r): bool => $r['codes'] === ['MIRELLA']));
        self::assertSame('2026-12-01T00:00:00+01:00', $mirella[0]['since']);
        self::assertNotNull(DiscountCode::query()->where('code', 'MIRELLA')->value('orders_synced_at'));
        // Pozostałe kody dalej od kursora, z tą samą górną granicą.
        $anna = array_values(array_filter($this->shop->requests, static fn (array $r): bool => $r['codes'] === ['ANNA']));
        self::assertSame('2026-12-09T12:00:00+00:00', end($anna)['since']);
        self::assertSame('2026-12-10T12:15:00+00:00', end($anna)['until']);
    }

    #[Test]
    public function entries_booked_without_a_partner_get_one_once_the_code_is_linked(): void
    {
        $code = $this->code('MIRELLA', DiscountCodeStatus::SklepBezKonta);
        $this->shop->add('00000000-0000-7000-8000-000000000601', 'MIRELLA', '2026-12-02T10:00:00+00:00', [[95, 'product', 'pure-omega-3-care', 1, 4400, 90]]);
        $this->sync();
        // Powiązanie, które ominęło przeniesienie wpisów (np. w trakcie synchronizacji).
        $partner = $this->makePartner();
        $code->forceFill(['partner_id' => $partner->getKey(), 'status' => DiscountCodeStatus::Aktywny])->save();

        $this->shop->asOf = '2026-12-10T12:15:00+00:00';
        $this->sync('2026-12-10 12:15:00');

        self::assertSame(0, LedgerEntry::query()->whereNull('partner_id')->count());
        self::assertSame(20, $this->sums($partner->getKey(), '2026-12')['points']);
    }

    #[Test]
    public function without_codes_the_cursor_is_not_moved(): void
    {
        $this->sync();

        self::assertNull($this->app->make(Settings::class)->get('zamowienia_kursor'));
    }

    /** @return iterable<string, array{string, bool, bool}> */
    public static function closedAccounts(): iterable
    {
        // [stan konta, zamówienie po wyłączeniu kodu, czy nalicza]
        yield 'zamknięte, po wyłączeniu' => ['zamkniety', true, false];
        yield 'wykluczone, po wyłączeniu' => ['wykluczony', true, false];
        yield 'zamknięte, przed wyłączeniem' => ['zamkniety', false, true];
        yield 'zmiana kodu, konto działa' => ['zatwierdzony', true, true];
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('closedAccounts')]
    public function orders_on_a_code_shut_down_with_its_account_are_kept_without_accrual(string $account, bool $afterShutdown, bool $accrues): void
    {
        $partner = $this->makePartner();
        $partner->forceFill([
            'profile_status' => $account === 'zamkniety' ? \App\Modules\Partners\Domain\ProfileStatus::Zamkniety : \App\Modules\Partners\Domain\ProfileStatus::Zatwierdzony,
            'excluded' => $account === 'wykluczony',
        ])->save();
        $code = $this->code('ANNA', DiscountCodeStatus::Wylaczony, $partner->getKey());
        $code->forceFill(['deactivated_at' => CarbonImmutable::parse('2026-12-05 12:00:00')])->save();
        $placed = $afterShutdown ? '2026-12-06T10:00:00+00:00' : '2026-12-04T10:00:00+00:00';
        $this->shop->add('00000000-0000-7000-8000-000000000701', 'ANNA', $placed, [[110, 'product', 'pure-omega-3-care', 1, 4400, 90]]);

        $this->sync();
        $this->shop->asOf = '2026-12-10T12:15:00+00:00';
        $this->sync('2026-12-10 12:15:00');

        $order = \App\Modules\Programme\Domain\ShopOrder::query()->sole();
        self::assertSame($accrues ? 1 : 0, LedgerEntry::query()->count());
        self::assertSame($accrues ? null : 'konto_zamkniete', $order->getAttribute('accrual_skipped'));
    }

    #[Test]
    public function an_order_seen_after_its_month_was_closed_is_booked_in_the_open_month_with_a_note(): void
    {
        $partner = $this->makePartner();
        $this->code('ANNA', DiscountCodeStatus::Aktywny, $partner->getKey());
        \App\Modules\Programme\Domain\MonthClosing::query()->create(['month' => '2026-12', 'status' => 'zastosowane', 'result' => [], 'ties' => [], 'computed_at' => now()]);
        $this->travelTo(CarbonImmutable::parse('2027-01-05 12:00:00'));
        $this->shop->asOf = '2027-01-05T12:00:00+00:00';
        $this->shop->add('00000000-0000-7000-8000-000000000901', 'ANNA', '2026-12-30T10:00:00+00:00', [[120, 'product', 'pure-omega-3-care', 1, 4400, 90]]);

        $this->sync('2027-01-05 12:00:00');

        $entry = LedgerEntry::query()->sole();
        self::assertSame('2027-01', $entry->month);
        self::assertSame('po zamknięciu 2026-12', $entry->getAttribute('note'));
    }

    #[Test]
    public function linking_a_code_after_its_month_was_closed_moves_the_entries_to_the_open_month(): void
    {
        $codes = $this->app->make(\App\Modules\Programme\Application\ShopCodesWithoutAccount::class);
        $codes->register('MIRELLA', 'system');
        $this->shop->add('00000000-0000-7000-8000-000000000951', 'MIRELLA', '2026-12-02T10:00:00+00:00', [[130, 'product', 'pure-omega-3-care', 1, 4400, 90]]);
        $this->sync();
        \App\Modules\Programme\Domain\MonthClosing::query()->create(['month' => '2026-12', 'status' => 'zastosowane', 'result' => [], 'ties' => [], 'computed_at' => now()]);
        $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00:00'));
        $partner = $this->makePartner();
        $partner->forceFill(['profile_status' => \App\Modules\Partners\Domain\ProfileStatus::Zatwierdzony, 'identifier' => 'HCDS9', 'identifier_number' => 9])->save();

        $codes->link('MIRELLA', $partner, 'system');

        $entry = LedgerEntry::query()->sole();
        self::assertSame($partner->id, $entry->partner_id);
        self::assertSame('2027-01', $entry->month);
        self::assertSame('2026-12', $entry->rateMonth());
        self::assertSame('po zamknięciu 2026-12', $entry->getAttribute('note'));
    }

    #[Test]
    public function codes_that_never_worked_are_not_asked_about(): void
    {
        $this->code('PROPOZYCJA', DiscountCodeStatus::Proponowany);
        $this->code('ODRZUCONY', DiscountCodeStatus::Odrzucony);

        $this->sync();

        self::assertSame([], $this->shop->requests);
    }

    #[Test]
    public function import_rejects_unknown_products_and_malformed_rows_without_partial_changes(): void
    {
        $import = $this->app->make(CatalogImport::class);
        foreach ([
            "produkt;nie-ma-takiego;800;100;10;1;1;1;1",
            "produkt;pure-omega-3-care;800;4400;dziesięć;1;1;1;1",
            "produkt;pure-omega-3-care;800;4400;10;20000;1;1;1",
            "zestaw;zdrowe-stawy-kosci:duzy;pure-omega-3-care;1;0",
            "produkt;pure-omega-3-care;800;0;10;1;1;1;1",
            "zestaw;zdrowe-stawy-kosci:start;pure-omega-3-care;1;0\nzestaw;zdrowe-stawy-kosci:start;pure-omega-3-care;1;1",
        ] as $row) {
            $path = tempnam(sys_get_temp_dir(), 'katalog');
            file_put_contents($path, "produkt;flexi-care-biotic;500;1499;99;900;1170;1440;1800\n" . $row);
            try {
                $import->import($path);
                self::fail('Import powinien odrzucić: ' . $row);
            } catch (InvalidArgumentException) {
                self::assertSame(3, (int) \App\Modules\Knowledge\Domain\CatalogProduct::query()->where('shop_slug', 'flexi-care-biotic')->value('points_tenths'));
            } finally {
                unlink($path);
            }
        }
    }
}
