<?php

declare(strict_types=1);

namespace Tests\Feature\Programme;

use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Domain\ProfileStatus;
use App\Modules\Programme\Application\SyncShopOrders;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Partners\Concerns\BrowsesPanel;
use Tests\Feature\Programme\Concerns\ClosedDecember;
use Tests\TestCase;

// Ranking w Panelu (plik 02, rozdział 8; T21): miejsca, identyfikatory, punkty i poziomy bez danych osobowych;
// "Moje miejsce" i prognoza na starcie Panelu.
final class RankingTest extends TestCase
{
    use BrowsesPanel;
    use ClosedDecember;
    use RefreshDatabase;

    /** @var list<Partner> */
    private array $partners = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00:00'));
        $this->importTestCatalog();
        // PC_001-PC_007: PC_001 ma 110 pkt (próg Active Specialist), pozostali 1,1 pkt × numer; PC_002 ma też dużo punktów w listopadzie.
        foreach (range(1, 7) as $n) {
            $partner = $this->approvedPartner($n);
            $this->giveCode($partner, 'KOD' . $n);
            $this->partners[] = $partner;
            $this->shop->add(sprintf('00000000-0000-7000-8000-%012d', $n), 'KOD' . $n, '2026-12-05T10:00:00+00:00', [[$n * 10, 'product', 'liver-care-biotic', $n === 1 ? 100 : $n, 16800 * ($n === 1 ? 100 : $n), 0]]);
        }
        $this->shop->add('00000000-0000-7000-8000-000000000100', 'KOD2', '2026-11-05T10:00:00+00:00', [[1000, 'product', 'liver-care-biotic', 200, 16800 * 200, 0]]);
        $excluded = $this->approvedPartner(8, ['excluded' => true]);
        $this->giveCode($excluded, 'KOD8');
        $this->shop->add('00000000-0000-7000-8000-000000000008', 'KOD8', '2026-12-05T10:00:00+00:00', [[800, 'product', 'liver-care-biotic', 500, 16800 * 500, 0]]);
        $this->approvedPartner(9)->forceFill(['profile_status' => ProfileStatus::Zamkniety])->save();
        $this->shop->asOf = '2026-12-20T12:00:00+00:00';
        $this->app->make(SyncShopOrders::class)->run(CarbonImmutable::parse('2026-12-20 12:00:00'));
    }

    #[Test]
    public function ranking_shows_places_and_identifiers_only(): void
    {
        $me = $this->partners[2];
        $this->login($me);
        $html = $this->visit('GET', '/panel/ranking')->assertOk()->getContent();

        self::assertMatchesRegularExpression('~<td class="is-number">1</td>\s*<th scope="row">PC_001<~', $html);
        self::assertMatchesRegularExpression('~<tr\s+class="is-me"\s*>\s*<td class="is-number">6</td>\s*<th scope="row">PC_003 <span class="hc-badge">To Ty</span>~', $html);
        // Limit 5 miejsc po piątym wierszu; 7 uczestników, bez wykluczonego i zamkniętego.
        self::assertStringContainsString('Limit Elite Authority: 5 miejsc', $html);
        self::assertStringNotContainsString('Limit Clinical Expert', $html);
        self::assertSame(7, substr_count($html, '<th scope="row">PC_'));
        foreach (['PC_008', 'PC_009', 'Partner ', '@example.com', 'KOD'] as $hidden) {
            self::assertStringNotContainsString($hidden, $html, $hidden);
        }
        foreach ($this->partners as $partner) {
            self::assertStringNotContainsString('partner' . $partner->id . '@', $html);
        }

        // Rok: PC_002 z listopadem na pierwszym miejscu.
        $year = $this->visit('GET', '/panel/ranking?widok=rok')->assertOk()->getContent();
        self::assertMatchesRegularExpression('~<td class="is-number">1</td>\s*<th scope="row">PC_002<~', $year);
        self::assertStringNotContainsString('Limit Elite Authority', $year);
    }

    #[Test]
    public function dashboard_shows_my_place_and_forecast(): void
    {
        $this->login($this->partners[0]);
        $this->visit('GET', '/panel')->assertOk()
            ->assertSeeInOrder(['Moje miejsce', '1', 'z 7 w rankingu tego miesiąca'])
            ->assertSeeInOrder(['Prognoza', 'Active Specialist', 'Ostateczny poziom ustala zamknięcie miesiąca.']);
        $this->login($this->partners[6]);
        $this->visit('GET', '/panel')->assertOk()
            ->assertSeeInOrder(['Moje miejsce', '2', 'z 7 w rankingu tego miesiąca'])
            ->assertSeeInOrder(['Prognoza', 'Registered Partner', 'Ostateczny poziom ustala zamknięcie miesiąca.']);
    }

    #[Test]
    public function partner_without_identifier_is_not_in_the_ranking(): void
    {
        $this->login($this->makePartner(['profile_status' => ProfileStatus::Nowy]));
        $this->visit('GET', '/panel/ranking')->assertOk()->assertSee('Nie ma Cię jeszcze w rankingu')->assertDontSee('To Ty');
        $this->visit('GET', '/panel')->assertOk()->assertSee('Miejsce pojawi się, gdy będziesz w rankingu');
    }
}
