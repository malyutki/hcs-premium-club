<?php

declare(strict_types=1);

namespace Tests\Feature\Office;

use App\Modules\SharedKernel\Domain\AuditLogEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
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

        $response->assertSee('Zaloguj się do Biura PNB Premium Club')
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
        $this->visit('GET', '/biuro', [], 'p')->assertOk()->assertSee('Zaloguj się do Biura PNB Premium Club');
        $this->visit('POST', '/biuro/partnerzy/' . $partner->id . '/zatwierdz', [], 'p')->assertRedirect('/biuro');
        self::assertNull($partner->fresh()->identifier);
    }

    public function test_email_and_password_open_the_office_without_a_code(): void
    {
        $user = $this->makeOfficeUser(['name' => 'Ewa Biuro']);
        $this->office('GET', '/biuro')->assertDontSee('kod', false);
        $before = $this->app['session']->driver()->getId();

        $this->officePassword($user)->assertRedirect('/biuro')->assertSessionHasNoErrors();
        self::assertNotSame($before, $this->app['session']->driver()->getId(), 'sesja regenerowana po zalogowaniu');

        $this->office('GET', '/biuro')->assertOk()->assertSee('Dzień dobry, Ewa Biuro.');
        $this->office('GET', '/biuro/profile')->assertOk();
        Mail::assertNothingOutgoing();
        self::assertTrue(AuditLogEntry::query()->where('action', 'office.logged_in')->where('actor_id', $user->id)->exists());
    }

    public function test_wrong_password_does_not_open_the_office(): void
    {
        $user = $this->makeOfficeUser();

        $this->officePassword($user, 'b', 'zle-haslo-1')->assertSessionHasErrors(['email' => 'Nieprawidłowy e-mail lub hasło.'], null, 'logowanie');
        $this->office('GET', '/biuro/profile')->assertRedirect('/biuro');
        self::assertSame(1, $user->fresh()->failed_attempts);
    }

    public function test_code_step_is_gone(): void
    {
        $this->office('POST', '/biuro/kod', ['kod' => '123456'])->assertNotFound();
        $this->office('POST', '/biuro/kod/wyslij')->assertNotFound();
        self::assertFalse(Schema::hasTable('office_login_codes'));
    }

    public function test_ten_failures_across_requests_lock_the_account_for_fifteen_minutes(): void
    {
        $user = $this->makeOfficeUser();

        for ($i = 1; $i <= 9; $i++) {
            $this->officePassword($user, 'b', 'zle-haslo-' . $i)->assertSessionHasErrors(['email' => 'Nieprawidłowy e-mail lub hasło.'], null, 'logowanie');
        }
        $this->officePassword($user, 'b', 'zle-haslo-10')->assertSessionHasErrors(['email' => 'Konto jest zablokowane na 15 minut po 10 nieudanych próbach logowania.'], null, 'logowanie');

        self::assertTrue($user->fresh()->isLocked());
        self::assertSame(10, AuditLogEntry::query()->where('action', 'office.login_failed')->count());
        self::assertTrue(AuditLogEntry::query()->where('action', 'office.login_locked')->exists());

        // Poprawne hasło nie pomaga w czasie blokady.
        $this->officePassword($user, 'c')->assertSessionHasErrors(['email' => 'Konto jest zablokowane na 15 minut po 10 nieudanych próbach logowania.'], null, 'logowanie');
        $this->visit('GET', '/biuro/profile', [], 'c', ip: '198.51.100.20')->assertRedirect('/biuro');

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
        $this->office('GET', '/biuro')->assertSee('Zaloguj się do Biura PNB Premium Club');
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
}
