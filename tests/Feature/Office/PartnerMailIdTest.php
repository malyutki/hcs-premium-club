<?php

declare(strict_types=1);

namespace Tests\Feature\Office;

use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Domain\ProfileStatus;
use App\Modules\SharedKernel\Infrastructure\Mail\TemplateMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Office\Concerns\BrowsesOffice;
use Tests\TestCase;

// Każdy e-mail o Partnerze niesie jego identyfikator (TemplateMail::$partnerId), także powiadomienie Biura
// o nowym profilu wysyłane na adres Biura. Po identyfikatorze usunięcie danych osoby znajduje jej zadania kolejki
// bez względu na późniejszą zmianę imienia i bez ruszania zadań osoby o tym samym imieniu (PersonData).
final class PartnerMailIdTest extends TestCase
{
    use BrowsesOffice;
    use RefreshDatabase;

    // Szablony e-maili o Partnerze; kod logowania Biura dotyczy konta Biura, nie Partnera.
    private const array PARTNER_TEMPLATES = [
        'biuro_nowy_profil', 'kod_dziala', 'masz_juz_konto', 'odzyskiwanie_hasla', 'popraw_kod', 'potwierdz_adres', 'uzupelnienie',
    ];

    private OfficeUser $user;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['hcds.settings.biuro_email' => 'biuro@example.com']);
        $this->user = $this->makeOfficeUser(['name' => 'Ewa Biuro']);
        $this->loginOffice($this->user);
    }

    public function test_every_mail_about_a_partner_carries_the_partner_id(): void
    {
        // Rejestracja: potwierdź adres i powiadomienie Biura; ponowna rejestracja: masz już konto.
        $this->register('anna@example.com');
        $anna = Partner::query()->where('email', 'anna@example.com')->sole();
        $this->register('anna@example.com');

        // Panel: ponowne wysłanie linku i odzyskiwanie hasła.
        $this->login($anna, 'p')->assertRedirect();
        $this->visit('POST', '/panel/weryfikacja/wyslij', [], 'p')->assertRedirect('/panel');
        $this->visit('POST', '/panel/haslo', ['email' => $anna->email], 'r')->assertRedirect('/panel/haslo');

        // Biuro: dopytanie (uzupełnienie), odesłanie kodu do poprawy, kod działa (innej osoby).
        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/dopytaj', ['wiadomosc' => 'Prosimy o link do profilu.'])->assertSessionHas('biuro_status');
        $anna->forceFill(['email_verified_at' => now()])->save();
        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/zatwierdz')->assertSessionHas('biuro_status');
        $code = $this->giveCode($anna->fresh(), 'ANNA5', DiscountCodeStatus::Proponowany);
        $this->office('POST', '/biuro/kody/' . $code->id . '/popraw', ['powod' => 'Kod wprowadza w błąd.'])->assertSessionHas('biuro_status');

        $ewa = $this->makePartner(['email' => 'ewa@example.com', 'profile_status' => ProfileStatus::Zatwierdzony, 'identifier' => 'HCDS50', 'identifier_number' => 50]);
        $ewaCode = $this->giveCode($ewa, 'EWA5', DiscountCodeStatus::Proponowany);
        $this->office('POST', '/biuro/kody/' . $ewaCode->id . '/zatwierdz')->assertSessionHas('biuro_status');
        $task = OfficeTask::query()->whereNull('done_at')->where('subject_id', $ewaCode->id)->sole();
        $this->office('POST', '/biuro/zadania/' . $task->id . '/wykonane', ['potwierdzenie' => '1'])->assertSessionHas('biuro_status');

        $owners = ['anna@example.com' => $anna->id, 'ewa@example.com' => $ewa->id, 'biuro@example.com' => $anna->id];
        $seen = [];
        foreach (Mail::queued(TemplateMail::class) as $mail) {
            $to = $mail->to[0]['address'];
            $seen[] = $mail->templateKey;
            self::assertArrayHasKey($to, $owners, $mail->templateKey);
            self::assertSame($owners[$to], $mail->partnerId, $mail->templateKey . ' do ' . $to);
        }
        self::assertSame(self::PARTNER_TEMPLATES, array_values(array_unique(self::sorted($seen))));
        self::assertSame(2, count(array_keys($seen, 'potwierdz_adres', true)));

        // Kod logowania Biura nie dotyczy Partnera.
        foreach (Mail::sent(TemplateMail::class) as $mail) {
            self::assertSame('biuro_kod_logowania', $mail->templateKey);
            self::assertNull($mail->partnerId);
        }
    }

    // Nowe miejsce wysyłki z nowym szablonem musi trafić do testu wyżej (i dostać identyfikator Partnera).
    public function test_every_template_sent_by_the_application_is_covered(): void
    {
        $keys = [];
        foreach (File::allFiles(app_path()) as $file) {
            if (preg_match_all("/new TemplateMail\\(\\s*'([a-z_]+)'/", $file->getContents(), $matches) > 0) {
                array_push($keys, ...$matches[1]);
            }
        }

        self::assertSame(self::sorted([...self::PARTNER_TEMPLATES, 'biuro_kod_logowania']), array_values(array_unique(self::sorted($keys))));
    }

    private function register(string $email): void
    {
        $url = parse_url((string) config('app.url'));
        $origin = $url['scheme'] . '://' . $url['host'] . (isset($url['port']) ? ':' . $url['port'] : '');
        $this->withHeaders(['Origin' => $origin])->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])->postJson('/api/rejestracja', [
            'imie_nazwisko' => 'Anna Nowak',
            'email' => $email,
            'haslo' => self::PASSWORD,
            'zawod' => 'dietetyk kliniczny',
            'profil_url' => 'https://example.com/anna',
            'zgoda_regulamin' => 'on',
            'oswiadczenie_apz' => 'on',
            'zgoda_dane' => 'on',
        ])->assertOk();
    }

    /**
     * @param  list<string>  $values
     * @return list<string>
     */
    private static function sorted(array $values): array
    {
        sort($values);

        return $values;
    }
}
