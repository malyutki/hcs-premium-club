<?php

declare(strict_types=1);

namespace Tests\Feature\Programme;

use App\Modules\Knowledge\Domain\CatalogProduct;
use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Domain\ProfileStatus;
use App\Modules\Programme\Application\MonthClosings;
use App\Modules\Programme\Application\PartnerEarnings;
use App\Modules\Programme\Domain\LedgerEntry;
use App\Modules\Programme\Domain\Level;
use App\Modules\Programme\Domain\LevelChange;
use App\Modules\Programme\Domain\MonthClosing;
use App\Modules\Programme\Domain\PartnerMonth;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Partners\Concerns\BrowsesPanel;
use Tests\TestCase;

// Zamknięcie miesiąca na bazie (plan etapu C, sekcja 5a): T15-T18, T20 i reguły zamykania. Punkty fikcyjne.
final class MonthClosingTest extends TestCase
{
    use BrowsesPanel;
    use RefreshDatabase;

    private int $productId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-01-01 03:00:00', 'Europe/Warsaw'));
        $product = CatalogProduct::query()->where('shop_slug', 'liver-care-biotic')->firstOrFail();
        $product->forceFill(['vat_rate_bp' => 800, 'price_minor' => 16800, 'points_tenths' => 11, 'rate_bp_registered' => 1050, 'rate_bp_active' => 1365, 'rate_bp_clinical' => 1680, 'rate_bp_elite' => 2100])->save();
        $this->productId = $product->id;
    }

    private function closings(): MonthClosings
    {
        return $this->app->make(MonthClosings::class);
    }

    private function partner(int $number, string $levelInDecember = Level::REGISTERED, bool $protected = false): Partner
    {
        $partner = $this->makePartner();
        $partner->forceFill(['profile_status' => ProfileStatus::Zatwierdzony, 'identifier' => Partner::identifierFor('PC_', $number), 'identifier_number' => $number, 'level' => $levelInDecember])->save();
        if ($levelInDecember !== Level::REGISTERED || $protected) {
            PartnerMonth::query()->create(['partner_id' => $partner->getKey(), 'month' => '2026-12', 'level' => $levelInDecember, 'protected' => $protected, 'level_source' => PartnerMonth::SOURCE_OFFICE]);
        }

        return $partner;
    }

    private function monthResult(Partner $partner, string $month, int $points, int $netZl, ?int $netMinor = null): void
    {
        $net = $netMinor ?? $netZl * 100;
        LedgerEntry::query()->create([
            'partner_id' => $partner->getKey(), 'product_id' => $this->productId, 'month' => $month, 'points_tenths' => $points * 10,
            'net_minor' => $net, 'cashback_eligible_net_minor' => $net,
            'd3_packages' => 0, 'reason' => 'order',
        ]);
    }

    private function office(): OfficeUser
    {
        return OfficeUser::query()->create(['name' => 'Biuro', 'email' => 'biuro-z@example.com', 'password' => 'haslo-biura-12345', 'role' => 'biuro']);
    }

    #[Test]
    public function closing_december_sets_january_levels_and_settles_december(): void
    {
        $active = $this->partner(1);
        $this->monthResult($active, '2026-12', 150, 1000);
        $elite = $this->partner(2, Level::ELITE);
        // T18: Elite Authority, prowizja netto 1 000 zł bez shotów kupionych pojedynczo: cashback 500 zł w produktach.
        // 21% od 4 761,90 zł netto to 1 000,00 zł prowizji; netto miesiąca 4 761,90 zł nie spełnia progu Elite (10 000 zł),
        // więc w styczniu Elite Authority zostaje dzięki Miesiącowi Ochronnemu.
        $this->monthResult($elite, '2026-12', 1200, 0, 476190);
        $nobody = $this->partner(3);

        $closing = $this->closings()->apply('2026-12');

        self::assertTrue($closing->isApplied());
        self::assertSame(Level::ACTIVE, MonthClosings::levelIn($active->id, '2027-01')['level']);
        self::assertSame(['level' => Level::ELITE, 'protected' => true], MonthClosings::levelIn($elite->id, '2027-01'));
        self::assertSame(Level::REGISTERED, MonthClosings::levelIn($nobody->id, '2027-01')['level']);
        self::assertSame(Level::ACTIVE, $active->refresh()->level);

        $december = PartnerMonth::query()->where('partner_id', $elite->id)->where('month', '2026-12')->sole();
        self::assertSame(100000, $december->commission_minor);
        self::assertSame(50000, $december->cashback_minor);
        self::assertSame(1, $december->place);
        $activeDecember = PartnerMonth::query()->where('partner_id', $active->id)->where('month', '2026-12')->sole();
        // Registered Partner w grudniu: 10,5% od 1 000 zł, bez cashbacku.
        self::assertSame(10500, $activeDecember->commission_minor);
        self::assertSame(0, $activeDecember->cashback_minor);
        self::assertTrue(LevelChange::query()->where('partner_id', $active->id)->where('to_level', Level::ACTIVE)->exists());

        // T20: pierwszy dzień miesiąca, licznik punktów od zera.
        self::assertSame(0, $this->app->make(PartnerEarnings::class)->summary($active->refresh(), '2027-01')['points_tenths']);
        // Drugi raz nic nie zmienia.
        $this->closings()->apply('2026-12');
        self::assertSame(1, LevelChange::query()->where('partner_id', $active->id)->count());
    }

    #[Test]
    public function only_finished_months_close_and_in_order(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->closings()->preview('2027-01');
    }

    #[Test]
    public function months_before_the_programme_start_are_not_closed(): void
    {
        try {
            $this->closings()->preview('2026-11');
            self::fail('Listopad jest przed startem programu.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('Program działa od 2026-12', $exception->getMessage());
        }
    }

    #[Test]
    public function a_month_waits_for_the_previous_one(): void
    {
        $this->travelTo(CarbonImmutable::parse('2027-02-01 03:00:00', 'Europe/Warsaw'));
        try {
            $this->closings()->preview('2027-01');
            self::fail('Styczeń przed grudniem.');
        } catch (InvalidArgumentException $exception) {
            self::assertStringContainsString('2026-12', $exception->getMessage());
        }
        $this->closings()->apply('2026-12');
        self::assertTrue($this->closings()->apply('2027-01')->isApplied());
    }

    #[Test]
    public function a_tie_on_the_boundary_blocks_the_closing_until_the_office_decides(): void
    {
        $people = [];
        foreach (range(1, 6) as $n) {
            $people[$n] = $this->partner($n);
            $this->monthResult($people[$n], '2026-12', $n <= 4 ? 1100 + $n : 1050, 12000);
        }

        $preview = $this->closings()->preview('2026-12');
        self::assertTrue($preview->hasOpenTies());
        try {
            $this->closings()->apply('2026-12');
            self::fail('Remis bez decyzji.');
        } catch (InvalidArgumentException) {
            self::assertFalse(MonthClosing::isClosed('2026-12'));
        }

        $tie = $preview->ties[0];
        $this->closings()->resolveTie('2026-12', $tie['key'], [$people[6]->id, $people[5]->id], $this->office());
        $this->closings()->apply('2026-12');

        self::assertSame(Level::ELITE, MonthClosings::levelIn($people[6]->id, '2027-01')['level']);
        self::assertSame(Level::CLINICAL, MonthClosings::levelIn($people[5]->id, '2027-01')['level']);
    }

    #[Test]
    public function t15_t16_protected_month_carries_across_two_closings(): void
    {
        $partner = $this->partner(1, Level::CLINICAL);
        $this->monthResult($partner, '2026-12', 200, 1000);
        $this->closings()->apply('2026-12');
        self::assertSame(['level' => Level::CLINICAL, 'protected' => true], MonthClosings::levelIn($partner->id, '2027-01'));

        $this->travelTo(CarbonImmutable::parse('2027-02-01 03:00:00', 'Europe/Warsaw'));
        $this->monthResult($partner, '2027-01', 200, 1000);
        $this->closings()->apply('2027-01');
        self::assertSame(['level' => Level::ACTIVE, 'protected' => false], MonthClosings::levelIn($partner->id, '2027-02'));
    }

    #[Test]
    public function t17_third_month_in_a_row_above_registered_creates_one_kit_task(): void
    {
        $partner = $this->partner(1, Level::ACTIVE);
        PartnerMonth::query()->create(['partner_id' => $partner->id, 'month' => '2026-11', 'level' => Level::ACTIVE, 'protected' => false, 'level_source' => PartnerMonth::SOURCE_OFFICE]);
        $this->monthResult($partner, '2026-12', 150, 1000);

        $this->closings()->apply('2026-12');

        $tasks = OfficeTask::query()->where('type', OfficeTaskType::KompletGabinetowy)->get();
        self::assertCount(1, $tasks);
        self::assertSame('PC_001', $tasks[0]->payload['code']);

        $this->travelTo(CarbonImmutable::parse('2027-02-01 03:00:00', 'Europe/Warsaw'));
        $this->monthResult($partner, '2027-01', 150, 1000);
        $this->closings()->apply('2027-01');
        self::assertSame(1, OfficeTask::query()->where('type', OfficeTaskType::KompletGabinetowy)->count());
    }

    #[Test]
    public function office_level_change_needs_a_reason_and_survives_the_closing(): void
    {
        $partner = $this->partner(1);
        $this->monthResult($partner, '2026-12', 0, 0);
        $office = $this->office();

        try {
            $this->closings()->changeLevel($partner, '2027-01', Level::CLINICAL, ' ', $office);
            self::fail('Bez powodu.');
        } catch (InvalidArgumentException) {
            self::assertSame(0, LevelChange::query()->count());
        }
        $this->closings()->changeLevel($partner, '2027-01', Level::CLINICAL, 'Decyzja Piotra', $office);
        $this->closings()->apply('2026-12');

        self::assertSame(Level::CLINICAL, MonthClosings::levelIn($partner->id, '2027-01')['level']);
        self::assertSame(Level::CLINICAL, $partner->refresh()->level);
        self::assertSame('Decyzja Piotra', LevelChange::query()->where('source', PartnerMonth::SOURCE_OFFICE)->value('reason'));
    }

    #[Test]
    public function closed_and_excluded_accounts_and_codes_without_account_are_not_ranked(): void
    {
        $active = $this->partner(1);
        $closed = $this->partner(2);
        $closed->forceFill(['profile_status' => ProfileStatus::Zamkniety])->save();
        $excluded = $this->partner(3);
        $excluded->forceFill(['excluded' => true])->save();
        $this->monthResult($closed, '2026-12', 2000, 20000);

        $preview = $this->closings()->preview('2026-12');

        self::assertSame(['PC_001'], array_column($preview->result, 'identifier'));
    }

    #[Test]
    public function a_refund_after_a_level_change_is_reversed_at_the_rate_it_was_charged(): void
    {
        $partner = $this->partner(1);
        // Grudzień: zamówienie jako Registered Partner (10,5%); luty: zwrot, gdy Partner ma już Elite Authority.
        LedgerEntry::query()->create(['partner_id' => $partner->id, 'product_id' => $this->productId, 'month' => '2026-12', 'rate_month' => '2026-12', 'points_tenths' => 110, 'net_minor' => 100000, 'cashback_eligible_net_minor' => 100000, 'd3_packages' => 0, 'reason' => 'order']);
        $this->closings()->apply('2026-12');
        $this->closings()->changeLevel($partner, '2027-01', Level::ELITE, 'Test', $this->office());
        $this->travelTo(CarbonImmutable::parse('2027-02-01 03:00:00', 'Europe/Warsaw'));
        $this->closings()->apply('2027-01');
        PartnerMonth::query()->where('partner_id', $partner->id)->where('month', '2027-02')->update(['level' => Level::ELITE]);
        LedgerEntry::query()->create(['partner_id' => $partner->id, 'product_id' => $this->productId, 'month' => '2027-02', 'rate_month' => '2026-12', 'points_tenths' => -110, 'net_minor' => -100000, 'cashback_eligible_net_minor' => -100000, 'd3_packages' => 0, 'reason' => 'reversal']);

        $this->travelTo(CarbonImmutable::parse('2027-03-01 03:00:00', 'Europe/Warsaw'));
        $this->closings()->apply('2027-02');

        self::assertSame(10500, PartnerMonth::query()->where('partner_id', $partner->id)->where('month', '2026-12')->value('commission_minor'));
        self::assertSame(-10500, PartnerMonth::query()->where('partner_id', $partner->id)->where('month', '2027-02')->value('commission_minor'));
    }

    #[Test]
    public function an_office_level_for_next_month_reaches_the_partner_copy_after_the_closing(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-15 12:00:00', 'Europe/Warsaw'));
        $partner = $this->partner(1);
        $this->closings()->changeLevel($partner, '2027-01', Level::CLINICAL, 'Decyzja Piotra', $this->office());
        self::assertSame(Level::REGISTERED, $partner->refresh()->level);

        $this->travelTo(CarbonImmutable::parse('2027-01-01 03:00:00', 'Europe/Warsaw'));
        $this->closings()->apply('2026-12');

        self::assertSame(Level::CLINICAL, $partner->refresh()->level);
    }

    #[Test]
    public function a_closed_month_shows_the_stored_settlement_even_after_a_rate_change(): void
    {
        $partner = $this->partner(1);
        $this->monthResult($partner, '2026-12', 150, 1000);
        $this->closings()->apply('2026-12');
        CatalogProduct::query()->whereKey($this->productId)->update(['rate_bp_registered' => 9999]);

        $summary = $this->app->make(PartnerEarnings::class)->summary($partner->refresh(), '2026-12');

        self::assertTrue($summary['closed']);
        self::assertSame(10500, $summary['commission_minor']);
    }

    #[Test]
    public function command_does_nothing_for_a_month_before_the_programme_start(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-15 03:00:00', 'Europe/Warsaw'));
        // Synchronizacja nie może się uruchomić: klient sklepu rzuciłby wyjątek.
        $this->app->instance(\App\Modules\Programme\Application\ShopOrdersClient::class, new class implements \App\Modules\Programme\Application\ShopOrdersClient {
            public function page(\DateTimeImmutable $since, array $codes, ?string $until = null, ?string $after = null): array
            {
                throw new \RuntimeException('Sklep nie powinien być pytany.');
            }
        });
        config(['hcds.shop_api_url' => 'https://example.test', 'hcds.shop_api_token' => str_repeat('t', 40)]);

        self::assertSame(0, Artisan::call('hcds:zamkniecie-miesiaca'));
        self::assertSame(0, MonthClosing::query()->count());
    }

    #[Test]
    public function command_closes_the_previous_month_without_ties(): void
    {
        $partner = $this->partner(1);
        $this->monthResult($partner, '2026-12', 150, 1000);

        Artisan::call('hcds:zamkniecie-miesiaca', ['--bez-synchronizacji' => true]);

        self::assertTrue(MonthClosing::isClosed('2026-12'));
        self::assertSame(Level::ACTIVE, $partner->refresh()->level);
    }
}
