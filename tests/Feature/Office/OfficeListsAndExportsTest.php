<?php

declare(strict_types=1);

namespace Tests\Feature\Office;

use App\Modules\Academy\Domain\AcademyWaitlistEntry;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Partners\Domain\ProfileStatus;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Infrastructure\Csv\SafeCsv;
use App\Modules\SharedKernel\Domain\AuditLogEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Office\Concerns\BrowsesOffice;
use Tests\TestCase;

final class OfficeListsAndExportsTest extends TestCase
{
    use BrowsesOffice;
    use RefreshDatabase;

    private OfficeUser $user;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->user = $this->makeOfficeUser(['name' => 'Ewa Biuro']);
        $this->loginOffice($this->user);
    }

    // T25: UTM zapisane przy koncie są widoczne w Biurze.
    public function test_partners_list_shows_identifier_code_status_level_date_and_utm_with_status_filter(): void
    {
        $anna = $this->makePartner(['imie_nazwisko' => 'Anna Nowak', 'profile_status' => ProfileStatus::Zatwierdzony, 'identifier' => 'PC_001', 'identifier_number' => 1,
            'utm_source' => 'facebook', 'utm_medium' => 'cpc', 'utm_campaign' => 'jesien', 'utm_content' => 'wideo']);
        $this->giveCode($anna, 'ANNA5');
        $this->makePartner(['imie_nazwisko' => 'Ewa Kowalska']);
        $this->makePartner(['imie_nazwisko' => 'Ola Wykluczona', 'excluded' => true]);

        $this->office('GET', '/biuro/partnerzy')->assertOk()
            ->assertSee('Anna Nowak')->assertSee('PC_001')->assertSee('ANNA5')->assertSee('Zatwierdzony')
            ->assertSee('Registered Partner')->assertSee('facebook / cpc / jesien / wideo')->assertSee('Ewa Kowalska')
            ->assertSee(now()->timezone('Europe/Warsaw')->format('d.m.Y'));

        $this->office('GET', '/biuro/partnerzy?status=zatwierdzony')->assertSee('Anna Nowak')->assertDontSee('Ewa Kowalska');
        $this->office('GET', '/biuro/partnerzy?status=nowy')->assertSee('Ewa Kowalska')->assertDontSee('Anna Nowak');
        $this->office('GET', '/biuro/partnerzy?status=wykluczeni')->assertSee('Ola Wykluczona')->assertDontSee('Ewa Kowalska');
        $this->office('GET', '/biuro/partnerzy?szukaj=anna5')->assertSee('Anna Nowak')->assertDontSee('Ewa Kowalska');
    }

    public function test_partner_card_shows_account_history_from_the_audit_log(): void
    {
        $anna = $this->makePartner(['imie_nazwisko' => 'Anna Nowak']);
        $code = $this->giveCode($anna, 'ANNA5', DiscountCodeStatus::Proponowany);
        app(AuditLog::class)->record($anna, 'partner.registered', $anna);
        app(AuditLog::class)->record($anna, 'partner.code_proposed', $code, ['code' => 'ANNA5']);
        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/zatwierdz');

        $this->office('GET', '/biuro/partnerzy/' . $anna->id)->assertOk()
            ->assertSee('Historia konta')
            ->assertSeeInOrder(['Zatwierdzenie profilu', 'Propozycja kodu', 'Rejestracja'])
            ->assertSee('Ewa Biuro')
            ->assertSee('Zatwierdź kod');
    }

    public function test_partners_csv_export_is_an_attachment_with_bom_escaped_formulas_and_is_logged(): void
    {
        $this->makePartner(['imie_nazwisko' => '=HYPERLINK("http://evil.example","x")', 'utm_source' => '+cmd', 'telefon' => '-5']);

        $response = $this->office('POST', '/biuro/partnerzy/eksport', ['status' => 'nowy']);

        $response->assertOk();
        self::assertStringStartsWith('attachment;', (string) $response->headers->get('Content-Disposition'));
        self::assertStringContainsString('.csv', (string) $response->headers->get('Content-Disposition'));
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        self::assertStringContainsString('private', (string) $response->headers->get('Cache-Control'));
        $csv = $response->streamedContent();
        self::assertStringStartsWith(SafeCsv::BOM, $csv);
        self::assertStringContainsString("'=HYPERLINK", $csv);
        self::assertStringContainsString("'+cmd", $csv);
        self::assertStringContainsString(";'-5;", $csv);
        self::assertStringNotContainsString(';=HYPERLINK', $csv);
        self::assertStringContainsString('Imię i nazwisko', $csv);

        $entry = AuditLogEntry::query()->where('action', 'office.partners_exported')->sole();
        self::assertSame('office_user', $entry->actor_type);
        self::assertSame($this->user->id, $entry->actor_id);
        self::assertSame(1, $entry->changes['wiersze']);
        self::assertSame('nowy', $entry->changes['filtr']);
    }

    public function test_export_routes_do_not_end_in_csv_and_need_post(): void
    {
        foreach (['/biuro/partnerzy/eksport', '/biuro/lista-akademii/eksport'] as $path) {
            self::assertStringEndsNotWith('.csv', $path);
            $this->office('GET', $path)->assertStatus(405);
        }
        self::assertSame(0, AuditLogEntry::query()->where('action', 'like', '%exported')->count());
    }

    public function test_waitlist_list_and_csv_export(): void
    {
        AcademyWaitlistEntry::query()->create(['email' => 'ola@example.com', 'miasto' => 'Kraków', 'utm_source' => 'newsletter']);
        AcademyWaitlistEntry::query()->create(['email' => '@zly@example.com', 'miasto' => null]);

        $this->office('GET', '/biuro/lista-akademii')->assertOk()
            ->assertSee('ola@example.com')->assertSee('Kraków')->assertSee('newsletter')->assertSee('bez miasta');

        $response = $this->office('POST', '/biuro/lista-akademii/eksport')->assertOk();
        self::assertStringStartsWith('attachment;', (string) $response->headers->get('Content-Disposition'));
        $csv = $response->streamedContent();
        self::assertStringStartsWith(SafeCsv::BOM, $csv);
        self::assertStringContainsString('ola@example.com;Kraków;', $csv);
        self::assertStringContainsString("'@zly@example.com", $csv);
        self::assertSame(2, AuditLogEntry::query()->where('action', 'office.waitlist_exported')->sole()->changes['wiersze']);
    }

    public function test_audit_log_viewer_filters_by_subject_and_actor(): void
    {
        $anna = $this->makePartner(['imie_nazwisko' => 'Anna Nowak']);
        $ewa = $this->makePartner(['imie_nazwisko' => 'Ewa Kowalska']);
        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/notatka', ['notatka' => 'a']);
        app(AuditLog::class)->record($ewa, 'partner.logged_in', $ewa);

        $this->office('GET', '/biuro/dziennik')->assertOk()->assertSee('Notatka Biura')->assertSee('Logowanie do Panelu')->assertSee('Logowanie do Biura');
        $this->office('GET', '/biuro/dziennik?subject_type=partner&subject_id=' . $anna->id)->assertSee('Notatka Biura')->assertDontSee('Logowanie do Panelu');
        $this->office('GET', '/biuro/dziennik?actor_type=partner&actor_id=' . $ewa->id)->assertSee('Logowanie do Panelu')->assertDontSee('Notatka Biura');
        $this->office('GET', '/biuro/dziennik?actor_type=office_user&actor_id=' . $this->user->id)->assertSee('Notatka Biura')->assertDontSee('Logowanie do Panelu');
    }
}
