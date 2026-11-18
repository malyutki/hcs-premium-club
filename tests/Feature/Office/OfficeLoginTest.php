<?php

declare(strict_types=1);

namespace Tests\Feature\Office;

use App\Modules\Office\Application\OfficeLogin;
use App\Modules\Office\Domain\OfficeLoginCode;
use App\Modules\SharedKernel\Domain\AuditLogEntry;
use App\Modules\SharedKernel\Infrastructure\Mail\TemplateMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Office\Concerns\BrowsesOffice;
use Tests\TestCase;

final class OfficeLoginTest extends TestCase
{
    use BrowsesOffice;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_guest_sees_the_office_login_with_private_headers(): void
    {
        $response = $this->office('GET', '/biuro')->assertOk();

        $response->assertSee('Zaloguj się do Biura HCDS')
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertDontSee('remember', false);
        $response->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $response->assertHeader('X-Frame-Options', 'DENY');
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_guest_and_partner_cannot_reach_office_screens(): void
    {
        foreach (['/biuro/profile', '/biuro/kody', '/biuro/zadania', '/biuro/partnerzy', '/biuro/lista-akademii', '/biuro/szablony', '/biuro/ustawienia', '/biuro/dziennik', '/biuro/dokumenty'] as $path) {
            $this->office('GET', $path)->assertRedirect('/biuro');
        }

        $partner = $this->makePartner();
        $this->login($partner, 'p')->assertRedirect('/panel');
        $this->visit('GET', '/panel', [], 'p')->assertOk()->assertSee('Panel Partnera');
        $this->visit('GET', '/biuro/profile', [], 'p')->assertRedirect('/biuro');
        $this->visit('GET', '/biuro', [], 'p')->assertOk()->assertSee('Zaloguj się do Biura HCDS');
        $this->visit('POST', '/biuro/partnerzy/' . $partner->id . '/zatwierdz', [], 'p')->assertRedirect('/biuro');
        self::assertNull($partner->fresh()->identifier);
    }

    public function test_password_alone_does_not_open_the_office(): void
    {
        $user = $this->makeOfficeUser();
        $this->office('GET', '/biuro');
        $before = $this->app['session']->driver()->getId();

        $this->officePassword($user)->assertRedirect('/biuro')->assertSessionHas('biuro_status');
        self::assertNotSame($before, $this->app['session']->driver()->getId(), 'sesja regenerowana po haśle');

        $this->office('GET', '/biuro')->assertOk()->assertSee('Wpisz kod z e-maila')->assertSee($user->email);
        $this->office('GET', '/biuro/profile')->assertRedirect('/biuro');
    }

    public function test_code_is_sent_synchronously_and_stored_only_as_hmac(): void
    {
        $user = $this->makeOfficeUser();
        $this->officePassword($user);

        Mail::assertSent(TemplateMail::class, static fn (TemplateMail $m): bool => $m->templateKey === 'biuro_kod_logowania' && $m->hasTo($user->email));
        Mail::assertNotQueued(TemplateMail::class);
        $code = $this->lastSentCode($user);
        self::assertMatchesRegularExpression('/^\d{6}$/', (string) $code);

        $row = OfficeLoginCode::query()->sole();
        self::assertNotSame($code, $row->code_hmac);
        self::assertSame(hash_hmac('sha256', $user->id . '|' . $code, base64_decode(substr((string) config('app.key'), 7))), $row->code_hmac);
        self::assertEqualsWithDelta(now()->addMinutes(10)->getTimestamp(), $row->expires_at->getTimestamp(), 2);
    }

    public function test_correct_code_logs_in_regenerates_the_session_and_is_single_use(): void
    {
        $user = $this->makeOfficeUser(['name' => 'Ewa Biuro']);
        $this->officePassword($user);
        $code = (string) $this->lastSentCode($user);
        $afterPassword = $this->app['session']->driver()->getId();

        $this->officeCode($code)->assertRedirect('/biuro');
        self::assertNotSame($afterPassword, $this->app['session']->driver()->getId(), 'sesja regenerowana po kodzie');
        $this->office('GET', '/biuro')->assertOk()->assertSee('Dzień dobry, Ewa Biuro.');
        $this->office('GET', '/biuro/profile')->assertOk();
        self::assertNotNull(OfficeLoginCode::query()->sole()->used_at);
        self::assertTrue(AuditLogEntry::query()->where('action', 'office.logged_in')->where('actor_id', $user->id)->exists());

        // Ten sam kod w drugiej przeglądarce po poprawnym haśle już nie działa.
        $this->officePassword($user, 'c');
        $this->officeCode($code, 'c')->assertRedirect('/biuro')->assertSessionHasErrors('kod', null, 'kod');
        $this->visit('GET', '/biuro/profile', [], 'c', ip: '198.51.100.20')->assertRedirect('/biuro');
    }

    public function test_expired_code_is_rejected(): void
    {
        $user = $this->makeOfficeUser();
        $this->officePassword($user);
        $code = (string) $this->lastSentCode($user);

        $this->travel(9)->minutes();
        $this->travel(61)->seconds();
        $this->officeCode($code)->assertRedirect('/biuro');
        $this->office('GET', '/biuro/profile')->assertRedirect('/biuro');
    }

    public function test_code_from_another_account_does_not_work(): void
    {
        $anna = $this->makeOfficeUser();
        $ewa = $this->makeOfficeUser();
        $this->officePassword($anna, 'x');
        $annaCode = (string) $this->lastSentCode($anna);
        $this->officePassword($ewa);

        $this->officeCode($annaCode)->assertSessionHasErrors('kod', null, 'kod');
        $this->office('GET', '/biuro/profile')->assertRedirect('/biuro');
    }

    public function test_at_most_three_codes_per_fifteen_minutes(): void
    {
        $user = $this->makeOfficeUser();

        $this->officePassword($user);
        $this->office('POST', '/biuro/kod/wyslij')->assertSessionHas('biuro_status');
        $this->office('POST', '/biuro/kod/wyslij')->assertSessionHas('biuro_status');
        $this->office('POST', '/biuro/kod/wyslij')->assertSessionHas('biuro_error', 'W ciągu 15 minut wysłaliśmy już 3 kody. Użyj ostatniego kodu albo odczekaj.');
        $this->officePassword($user, 'c')->assertSessionHas('biuro_error');

        self::assertSame(3, OfficeLoginCode::query()->count());
        Mail::assertSentCount(3);

        // Ostatni z trzech kodów nadal działa.
        $this->officeCode((string) $this->lastSentCode($user))->assertRedirect('/biuro');
        $this->office('GET', '/biuro/profile')->assertOk();

        $this->travel(16)->minutes();
        $this->officePassword($user, 'd')->assertSessionHas('biuro_status');
        self::assertSame(4, OfficeLoginCode::query()->count());
    }

    public function test_ten_failures_across_requests_lock_the_account_for_fifteen_minutes(): void
    {
        $user = $this->makeOfficeUser();

        for ($i = 1; $i <= 5; $i++) {
            $this->officePassword($user, 'b', 'zle-haslo-' . $i)->assertSessionHasErrors(['email' => 'Nieprawidłowy e-mail lub hasło.'], null, 'logowanie');
        }
        $this->officePassword($user);
        for ($i = 1; $i <= 4; $i++) {
            $this->officeCode('000000')->assertSessionHasErrors('kod', null, 'kod');
        }
        // Dziesiąty błąd (łącznie hasło i kod) blokuje konto.
        $this->officeCode('000001')->assertSessionHasErrors(['email' => 'Konto jest zablokowane na 15 minut po 10 nieudanych próbach logowania.'], null, 'logowanie');

        self::assertTrue($user->fresh()->isLocked());
        self::assertSame(10, AuditLogEntry::query()->where('action', 'office.login_failed')->count());
        self::assertTrue(AuditLogEntry::query()->where('action', 'office.login_locked')->exists());

        // Poprawne hasło i ważny kod nie pomagają w czasie blokady.
        $sentBefore = Mail::sent(TemplateMail::class)->count();
        $this->officePassword($user, 'c')->assertSessionHasErrors(['email' => 'Konto jest zablokowane na 15 minut po 10 nieudanych próbach logowania.'], null, 'logowanie');
        self::assertSame($sentBefore, Mail::sent(TemplateMail::class)->count());

        $this->travel(16)->minutes();
        $this->loginOffice($user, 'd');
        $this->visit('GET', '/biuro/profile', [], 'd', ip: '198.51.100.20')->assertOk();
        self::assertSame(0, $user->fresh()->failed_attempts);
    }

    public function test_failed_attempts_with_an_unknown_address_go_to_the_audit_log(): void
    {
        $this->office('POST', '/biuro/logowanie', ['email' => 'nikt@example.com', 'password' => 'cokolwiek-123'])
            ->assertSessionHasErrors(['email' => 'Nieprawidłowy e-mail lub hasło.'], null, 'logowanie');

        $entry = AuditLogEntry::query()->where('action', 'office.login_failed')->sole();
        self::assertSame('system', $entry->actor_type);
        self::assertNull($entry->subject_id);
        self::assertSame('198.51.100.20', $entry->ip_address);
    }

    public function test_idle_for_thirty_minutes_logs_out(): void
    {
        $user = $this->makeOfficeUser();
        $this->loginOffice($user);

        $this->travel(29)->minutes();
        $this->office('GET', '/biuro/profile')->assertOk();
        $this->travel(29)->minutes();
        $this->office('GET', '/biuro/profile')->assertOk();

        $this->travel(31)->minutes();
        $this->office('GET', '/biuro/profile')->assertRedirect('/biuro')->assertSessionHas('biuro_error', 'Wylogowaliśmy Cię po 30 minutach bezczynności. Zaloguj się ponownie.');
        $this->office('GET', '/biuro/profile')->assertRedirect('/biuro');
        $this->office('GET', '/biuro')->assertSee('Zaloguj się do Biura HCDS');
        self::assertSame(60, config('session.lifetime'));
    }

    public function test_logout_ends_the_office_session(): void
    {
        $user = $this->makeOfficeUser();
        $this->loginOffice($user);

        $this->office('POST', '/biuro/wyloguj')->assertRedirect('/biuro');
        $this->office('GET', '/biuro/profile')->assertRedirect('/biuro');
        self::assertTrue(AuditLogEntry::query()->where('action', 'office.logged_out')->exists());
    }

    public function test_code_step_expires_ten_minutes_after_the_password(): void
    {
        $user = $this->makeOfficeUser();
        $this->officePassword($user);

        $this->travel(11)->minutes();
        $this->office('GET', '/biuro')->assertSee('Zaloguj się do Biura HCDS');
        $this->officeCode('123456')->assertSessionHas('biuro_error', 'Minęło 10 minut od wpisania hasła. Zaloguj się ponownie.');
    }

    public function test_hmac_uses_the_application_key(): void
    {
        $key = base64_decode(substr((string) config('app.key'), 7));

        self::assertSame(hash_hmac('sha256', '5|123456', $key), OfficeLogin::hmac(5, '123456'));
        self::assertNotSame(OfficeLogin::hmac(5, '123456'), OfficeLogin::hmac(6, '123456'));
    }
}
