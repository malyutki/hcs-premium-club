<?php

declare(strict_types=1);

namespace Tests\Feature\Partners;

use App\Modules\Partners\Domain\Partner;
use App\Modules\SharedKernel\Domain\AuditLogEntry;
use App\Modules\SharedKernel\Infrastructure\Mail\TemplateMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

final class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function registerAndGetLink(): string
    {
        Mail::fake();
        $url = parse_url((string) config('app.url'));
        $origin = $url['scheme'] . '://' . $url['host'] . (isset($url['port']) ? ':' . $url['port'] : '');
        $this->withHeaders(['Origin' => $origin])->postJson('/api/rejestracja', [
            'imie_nazwisko' => 'Anna Nowak',
            'email' => 'anna@example.com',
            'haslo' => 'bezpieczne-haslo',
            'zawod' => 'trener',
            'profil_url' => 'https://anna.example.com',
            'zgoda_regulamin' => 'on',
            'oswiadczenie_apz' => 'on',
            'zgoda_dane' => 'on',
        ])->assertOk();

        $link = null;
        Mail::assertQueued(TemplateMail::class, function (TemplateMail $mail) use (&$link): bool {
            if ($mail->templateKey === 'potwierdz_adres') {
                $link = (string) $mail->values['link'];
            }

            return true;
        });

        return substr((string) $link, strlen(rtrim((string) config('app.url'), '/')));
    }

    public function test_valid_link_confirms_the_address_without_logging_in_and_sets_no_cookies(): void
    {
        $path = $this->registerAndGetLink();

        $response = $this->get($path)->assertRedirect(rtrim((string) config('app.url'), '/') . '/panel');

        $response->assertHeaderMissing('Set-Cookie');
        self::assertNotNull(Partner::query()->sole()->email_verified_at);
        self::assertTrue(AuditLogEntry::query()->where('action', 'partner.email_verified')->exists());
        $this->assertGuest();
    }

    public function test_link_works_with_any_request_host_because_the_signature_is_relative(): void
    {
        $path = $this->registerAndGetLink();

        $this->get('http://inny-adres.example' . $path)->assertRedirect();

        self::assertNotNull(Partner::query()->sole()->email_verified_at);
    }

    public function test_tampered_or_unsigned_link_is_rejected(): void
    {
        $path = $this->registerAndGetLink();
        $partner = Partner::query()->sole();

        $this->get(preg_replace('/signature=[0-9a-f]+/', 'signature=' . str_repeat('0', 64), $path))->assertForbidden();
        $this->get(strtok($path, '?'))->assertForbidden();
        $this->get(str_replace('/' . $partner->id . '/', '/' . ($partner->id + 1) . '/', $path))->assertForbidden();

        self::assertNull($partner->fresh()->email_verified_at);
    }

    public function test_link_expires_after_48_hours(): void
    {
        $path = $this->registerAndGetLink();

        $this->travel(48)->hours();
        $this->travel(1)->minutes();
        $this->get($path)->assertForbidden();

        self::assertNull(Partner::query()->sole()->email_verified_at);
    }

    public function test_link_stops_working_when_the_address_changes(): void
    {
        $path = $this->registerAndGetLink();
        Partner::query()->sole()->forceFill(['email' => 'inny@example.com'])->save();

        $this->get($path)->assertForbidden();

        self::assertNull(Partner::query()->sole()->email_verified_at);
    }
}
