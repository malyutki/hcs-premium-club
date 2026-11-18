<?php

declare(strict_types=1);

namespace Tests\Feature\Partners;

use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Domain\ProfileStatus;
use App\Modules\SharedKernel\Application\EmailTemplates;
use App\Modules\SharedKernel\Domain\AuditLogEntry;
use App\Modules\SharedKernel\Infrastructure\Mail\TemplateMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['hcds.settings.biuro_email' => 'biuro@example.com']);
    }

    /** @param array<string, mixed> $overrides */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'imie_nazwisko' => 'Anna Nowak',
            'email' => 'Anna.Nowak@Example.com ',
            'haslo' => 'bezpieczne-haslo',
            'zawod' => 'dietetyk kliniczny',
            'profil_url' => 'https://instagram.com/annanowak',
            'telefon' => '',
            'zgoda_regulamin' => 'on',
            'oswiadczenie_apz' => 'on',
            'zgoda_dane' => 'on',
            'firma' => '',
        ], $overrides);
    }

    private function origin(): string
    {
        $url = parse_url((string) config('app.url'));

        return $url['scheme'] . '://' . $url['host'] . (isset($url['port']) ? ':' . $url['port'] : '');
    }

    /** @param array<string, mixed> $payload */
    private function register(array $payload, string $ip = '203.0.113.10'): TestResponse
    {
        return $this->withHeaders(['Origin' => $this->origin()])
            ->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/rejestracja', $payload);
    }

    public function test_t1_registration_without_newsletter_creates_registered_partner_without_code(): void
    {
        $this->register($this->payload())->assertOk()->assertExactJson(['ok' => true]);

        $partner = Partner::query()->sole();
        self::assertSame('anna.nowak@example.com', $partner->email);
        self::assertSame('Anna Nowak', $partner->imie_nazwisko);
        self::assertSame(Partner::LEVEL_REGISTERED, $partner->level);
        self::assertSame(ProfileStatus::Nowy, $partner->profile_status);
        self::assertSame(0, $partner->discountCodes()->count());
        self::assertNull($partner->identifier);
        self::assertNull($partner->newsletter_consent_at);
        self::assertNull($partner->email_verified_at);
        self::assertNull($partner->telefon);
        self::assertNotNull($partner->regulamin_accepted_at);
        self::assertNotNull($partner->apz_declared_at);
        self::assertNotNull($partner->data_consent_at);
        self::assertSame('3 z 07.10.2026', $partner->regulamin_version);
        self::assertSame((require resource_path('content/zgody.php'))['wersja'], $partner->consents_version);
        self::assertTrue(Hash::check('bezpieczne-haslo', $partner->password));
        self::assertTrue(AuditLogEntry::query()->where('action', 'partner.registered')->where('actor_type', 'partner')->where('actor_id', $partner->id)->exists());
    }

    public function test_newsletter_consent_is_stored_only_when_checked(): void
    {
        $this->register($this->payload(['newsletter' => 'on', 'telefon' => '+48 600 100 200']))->assertOk();

        $partner = Partner::query()->sole();
        self::assertNotNull($partner->newsletter_consent_at);
        self::assertSame('+48 600 100 200', $partner->telefon);
    }

    public function test_new_account_queues_address_confirmation_and_office_notice(): void
    {
        $this->register($this->payload())->assertOk();

        Mail::assertQueued(TemplateMail::class, 2);
        Mail::assertQueued(TemplateMail::class, function (TemplateMail $mail): bool {
            $link = (string) $mail->values['link'];

            return $mail->templateKey === 'potwierdz_adres'
                && $mail->hasTo('anna.nowak@example.com')
                && str_starts_with($link, rtrim((string) config('app.url'), '/') . '/panel/weryfikacja/')
                && str_contains($link, 'signature=') && str_contains($link, 'expires=');
        });
        Mail::assertQueued(TemplateMail::class, static fn (TemplateMail $mail): bool => $mail->templateKey === 'biuro_nowy_profil' && $mail->hasTo('biuro@example.com'));
    }

    public function test_confirmation_link_ignores_the_request_host(): void
    {
        $this->withHeaders(['Origin' => $this->origin(), 'Host' => 'evil.example'])->postJson('/api/rejestracja', $this->payload());

        Mail::assertQueued(TemplateMail::class, static fn (TemplateMail $mail): bool => $mail->templateKey === 'potwierdz_adres'
            && str_starts_with((string) $mail->values['link'], rtrim((string) config('app.url'), '/') . '/')
            && ! str_contains((string) $mail->values['link'], 'evil.example'));
    }

    public function test_emails_render_from_templates_without_long_dashes(): void
    {
        $this->register($this->payload())->assertOk();
        $this->register($this->payload(['email' => 'anna.nowak@example.com']))->assertOk();

        $keys = [];
        Mail::assertQueued(TemplateMail::class, function (TemplateMail $mail) use (&$keys): bool {
            $keys[] = $mail->templateKey;
            $mail->assertSeeInText($mail->templateKey === 'biuro_nowy_profil' ? 'Imię i nazwisko: Anna Nowak' : 'Dzień dobry Anna Nowak,');
            $mail->assertSeeInText((string) $mail->values['link']);
            self::assertSame(app(EmailTemplates::class)->render($mail->templateKey, $mail->values)->subject, $mail->envelope()->subject);
            $mail->assertDontSeeInText("\u{2014}");
            $mail->assertDontSeeInText("\u{2013}");
            $mail->assertDontSeeInText('{');

            return true;
        });
        self::assertEqualsCanonicalizing(['potwierdz_adres', 'biuro_nowy_profil', 'masz_juz_konto'], $keys);
    }

    public function test_office_email_body_comes_from_the_template_and_has_no_long_dashes(): void
    {
        $this->register($this->payload())->assertOk();

        Mail::assertQueued(TemplateMail::class, function (TemplateMail $mail): bool {
            if ($mail->templateKey !== 'biuro_nowy_profil') {
                return false;
            }
            $mail->assertSeeInText('Nowy profil Partnera czeka na weryfikację.');
            $mail->assertSeeInText('Imię i nazwisko: Anna Nowak');
            $mail->assertDontSeeInText("\u{2014}");
            $mail->assertDontSeeInText("\u{2013}");
            self::assertSame('Nowy profil Partnera do weryfikacji', $mail->envelope()->subject);

            return true;
        });
    }

    public function test_office_edits_of_a_template_apply_to_the_queued_email(): void
    {
        app(EmailTemplates::class)->save('potwierdz_adres', 'Temat od Biura', "Witaj {imie}, kliknij: {link}");
        $this->register($this->payload())->assertOk();

        Mail::assertQueued(TemplateMail::class, function (TemplateMail $mail): bool {
            if ($mail->templateKey !== 'potwierdz_adres') {
                return false;
            }
            $mail->assertSeeInText('Witaj Anna Nowak, kliknij: ' . $mail->values['link']);
            self::assertSame('Temat od Biura', $mail->envelope()->subject);

            return true;
        });
    }

    public function test_t2_each_missing_consent_or_declaration_blocks_the_form(): void
    {
        foreach (['zgoda_regulamin', 'oswiadczenie_apz', 'zgoda_dane'] as $field) {
            $payload = $this->payload(['email' => "{$field}@example.com"]);
            unset($payload[$field]);
            $this->register($payload)->assertStatus(422)->assertExactJson(['errors' => [$field => 'consent']]);
            $this->register($this->payload(['email' => "{$field}@example.com", $field => false]))->assertStatus(422)->assertExactJson(['errors' => [$field => 'consent']]);
        }

        self::assertSame(0, Partner::query()->count());
        Mail::assertNothingQueued();
    }

    public function test_validation_codes_follow_the_front_end_rules(): void
    {
        $this->register([])->assertStatus(422)->assertExactJson(['errors' => [
            'imie_nazwisko' => 'required',
            'email' => 'required',
            'haslo' => 'required',
            'zawod' => 'select',
            'profil_url' => 'required',
            'zgoda_regulamin' => 'consent',
            'oswiadczenie_apz' => 'consent',
            'zgoda_dane' => 'consent',
        ]]);

        $this->register($this->payload([
            'email' => 'anna@nowak',
            'haslo' => 'krotkie',
            'zawod' => 'lekarz',
            'profil_url' => 'ftp://instagram.com/anna',
        ]))->assertStatus(422)->assertExactJson(['errors' => ['email' => 'email', 'haslo' => 'password', 'zawod' => 'select', 'profil_url' => 'url']]);

        $this->register($this->payload(['email' => 'a1@example.com', 'profil_url' => 'https://localhost/anna']))->assertStatus(422)->assertExactJson(['errors' => ['profil_url' => 'url']]);
        // Za długie hasło ma własny kod, a nie "co najmniej 8 znaków".
        $this->register($this->payload(['email' => 'a2@example.com', 'haslo' => str_repeat('ż', 37)]))->assertStatus(422)->assertExactJson(['errors' => ['haslo' => 'password_max']]);
        $this->register($this->payload(['email' => 'a5@example.com', 'haslo' => str_repeat('a', 80)]))->assertStatus(422)->assertExactJson(['errors' => ['haslo' => 'password_max']]);
        $this->register($this->payload(['email' => 'a3@example.com', 'haslo' => '        ']))->assertStatus(422)->assertExactJson(['errors' => ['haslo' => 'required']]);
        $this->register($this->payload(['email' => 'a4@example.com', 'utm_source' => str_repeat('a', 201)]))->assertStatus(422)->assertJsonPath('errors.utm_source', 'required');

        self::assertSame(0, Partner::query()->count());
    }

    public function test_every_server_password_code_has_a_message_in_the_front_end(): void
    {
        $script = (string) file_get_contents(resource_path('js/app.js'));

        foreach (['required', 'email', 'password', 'password_max', 'select', 'url', 'consent'] as $code) {
            self::assertMatchesRegularExpression('/\\b' . $code . ": '[^']+'/", $script, "Brak komunikatu dla kodu {$code}");
            self::assertStringContainsString("'{$code}'", $script);
        }
        self::assertStringNotContainsString('co najmniej', $this->messageFor($script, 'password_max'));
    }

    public function test_landing_form_limits_lengths_the_server_also_enforces(): void
    {
        $html = $this->get('/rejestracja')->assertOk()->getContent();

        self::assertStringContainsString('id="rej-imie" name="imie_nazwisko" type="text" required maxlength="255"', $html);
        self::assertStringContainsString('id="rej-email" name="email" type="email" required maxlength="255"', $html);
        self::assertStringContainsString('id="rej-telefon" name="telefon" type="tel" maxlength="32"', $html);
        self::assertStringContainsString('name="profil_url" type="url" required maxlength="2048"', $html);
        self::assertStringContainsString('id="lista-email" name="email" type="email" required maxlength="255"', $this->get('/')->getContent());
    }

    public function test_honeypot_is_hidden_from_browser_autofill(): void
    {
        $css = (string) file_get_contents(resource_path('css/site.css'));

        self::assertMatchesRegularExpression('/\.hc-trap\{[^}]*visibility:hidden/', $css);
        self::assertStringContainsString('<input name="firma" type="text" tabindex="-1" autocomplete="off">', $this->get('/rejestracja')->getContent());
    }

    private function messageFor(string $script, string $code): string
    {
        preg_match('/\b' . $code . ": '([^']+)'/", $script, $m);

        return $m[1] ?? '';
    }

    public function test_password_keeps_spaces_and_accepts_72_bytes(): void
    {
        $this->register($this->payload(['haslo' => ' ' . str_repeat('ż', 35) . ' ']))->assertOk();

        self::assertTrue(Hash::check(' ' . str_repeat('ż', 35) . ' ', Partner::query()->sole()->password));
    }

    public function test_professions_match_the_form_options(): void
    {
        $html = $this->get('/rejestracja')->getContent();
        preg_match_all('/<option value="([^"]+)">/', explode('</select>', explode('id="rej-zawod"', $html)[1])[0], $options);

        self::assertSame(Partner::PROFESSIONS, $options[1]);
    }

    public function test_t25_utm_parameters_are_stored_with_the_account(): void
    {
        $this->register($this->payload([
            'utm_source' => 'facebook',
            'utm_medium' => 'cpc',
            'utm_campaign' => 'jesien-2026',
            'utm_content' => 'wideo-1',
        ]))->assertOk();

        $partner = Partner::query()->sole();
        self::assertSame(['facebook', 'cpc', 'jesien-2026', 'wideo-1'], [$partner->utm_source, $partner->utm_medium, $partner->utm_campaign, $partner->utm_content]);
    }

    public function test_existing_email_gets_the_same_answer_without_a_second_account_and_a_throttled_notice(): void
    {
        $this->register($this->payload())->assertOk();
        $first = Partner::query()->sole();
        Mail::fake();

        $this->register($this->payload(['email' => ' ANNA.nowak@example.com', 'imie_nazwisko' => 'Ktoś Inny', 'haslo' => 'inne-haslo-123']))->assertOk()->assertExactJson(['ok' => true]);
        $this->travel(1)->minutes();
        $this->register($this->payload(['email' => 'anna.nowak@example.com']))->assertOk()->assertExactJson(['ok' => true]);

        self::assertSame(1, Partner::query()->count());
        self::assertTrue(Hash::check('bezpieczne-haslo', $first->fresh()->password));
        self::assertSame('Anna Nowak', $first->fresh()->imie_nazwisko);
        Mail::assertQueued(TemplateMail::class, 1);
        Mail::assertQueued(TemplateMail::class, static fn (TemplateMail $mail): bool => $mail->templateKey === 'masz_juz_konto' && $mail->hasTo('anna.nowak@example.com') && $mail->values['imie'] === 'Anna Nowak');
    }

    public function test_existing_account_notice_is_limited_to_one_per_15_minutes_and_three_per_day(): void
    {
        $this->register($this->payload())->assertOk();
        Mail::fake();
        $this->travel(61)->minutes();

        $this->register($this->payload())->assertOk(); // e-mail 1
        $this->travel(1)->minutes();
        $this->register($this->payload())->assertOk(); // w ciągu 15 minut: bez e-maila
        $this->travel(15)->minutes();
        $this->register($this->payload())->assertOk(); // e-mail 2
        $this->travel(61)->minutes();
        $this->register($this->payload())->assertOk(); // e-mail 3
        $this->travel(16)->minutes();
        $this->register($this->payload())->assertOk(); // trzy na dobę: bez e-maila

        Mail::assertQueued(TemplateMail::class, 3);
    }

    public function test_honeypot_answers_success_and_stores_nothing(): void
    {
        $this->register($this->payload(['firma' => 'Spam sp. z o.o.']))->assertOk()->assertExactJson(['ok' => true]);

        self::assertSame(0, Partner::query()->count());
        Mail::assertNothingQueued();
    }

    public function test_wrong_or_missing_origin_is_rejected(): void
    {
        $this->withHeaders(['Origin' => 'https://evil.example'])->postJson('/api/rejestracja', $this->payload())->assertForbidden();
        $this->withHeaders(['Origin' => $this->origin() . '.evil.example'])->postJson('/api/rejestracja', $this->payload())->assertForbidden();
        $this->withHeaders(['Origin' => 'null'])->postJson('/api/rejestracja', $this->payload())->assertForbidden();
        $this->flushHeaders()->postJson('/api/rejestracja', $this->payload())->assertForbidden();

        self::assertSame(0, Partner::query()->count());
    }

    public function test_non_json_body_is_rejected(): void
    {
        $this->withHeaders(['Origin' => $this->origin()])->post('/api/rejestracja', $this->payload())->assertStatus(415);
        $this->withHeaders(['Origin' => $this->origin()])->call('POST', '/api/rejestracja', [], [], [], ['CONTENT_TYPE' => 'text/plain', 'HTTP_ORIGIN' => $this->origin()], json_encode($this->payload()))->assertStatus(415);

        self::assertSame(0, Partner::query()->count());
    }

    public function test_rate_limit_per_ip_is_20_per_hour_and_ipv6_counts_per_64(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            $this->register($this->payload(['email' => "osoba{$i}@example.com"]), '2001:db8:1:2::' . dechex($i))->assertOk();
        }
        $this->register($this->payload(['email' => 'osoba21@example.com']), '2001:db8:1:2:ffff::1')->assertStatus(429);
        $this->register($this->payload(['email' => 'osoba22@example.com']), '2001:db8:1:3::1')->assertOk();
        $this->register($this->payload(['email' => 'osoba23@example.com']), '198.51.100.7')->assertOk();

        $this->travel(61)->minutes();
        $this->register($this->payload(['email' => 'osoba24@example.com']), '2001:db8:1:2::1')->assertOk();
        self::assertSame(23, Partner::query()->count());
    }

    public function test_rate_limit_per_email_is_3_per_hour_across_addresses(): void
    {
        $this->register($this->payload(['haslo' => 'x']), '198.51.100.1')->assertStatus(422);
        $this->register($this->payload(['haslo' => 'y']), '198.51.100.2')->assertStatus(422);
        $this->register($this->payload(), '198.51.100.3')->assertOk();
        $this->register($this->payload(['email' => 'ANNA.NOWAK@example.com']), '198.51.100.4')->assertStatus(429)->assertHeader('Retry-After');
        $this->register($this->payload(['email' => 'ktos@example.com']), '198.51.100.4')->assertOk();
    }

    public function test_endpoint_sets_no_cookies(): void
    {
        $responses = [
            $this->register($this->payload())->assertOk(),
            $this->register($this->payload(['email' => 'x']))->assertStatus(422),
            $this->flushHeaders()->postJson('/api/rejestracja', [])->assertForbidden(),
        ];

        foreach ($responses as $response) {
            $response->assertHeaderMissing('Set-Cookie');
            self::assertSame([], $response->headers->getCookies());
        }
    }

    public function test_form_posts_to_the_endpoint_by_default(): void
    {
        $this->get('/rejestracja')->assertSee('data-endpoint="/api/rejestracja"', false);
    }

    public function test_consent_texts_come_from_the_content_file(): void
    {
        $zgody = require resource_path('content/zgody.php');
        $html = $this->get('/rejestracja')->getContent();

        self::assertSame(1, $zgody['wersja']);
        self::assertStringContainsString('<span>Akceptuję <a href="/regulamin" target="_blank" rel="noopener">regulamin programu</a>. (wymagane)</span>', $html);
        foreach (['oswiadczenie_apz', 'zgoda_dane', 'newsletter'] as $key) {
            self::assertStringContainsString('<span>' . e($zgody['teksty'][$key]) . '</span>', $html);
        }
    }
}
