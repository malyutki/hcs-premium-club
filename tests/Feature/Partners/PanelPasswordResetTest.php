<?php

declare(strict_types=1);

namespace Tests\Feature\Partners;

use App\Modules\Partners\Domain\Partner;
use App\Modules\SharedKernel\Domain\AuditLogEntry;
use App\Modules\SharedKernel\Infrastructure\Mail\TemplateMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Partners\Concerns\BrowsesPanel;
use Tests\TestCase;

final class PanelPasswordResetTest extends TestCase
{
    use BrowsesPanel;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function requestLink(Partner $partner, string $browser = 'b'): string
    {
        $this->visit('POST', '/panel/haslo', ['email' => $partner->email], $browser)->assertRedirect('/panel/haslo');

        $link = null;
        Mail::assertQueued(TemplateMail::class, function (TemplateMail $mail) use (&$link): bool {
            if ($mail->templateKey === 'odzyskiwanie_hasla') {
                $link = (string) $mail->values['link'];
            }

            return true;
        });
        self::assertNotNull($link);
        self::assertStringStartsWith(rtrim((string) config('app.url'), '/') . '/panel/haslo/', $link);

        return substr($link, strlen(rtrim((string) config('app.url'), '/')));
    }

    /** @return array{token: string, email: string} */
    private static function parts(string $path): array
    {
        preg_match('#^/panel/haslo/([^?]+)\?email=(.+)$#', $path, $m);

        return ['token' => rawurldecode($m[1]), 'email' => rawurldecode($m[2])];
    }

    public function test_known_and_unknown_addresses_get_the_same_answer(): void
    {
        $partner = $this->makePartner();

        $this->visit('POST', '/panel/haslo', ['email' => $partner->email])->assertRedirect('/panel/haslo');
        $known = $this->visit('GET', '/panel/haslo')->assertOk()->assertSee('Jeśli konto z tym adresem istnieje')->getContent();

        $this->visit('POST', '/panel/haslo', ['email' => 'nikt@example.com'], 'b')->assertRedirect('/panel/haslo');
        $unknown = $this->visit('GET', '/panel/haslo', browser: 'b')->assertOk()->getContent();

        self::assertSame(
            preg_replace('/name="_token" value="[^"]+"/', '', (string) $known),
            preg_replace('/name="_token" value="[^"]+"/', '', (string) $unknown),
        );
        Mail::assertQueued(TemplateMail::class, 1);
        Mail::assertQueued(TemplateMail::class, fn (TemplateMail $mail): bool => $mail->templateKey === 'odzyskiwanie_hasla' && $mail->hasTo($partner->email));
    }

    public function test_reset_link_comes_from_app_url_even_with_another_host(): void
    {
        $partner = $this->makePartner();

        $this->call('POST', 'http://atak.example/panel/haslo', ['email' => $partner->email]);

        Mail::assertQueued(TemplateMail::class, fn (TemplateMail $mail): bool => str_starts_with((string) $mail->values['link'], rtrim((string) config('app.url'), '/') . '/panel/haslo/'));
    }

    public function test_reset_logs_out_other_sessions_and_logs_in_fresh(): void
    {
        $partner = $this->makePartner();
        $this->login($partner, 'a')->assertRedirect('/panel');
        $this->visit('GET', '/panel', browser: 'a')->assertSee('Mój kod zniżkowy');

        $path = $this->requestLink($partner, 'b');
        $this->visit('GET', $path, browser: 'b')->assertOk()->assertSee('name="password"', false)->assertSee('Zapisz nowe hasło');
        $this->visit('POST', '/panel/haslo/nowe', [...self::parts($path), 'password' => 'nowe-haslo-123'], 'b')->assertRedirect('/panel');
        $this->visit('GET', '/panel', browser: 'b')->assertSee('Nowe hasło zapisane.')->assertSee('Mój kod zniżkowy');

        // Sesja sprzed zmiany hasła wygasła.
        $this->visit('GET', '/panel/ustawienia', browser: 'a')->assertRedirect('/panel');
        $this->visit('GET', '/panel', browser: 'a')->assertSee('Zaloguj się do Panelu Partnera')->assertDontSee('Mój kod zniżkowy');

        self::assertTrue(Hash::check('nowe-haslo-123', (string) $partner->fresh()->password));
        $this->login($partner, 'c')->assertRedirect('/panel');
        $this->visit('GET', '/panel', browser: 'c')->assertSee('Nieprawidłowy e-mail lub hasło.');
        $this->login($partner, 'd', 'nowe-haslo-123');
        $this->visit('GET', '/panel', browser: 'd')->assertSee('Mój kod zniżkowy');
        self::assertTrue(AuditLogEntry::query()->where('action', 'partner.password_reset')->exists());
    }

    public function test_link_works_only_once(): void
    {
        $partner = $this->makePartner();
        $path = $this->requestLink($partner);

        $this->visit('POST', '/panel/haslo/nowe', [...self::parts($path), 'password' => 'nowe-haslo-123'], 'b')->assertRedirect('/panel');
        $this->visit('POST', '/panel/haslo/nowe', [...self::parts($path), 'password' => 'inne-haslo-456'], 'c')->assertRedirect('/panel/haslo');
        $this->visit('GET', '/panel/haslo', browser: 'c')->assertSee('Link do ustawienia hasła wygasł albo został już użyty.');
        $this->visit('GET', $path, browser: 'c')->assertOk()->assertSee('Link do ustawienia hasła wygasł albo został już użyty.')->assertDontSee('name="password"', false);

        self::assertTrue(Hash::check('nowe-haslo-123', (string) $partner->fresh()->password));
    }

    public function test_link_expires_after_sixty_minutes(): void
    {
        $partner = $this->makePartner();
        $path = $this->requestLink($partner);

        $this->travel(61)->minutes();
        $this->visit('GET', $path, browser: 'b')->assertSee('Link do ustawienia hasła wygasł albo został już użyty.');
        $this->visit('POST', '/panel/haslo/nowe', [...self::parts($path), 'password' => 'nowe-haslo-123'], 'b')->assertRedirect('/panel/haslo');

        self::assertTrue(Hash::check(self::PASSWORD, (string) $partner->fresh()->password));
    }

    public function test_new_password_follows_the_registration_rules(): void
    {
        $partner = $this->makePartner();
        $path = $this->requestLink($partner);

        $this->visit('POST', '/panel/haslo/nowe', [...self::parts($path), 'password' => 'krotkie'], 'b')->assertRedirect($path);
        $this->visit('GET', $path, browser: 'b')->assertSee('Hasło ma mieć co najmniej 8 znaków.')->assertSee('aria-describedby="nowe-haslo-podpowiedz nowe-haslo-blad"', false);

        $this->visit('POST', '/panel/haslo/nowe', [...self::parts($path), 'password' => str_repeat('ą', 37)], 'b')->assertRedirect($path);
        $this->visit('GET', $path, browser: 'b')->assertSee('Hasło może mieć najwyżej 72 znaki');

        self::assertTrue(Hash::check(self::PASSWORD, (string) $partner->fresh()->password));
    }

    public function test_request_form_is_limited_per_ip(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->visit('POST', '/panel/haslo', ['email' => "nikt{$i}@example.com"]);
        }
        $this->visit('POST', '/panel/haslo', ['email' => 'kolejny@example.com']);

        $this->visit('GET', '/panel/haslo')->assertSee('Za dużo prób.');
    }
}
