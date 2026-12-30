<?php

declare(strict_types=1);

namespace Tests\Feature\Office;

use App\Modules\Knowledge\Domain\CatalogProduct;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Domain\ProfileStatus;
use App\Modules\Programme\Application\MonthClosings;
use App\Modules\Programme\Domain\LedgerEntry;
use App\Modules\Programme\Domain\Level;
use App\Modules\Programme\Domain\MonthClosing;
use App\Modules\SharedKernel\Domain\AuditLogEntry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Office\Concerns\BrowsesOffice;
use Tests\TestCase;

// Zamknięcie miesiąca w Biurze (plik 02, rozdział 15): podgląd, remis, zastosowanie, ręczny poziom z powodem.
final class OfficeMonthClosingTest extends TestCase
{
    use BrowsesOffice;
    use RefreshDatabase;

    private OfficeUser $office;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(CarbonImmutable::parse('2027-01-02 10:00:00', 'Europe/Warsaw'));
        $this->office = $this->makeOfficeUser();
    }

    private function partnerWithPoints(int $number, int $points): Partner
    {
        $partner = $this->makePartner();
        $partner->forceFill(['profile_status' => ProfileStatus::Zatwierdzony, 'identifier' => Partner::identifierFor('PC_', $number), 'identifier_number' => $number])->save();
        LedgerEntry::query()->create([
            'partner_id' => $partner->id, 'product_id' => CatalogProduct::query()->value('id'), 'month' => '2026-12', 'points_tenths' => $points * 10,
            'net_minor' => 1200000, 'cashback_eligible_net_minor' => 0, 'd3_packages' => 0, 'reason' => 'order',
        ]);

        return $partner;
    }

    #[Test]
    public function office_sees_the_preview_resolves_a_tie_and_applies_the_closing(): void
    {
        $people = [];
        foreach (range(1, 6) as $n) {
            $people[$n] = $this->partnerWithPoints($n, $n <= 4 ? 1100 + $n : 1050);
        }
        $this->loginOffice($this->office);

        $this->visit('GET', '/biuro/zamkniecie', [], 'b')->assertOk()
            ->assertSee('Remisy do decyzji')->assertSee('Najpierw rozstrzygnij remisy.')->assertSee('PC_006');

        $tie = MonthClosing::query()->sole()->ties[0];
        $this->visit('POST', '/biuro/zamkniecie/2026-12/remis', ['remis' => $tie['key'], 'kolejnosc' => [$people[5]->id => 2, $people[6]->id => 1]], 'b')->assertRedirect('/biuro/zamkniecie?miesiac=2026-12');
        // Bez potwierdzenia nic się nie dzieje, a błąd jest przy polu.
        $this->visit('POST', '/biuro/zamkniecie/2026-12/zastosuj', [], 'b')->assertRedirect()->assertSessionHasErrors(['potwierdzenie'], null, 'zastosuj');
        self::assertFalse(MonthClosing::isClosed('2026-12'));
        $version = MonthClosings::version(MonthClosing::query()->sole());

        // Podgląd zmienia się po otwarciu (nowe zamówienie): zastosowanie odrzucone, miesiąc dalej otwarty.
        $this->partnerWithPoints(7, 50);
        $this->visit('POST', '/biuro/zamkniecie/2026-12/zastosuj', ['potwierdzenie' => '1', 'wersja' => $version], 'b')->assertRedirect()->assertSessionHas('biuro_error');
        self::assertFalse(MonthClosing::isClosed('2026-12'));

        $version = MonthClosings::version(MonthClosing::query()->sole());
        $this->visit('POST', '/biuro/zamkniecie/2026-12/zastosuj', ['potwierdzenie' => '1', 'wersja' => $version], 'b')->assertRedirect('/biuro/zamkniecie?miesiac=2026-12');
        self::assertTrue(MonthClosing::isClosed('2026-12'));
        self::assertSame(Level::ELITE, MonthClosings::levelIn($people[6]->id, '2027-01')['level']);
        self::assertTrue(AuditLogEntry::query()->where('action', 'programme.closing_tie_resolved')->exists());
        self::assertTrue(AuditLogEntry::query()->where('action', 'programme.month_closed')->where('actor_id', $this->office->id)->exists());
        $this->visit('GET', '/biuro/zamkniecie?miesiac=2026-12', [], 'b')->assertOk()->assertSee('Zastosowane');
    }

    #[Test]
    public function office_changes_a_level_only_with_a_reason(): void
    {
        $partner = $this->partnerWithPoints(1, 0);
        $this->loginOffice($this->office);

        $this->visit('POST', '/biuro/partnerzy/' . $partner->id . '/poziom', ['miesiac' => '2027-01', 'poziom' => Level::CLINICAL, 'powod' => ''], 'b')
            ->assertSessionHasErrors(['powod'], null, 'poziom');
        $this->visit('POST', '/biuro/partnerzy/' . $partner->id . '/poziom', ['miesiac' => '2026-05', 'poziom' => Level::CLINICAL, 'powod' => 'X'], 'b')
            ->assertSessionHasErrors(['miesiac'], null, 'poziom');
        $this->visit('POST', '/biuro/partnerzy/' . $partner->id . '/poziom', ['miesiac' => '2027-01', 'poziom' => Level::CLINICAL, 'powod' => 'Decyzja Piotra'], 'b')
            ->assertRedirect('/biuro/partnerzy/' . $partner->id . '#poziom');

        self::assertSame(Level::CLINICAL, $partner->refresh()->level);
        $this->visit('GET', '/biuro/partnerzy/' . $partner->id, [], 'b')->assertOk()->assertSee('Decyzja Piotra')->assertSee('W tym miesiącu: Clinical Expert');
    }

    #[Test]
    public function preview_shows_an_office_decision_for_next_month_and_tie_errors_at_the_fields(): void
    {
        $people = [];
        foreach (range(1, 6) as $n) {
            $people[$n] = $this->partnerWithPoints($n, $n <= 4 ? 1100 + $n : 1050);
        }
        $this->app->make(MonthClosings::class)->changeLevel($people[1], '2027-01', Level::ACTIVE, 'Decyzja Piotra', $this->office);
        $this->loginOffice($this->office);

        $this->visit('GET', '/biuro/zamkniecie', [], 'b')->assertOk()->assertSee('Decyzja Biura (wynik zamknięcia: Elite Authority)');
        $tie = MonthClosing::query()->sole()->ties[0];
        $this->visit('POST', '/biuro/zamkniecie/2026-12/remis', ['remis' => $tie['key'], 'kolejnosc' => [$people[5]->id => 1, $people[6]->id => 1]], 'b')
            ->assertSessionHasErrors(['remis'], null, 'remis');
        $this->visit('GET', '/biuro/zamkniecie', [], 'b')->assertOk()->assertSee('Każda osoba musi mieć inną pozycję.');
    }

    #[Test]
    public function partners_cannot_use_the_closing_screens(): void
    {
        $partner = $this->partnerWithPoints(1, 200);
        $this->login($partner)->assertRedirect('/panel');

        $this->visit('POST', '/biuro/zamkniecie/2026-12/zastosuj', ['potwierdzenie' => '1'])->assertRedirect('/biuro');
        $this->visit('POST', '/biuro/partnerzy/' . $partner->id . '/poziom', ['miesiac' => '2027-01', 'poziom' => Level::ELITE, 'powod' => 'x'])->assertRedirect('/biuro');
        self::assertFalse(MonthClosing::isClosed('2026-12'));
        self::assertSame(Level::REGISTERED, $partner->refresh()->level);
    }
}
