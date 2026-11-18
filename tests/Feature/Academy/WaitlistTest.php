<?php

declare(strict_types=1);

namespace Tests\Feature\Academy;

use App\Modules\Academy\Domain\AcademyWaitlistEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

final class WaitlistTest extends TestCase
{
    use RefreshDatabase;

    private function origin(): string
    {
        $url = parse_url((string) config('app.url'));

        return $url['scheme'] . '://' . $url['host'] . (isset($url['port']) ? ':' . $url['port'] : '');
    }

    /** @param array<string, mixed> $payload */
    private function join(array $payload, string $ip = '203.0.113.20'): TestResponse
    {
        return $this->withHeaders(['Origin' => $this->origin()])
            ->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/lista-akademii', $payload + ['firma' => '']);
    }

    public function test_entry_is_created_with_city_utm_and_text_version(): void
    {
        Mail::fake();

        $this->join(['email' => ' Ewa@Example.com', 'miasto' => 'Toruń / Bydgoszcz', 'utm_source' => 'instagram', 'utm_campaign' => 'akademia'])
            ->assertOk()->assertExactJson(['ok' => true]);

        $entry = AcademyWaitlistEntry::query()->sole();
        self::assertSame('ewa@example.com', $entry->email);
        self::assertSame('Toruń / Bydgoszcz', $entry->miasto);
        self::assertSame(['instagram', null, 'akademia', null], [$entry->utm_source, $entry->utm_medium, $entry->utm_campaign, $entry->utm_content]);
        self::assertSame((string) (require resource_path('content/akademia.php'))['administrator_wersja'], $entry->consent_text_version);
        Mail::assertNothingQueued();
    }

    public function test_city_is_optional(): void
    {
        $this->join(['email' => 'ewa@example.com', 'miasto' => ''])->assertOk();

        self::assertNull(AcademyWaitlistEntry::query()->sole()->miasto);
    }

    public function test_repeat_email_updates_city_utm_and_timestamp(): void
    {
        $this->join(['email' => 'ewa@example.com', 'miasto' => 'Poznań', 'utm_source' => 'facebook'])->assertOk();
        $created = AcademyWaitlistEntry::query()->sole();

        $this->travel(2)->hours();
        $this->join(['email' => 'EWA@example.com', 'miasto' => 'Kraków', 'utm_source' => 'newsletter'])->assertOk();

        $entry = AcademyWaitlistEntry::query()->sole();
        self::assertSame('Kraków', $entry->miasto);
        self::assertSame('newsletter', $entry->utm_source);
        self::assertTrue($entry->updated_at->greaterThan($created->updated_at));
        self::assertEquals($created->created_at, $entry->created_at);

        $this->travel(1)->hours();
        $this->join(['email' => 'ewa@example.com', 'miasto' => 'Kraków', 'utm_source' => 'newsletter'])->assertOk();
        self::assertTrue(AcademyWaitlistEntry::query()->sole()->updated_at->greaterThan($entry->updated_at));
    }

    public function test_invalid_city_or_email_is_rejected(): void
    {
        $this->join(['email' => 'ewa@example.com', 'miasto' => 'Paryż'])->assertStatus(422)->assertExactJson(['errors' => ['miasto' => 'select']]);
        $this->join(['email' => 'ewa@example'])->assertStatus(422)->assertExactJson(['errors' => ['email' => 'email']]);
        $this->join([])->assertStatus(422)->assertExactJson(['errors' => ['email' => 'required']]);

        self::assertSame(0, AcademyWaitlistEntry::query()->count());
    }

    public function test_honeypot_answers_success_and_stores_nothing(): void
    {
        $this->withHeaders(['Origin' => $this->origin()])->postJson('/api/lista-akademii', ['email' => 'bot@example.com', 'firma' => 'x'])->assertOk()->assertExactJson(['ok' => true]);

        self::assertSame(0, AcademyWaitlistEntry::query()->count());
    }

    public function test_origin_and_json_are_required(): void
    {
        $this->withHeaders(['Origin' => 'https://evil.example'])->postJson('/api/lista-akademii', ['email' => 'ewa@example.com'])->assertForbidden();
        $this->flushHeaders()->postJson('/api/lista-akademii', ['email' => 'ewa@example.com'])->assertForbidden();
        $this->withHeaders(['Origin' => $this->origin()])->post('/api/lista-akademii', ['email' => 'ewa@example.com'])->assertStatus(415);

        self::assertSame(0, AcademyWaitlistEntry::query()->count());
    }

    public function test_rate_limits_per_ip_and_per_email(): void
    {
        $this->join(['email' => 'ewa@example.com'], '198.51.100.1')->assertOk();
        $this->join(['email' => 'ewa@example.com'], '198.51.100.2')->assertOk();
        $this->join(['email' => 'ewa@example.com'], '198.51.100.3')->assertOk();
        $this->join(['email' => 'Ewa@example.com'], '198.51.100.4')->assertStatus(429);

        for ($i = 1; $i <= 20; $i++) {
            $this->join(['email' => "osoba{$i}@example.com"], '192.0.2.50')->assertOk();
        }
        $this->join(['email' => 'osoba21@example.com'], '192.0.2.50')->assertStatus(429);
        self::assertSame(21, AcademyWaitlistEntry::query()->count());
    }

    public function test_endpoint_sets_no_cookies(): void
    {
        foreach ([$this->join(['email' => 'ewa@example.com'])->assertOk(), $this->join([])->assertStatus(422), $this->flushHeaders()->postJson('/api/lista-akademii', [])->assertForbidden()] as $response) {
            $response->assertHeaderMissing('Set-Cookie');
            self::assertSame([], $response->headers->getCookies());
        }
    }

    public function test_form_posts_to_the_endpoint_by_default(): void
    {
        $this->get('/')->assertSee('data-endpoint="/api/lista-akademii"', false);
    }
}
