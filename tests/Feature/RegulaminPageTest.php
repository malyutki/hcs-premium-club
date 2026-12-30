<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Modules\SharedKernel\Application\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

// /regulamin: widoczna wersja z ustawienia regulamin_version, poza treścią regulaminu (plik 03; plan etapu B, 5.9). Strona bez sesji.
final class RegulaminPageTest extends TestCase
{
    use RefreshDatabase;

    private static function assertNoCookies(TestResponse $response): void
    {
        self::assertSame([], $response->headers->getCookies());
        self::assertSame([], $response->headers->all('set-cookie'));
    }

    public function test_page_shows_the_default_version_line_after_the_title_without_cookies(): void
    {
        $response = $this->get('/regulamin')->assertOk();
        $html = (string) $response->getContent();

        self::assertSame(1, substr_count($html, 'Wersja 4 z 01.12.2026'));
        self::assertMatchesRegularExpression('#\(HCDS\) 2026</h1>\s*<p class="hc-small hc-legal-version">Wersja 4 z 01\.12\.2026</p>\s*<h2 class="hc-h3">§1\. Cel i Misja Programu</h2>#u', $html);
        // Z34: zdanie o nowej nazwie stoi nad tytułem regulaminu.
        self::assertMatchesRegularExpression('#<p class="hc-small hc-legal-note">Program działa teraz pod nazwą PNB Premium Club \(wcześniej HCDS\)\.[^<]+</p>\s*<h1#u', $html);
        self::assertNoCookies($response);
    }

    public function test_version_comes_from_the_office_setting(): void
    {
        app(Settings::class)->set('regulamin_version', '5 z 15.01.2027');
        $this->app->forgetScopedInstances();

        $response = $this->get('/regulamin')->assertOk()->assertSee('Wersja 5 z 15.01.2027')->assertDontSee('Wersja 4 z 01.12.2026');
        self::assertNoCookies($response);
    }

    public function test_page_still_works_with_the_default_when_the_settings_table_is_missing(): void
    {
        Schema::drop('settings');

        $response = $this->get('/regulamin')->assertOk()->assertSee('Wersja 4 z 01.12.2026');
        self::assertNoCookies($response);
    }
}
