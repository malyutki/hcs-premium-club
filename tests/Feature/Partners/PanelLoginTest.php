<?php

declare(strict_types=1);

namespace Tests\Feature\Partners;

use App\Modules\SharedKernel\Domain\AuditLogEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Partners\Concerns\BrowsesPanel;
use Tests\TestCase;

final class PanelLoginTest extends TestCase
{
    use BrowsesPanel;
    use RefreshDatabase;

    public function test_guest_sees_the_login_form_with_private_headers_and_a_session_cookie(): void
    {
        $response = $this->visit('GET', '/panel')->assertOk();

        $response->assertSee('Zaloguj się do Panelu Partnera')
            ->assertSee('name="email"', false)
            ->assertSee('name="password"', false)
            ->assertSee('<a class="hc-link" href="/panel/haslo">Nie pamiętasz hasła?</a>', false)
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertDontSee('data-consent', false)
            ->assertDontSee('remember', false);
        $response->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $response->assertHeader('X-Frame-Options', 'DENY');
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));

        $cookie = collect($response->headers->getCookies())->firstWhere(fn ($c) => $c->getName() === config('session.cookie'));
        self::assertNotNull($cookie);
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame('lax', $cookie->getSameSite());
        self::assertSame('/', $cookie->getPath());
        self::assertNull($cookie->getDomain());
    }

    public function test_landing_pages_set_no_cookies(): void
    {
        foreach (['/', '/rejestracja', '/regulamin'] as $path) {
            $response = $this->get($path)->assertOk();
            self::assertSame([], $response->headers->getCookies(), $path);
            $response->assertHeaderMissing('Set-Cookie');
        }
    }

    public function test_robots_txt_blocks_the_panel_and_the_office(): void
    {
        $robots = (string) file_get_contents(public_path('robots.txt'));

        self::assertStringContainsString("Disallow: /panel\n", $robots);
        self::assertStringContainsString("Disallow: /biuro\n", $robots);
    }

    public function test_session_lifetime_is_sixty_minutes_without_remember_me(): void
    {
        self::assertSame(60, config('session.lifetime'));
        self::assertFalse((bool) config('session.expire_on_close'));
        self::assertSame('', (new \App\Modules\Partners\Domain\Partner())->getRememberTokenName());
    }

    public function test_correct_login_regenerates_the_session_and_opens_the_dashboard(): void
    {
        $partner = $this->makePartner(['imie_nazwisko' => 'Anna Nowak']);
        $this->visit('GET', '/panel');
        $before = $this->app['session']->driver()->getId();

        $this->login($partner, 'a', self::PASSWORD)->assertRedirect('/panel');
        self::assertNotSame($before, $this->app['session']->driver()->getId());

        $this->visit('GET', '/panel')->assertOk()->assertSee('Dzień dobry, Anna Nowak.')->assertSee('Mój kod zniżkowy');
        self::assertTrue(AuditLogEntry::query()->where('action', 'partner.logged_in')->exists());
    }

    public function test_login_ignores_case_and_spaces_in_the_address(): void
    {
        $partner = $this->makePartner();

        $this->visit('POST', '/panel/logowanie', ['email' => '  ' . strtoupper($partner->email) . ' ', 'password' => self::PASSWORD])->assertRedirect('/panel');
        $this->visit('GET', '/panel')->assertSee('Mój kod zniżkowy');
    }

    public function test_wrong_password_and_unknown_address_get_the_same_generic_error(): void
    {
        $partner = $this->makePartner();

        $this->login($partner, 'a', 'zle-haslo-123')->assertRedirect('/panel');
        $wrongPassword = $this->visit('GET', '/panel')->assertSee('Nieprawidłowy e-mail lub hasło.')->assertSee('value="' . $partner->email . '"', false)->getContent();

        $this->visit('POST', '/panel/logowanie', ['email' => 'nikt@example.com', 'password' => 'zle-haslo-123'], 'b')->assertRedirect('/panel');
        $this->visit('GET', '/panel', browser: 'b')->assertSee('Nieprawidłowy e-mail lub hasło.');

        self::assertStringContainsString('aria-describedby="log-email-blad"', (string) $wrongPassword);
        self::assertStringContainsString('aria-invalid="true"', (string) $wrongPassword);
        $this->visit('GET', '/panel/ustawienia')->assertRedirect('/panel');
    }

    public function test_five_failures_per_address_and_ip_lock_for_fifteen_minutes_across_requests(): void
    {
        $partner = $this->makePartner();

        for ($i = 1; $i <= 4; $i++) {
            $this->login($partner, 'a', 'zle-haslo-' . $i);
            $this->visit('GET', '/panel')->assertSee('Nieprawidłowy e-mail lub hasło.');
        }
        $this->login($partner, 'a', 'zle-haslo-5');
        $this->visit('GET', '/panel')->assertSee('Za dużo nieudanych prób logowania.');

        // Poprawne hasło z tego samego IP nadal zablokowane.
        $this->login($partner);
        $this->visit('GET', '/panel')->assertSee('Za dużo nieudanych prób logowania.')->assertDontSee('Mój kod zniżkowy');

        // Inne IP: limit na sam adres (10) jeszcze nie minął.
        $this->login($partner, 'b', ip: '198.51.100.7')->assertRedirect('/panel');
        $this->visit('GET', '/panel', browser: 'b', ip: '198.51.100.7')->assertSee('Mój kod zniżkowy');

        $this->travel(15)->minutes();
        $this->travel(1)->seconds();
        $this->login($partner)->assertRedirect('/panel');
        $this->visit('GET', '/panel')->assertSee('Mój kod zniżkowy');
        self::assertTrue(AuditLogEntry::query()->where('action', 'partner.login_locked')->exists());
    }

    public function test_ten_failures_per_address_lock_it_from_every_ip(): void
    {
        $partner = $this->makePartner();

        for ($i = 1; $i <= 10; $i++) {
            $this->login($partner, 'a', 'zle-haslo-' . $i, ip: '198.51.100.' . $i);
        }

        $this->login($partner, 'b', ip: '192.0.2.200');
        $this->visit('GET', '/panel', browser: 'b', ip: '192.0.2.200')->assertSee('Za dużo nieudanych prób logowania.')->assertDontSee('Mój kod zniżkowy');
    }

    public function test_logout_ends_the_session(): void
    {
        $partner = $this->makePartner();
        $this->login($partner);
        $oldCookies = $this->jars['a'];

        $this->visit('POST', '/panel/wyloguj')->assertRedirect('/panel');
        $this->visit('GET', '/panel')->assertSee('Wylogowano z Panelu Partnera.')->assertSee('Zaloguj się do Panelu Partnera');

        // Stare ciasteczko sesji nie wraca do konta.
        $this->jars['stara'] = $oldCookies;
        $this->visit('GET', '/panel/ustawienia', browser: 'stara')->assertRedirect('/panel');
    }

    public function test_session_expires_after_sixty_minutes_of_inactivity(): void
    {
        $partner = $this->makePartner();
        $this->login($partner);

        $this->travel(59)->minutes();
        $this->visit('GET', '/panel/ustawienia')->assertOk();

        $this->travel(59)->minutes();
        $this->visit('GET', '/panel/ustawienia')->assertOk();

        $this->travel(61)->minutes();
        $this->visit('GET', '/panel/ustawienia')->assertRedirect('/panel');
        $this->visit('GET', '/panel')->assertSee('Zaloguj się do Panelu Partnera');
    }

    public function test_guest_cannot_open_any_panel_page(): void
    {
        foreach (['/panel/ustawienia', '/panel/rozliczenia'] as $path) {
            $this->visit('GET', $path)->assertRedirect('/panel');
        }
        foreach (['/panel/kod', '/panel/rozliczenia', '/panel/ustawienia/dane', '/panel/ustawienia/haslo', '/panel/ustawienia/newsletter', '/panel/ustawienia/usuniecie', '/panel/weryfikacja/wyslij', '/panel/wyloguj'] as $path) {
            $this->visit('POST', $path, ['kod' => 'ABCD'])->assertRedirect('/panel');
        }
        $this->visit('GET', '/panel/kod/sprawdz?kod=ABCD', headers: ['Accept' => 'application/json'])->assertUnauthorized();
    }

    public function test_production_redirects_http_to_https_using_the_app_url_host(): void
    {
        $this->app['env'] = 'production';
        config(['app.url' => 'https://premiumclub.pro-noo-biotics.com']);

        $this->get('http://inny.example/panel?x=1')->assertStatus(301)->assertRedirect('https://premiumclub.pro-noo-biotics.com/panel?x=1');
        $this->get('http://premiumclub.pro-noo-biotics.com/panel/haslo')->assertStatus(301)->assertRedirect('https://premiumclub.pro-noo-biotics.com/panel/haslo');
        $this->get('http://premiumclub.pro-noo-biotics.com/panel', ['X-Forwarded-Proto' => 'https'])->assertOk();
        // Landing bez przekierowania (Caddy i tunel decydują o nim osobno).
        $this->get('http://premiumclub.pro-noo-biotics.com/')->assertOk();
    }

    public function test_panel_pages_stay_on_http_outside_production(): void
    {
        $this->get('http://127.0.0.1/panel')->assertOk();
    }
}
