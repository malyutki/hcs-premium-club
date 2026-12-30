<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Domain\ProfileStatus;
use App\Modules\Programme\Domain\Level;
use App\Modules\Programme\Domain\PartnerMonth;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Application\EmailTemplates;
use App\Modules\SharedKernel\Domain\AuditLogEntry;
use App\Modules\SharedKernel\Infrastructure\Mail\TemplateMail;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Office\Concerns\BrowsesOffice;
use Tests\TestCase;

// Testy Piotra z paczki Z18-Z34 (29.12.2026, "Panel i Biuro"): T37-T41 krok po kroku.
final class PremiumClubAcceptanceTest extends TestCase
{
    use BrowsesOffice;
    use RefreshDatabase;

    private const string SITE = 'https://premiumclub.pro-noo-biotics.com';

    private const string OLD_WORDS = '/HCDS|Society|certyfikat|profilu zawodowego|weryfikacji profilu|hcds\.pl/iu';

    // T37 i T39: rejestracja z zawodem "inny", Biuro zatwierdza profil i kod, kod działa, identyfikator ma trzy cyfry.
    public function test_t37_t39_profession_other_registers_gets_an_identifier_and_a_working_code(): void
    {
        Mail::fake();
        config(['app.url' => self::SITE, 'hcds.settings.biuro_email' => 'biuro@example.com']);
        \Illuminate\Support\Facades\URL::useOrigin(self::SITE);
        $url = parse_url(self::SITE);
        $this->withHeaders(['Origin' => $url['scheme'] . '://' . $url['host'] . (isset($url['port']) ? ':' . $url['port'] : '')])->postJson('/api/rejestracja', [
            'imie_nazwisko' => 'Anna Nowak', 'email' => 'anna@example.com', 'haslo' => self::PASSWORD, 'zawod' => 'inny',
            'profil_url' => 'https://instagram.com/annanowak', 'telefon' => '', 'zgoda_regulamin' => 'on', 'oswiadczenie_apz' => 'on', 'zgoda_dane' => 'on', 'firma' => '',
        ])->assertOk();
        $anna = Partner::query()->sole();
        $anna->forceFill(['email_verified_at' => now()])->save();
        $this->login($anna, 'p')->assertRedirect('/panel');
        $this->visit('POST', '/panel/kod', ['kod' => 'ANNA5'], 'p')->assertRedirect('/panel');

        $this->loginOffice($this->makeOfficeUser());
        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/zatwierdz')->assertSessionHas('biuro_status');
        $code = $anna->discountCodes()->sole();
        $this->office('POST', '/biuro/kody/' . $code->id . '/zatwierdz')->assertSessionHas('biuro_status');
        $this->office('POST', '/biuro/zadania/' . OfficeTask::query()->sole()->id . '/wykonane', ['potwierdzenie' => '1'])->assertSessionHas('biuro_status');

        self::assertSame('PC_001', $anna->fresh()->identifier);
        self::assertSame(DiscountCodeStatus::Aktywny, $code->fresh()->status);
        $this->visit('GET', '/panel', [], 'p')->assertOk()->assertSee('PC_001')->assertSee('ANNA5');
        // T41: link w każdej wiadomości buduje sama aplikacja, na adresie z APP_URL.
        $links = Mail::queued(TemplateMail::class)->map(static fn (TemplateMail $mail): string => (string) ($mail->values['link'] ?? ''));
        self::assertGreaterThanOrEqual(3, $links->count());
        foreach ($links as $link) {
            self::assertStringStartsWith(self::SITE . '/', $link);
        }
    }

    // T38: konto z dawnym HCDS27 ma wszędzie PC_027, także w dzienniku i w eksporcie danych osoby. Wpis w bazie się nie zmienia.
    public function test_t38_the_old_identifier_is_shown_nowhere(): void
    {
        $anna = $this->makePartner(['profile_status' => ProfileStatus::Zatwierdzony, 'identifier' => 'HCDS27', 'identifier_number' => 27]);
        $office = $this->makeOfficeUser();
        app(AuditLog::class)->record($office, 'office.profile_approved', $anna, ['identyfikator' => 'HCDS27', 'numer' => 27]);
        app(AuditLog::class)->record($office, 'office.task_done', $anna, ['typ' => 'paczka_cashback', 'kod' => 'HCDS27']);
        (require app_path('Modules/Office/Infrastructure/Database/Migrations/2026_12_30_100000_rename_partner_identifiers.php'))->up();

        $this->login($anna, 'p')->assertRedirect('/panel');
        $this->loginOffice($office);
        $pages = [
            $this->visit('GET', '/panel', [], 'p'), $this->visit('GET', '/panel/ranking', [], 'p'),
            $this->office('GET', '/biuro/partnerzy'), $this->office('GET', '/biuro/partnerzy/' . $anna->id), $this->office('GET', '/biuro/dziennik'),
        ];
        foreach ($pages as $page) {
            $page->assertOk()->assertSee('PC_027')->assertDontSee('HCDS27');
        }
        $export = json_encode(app(\App\Modules\Office\Application\PersonData::class)->export($anna->fresh()), JSON_THROW_ON_ERROR);
        self::assertStringContainsString('PC_027', $export);
        self::assertStringNotContainsString('HCDS27', $export);
        self::assertSame('HCDS27', AuditLogEntry::query()->where('action', 'office.profile_approved')->sole()->changes['identyfikator']);
    }

    // T40 i kontrola nazw w Panelu po zalogowaniu: Active Specialist nie widzi certyfikatu ani dawnej nazwy.
    public function test_t40_active_specialist_sees_no_certificate_and_no_old_name(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-20 12:00:00'));
        $anna = $this->makePartner(['profile_status' => ProfileStatus::Zatwierdzony, 'identifier' => 'PC_001', 'identifier_number' => 1]);
        // Poziom jak po zamknięciu miesiąca: na koncie (kafelki Panelu) i w miesiącu (ranking).
        $anna->forceFill(['level' => Level::ACTIVE])->save();
        PartnerMonth::query()->create(['partner_id' => $anna->getKey(), 'month' => '2026-12', 'level' => Level::ACTIVE, 'protected' => false, 'level_source' => PartnerMonth::SOURCE_OFFICE]);
        $this->giveCode($anna, 'ANNA5');
        $this->login($anna)->assertRedirect('/panel');
        $this->visit('GET', '/panel/ranking')->assertOk()->assertSeeInOrder(['PC_001', 'Active Specialist']);

        foreach (['', '/zamowienia', '/ranking', '/cashback', '/biblioteka', '/klinika', '/dokumenty', '/rozliczenia', '/ustawienia'] as $path) {
            $html = (string) $this->visit('GET', '/panel' . $path)->assertOk()->getContent();
            self::assertStringContainsString(' - Panel Partnera PNB Premium Club</title>', $html, $path);
            // Dokumenty programu czekają na nowy regulamin (Z34): zdanie o nazwie i tytuł regulaminu zostają.
            $html = str_replace(['(wcześniej HCDS)', 'Regulamin Programu Partnerskiego HCDS 2026'], '', $html);
            self::assertDoesNotMatchRegularExpression(self::OLD_WORDS, preg_replace('#/build/[^"]+|hcds-[\w.-]+#', '', $html), $path);
        }
    }

    // T41: każdy e-mail wychodzi od "PNB Premium Club", bez dawnej nazwy (linki wszystkich 12 szablonów: PartnerMailIdTest i SettlementTest).
    public function test_t41_every_email_comes_from_the_new_name(): void
    {
        $templates = app(EmailTemplates::class);
        foreach ($templates->keys() as $key) {
            $values = array_fill_keys(EmailTemplates::PLACEHOLDERS, 'x');
            Mail::to('anna@example.com')->sendNow(new TemplateMail($key, ['identyfikator' => 'PC_027', 'link' => config('app.url') . '/panel'] + $values));
        }
        $messages = app('mailer')->getSymfonyTransport()->messages();
        self::assertCount(count($templates->keys()), $messages);
        foreach ($messages as $sent) {
            $message = $sent->getOriginalMessage();
            self::assertSame('PNB Premium Club', $message->getFrom()[0]->getName());
            self::assertDoesNotMatchRegularExpression(self::OLD_WORDS, $message->getSubject() . "\n" . $message->getTextBody());
        }
    }
}
