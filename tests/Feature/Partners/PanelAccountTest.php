<?php

declare(strict_types=1);

namespace Tests\Feature\Partners;

use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Domain\PartnerBilling;
use App\Modules\SharedKernel\Domain\AuditLogEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Feature\Partners\Concerns\BrowsesPanel;
use Tests\TestCase;

final class PanelAccountTest extends TestCase
{
    use BrowsesPanel;
    use RefreshDatabase;

    // Poprawny NIP: suma ważona 1,2,3,4,5,6,3,2,1 to 118, a 118 mod 11 = 8.
    private const string NIP = '1234563218';

    private function loggedIn(array $attributes = [], string $browser = 'a'): Partner
    {
        $partner = $this->makePartner($attributes);
        $this->login($partner, $browser)->assertRedirect('/panel');

        return $partner;
    }

    /** @return array<string, string> */
    private static function billing(array $overrides = []): array
    {
        return array_merge([
            'nip' => '123-456-32-18',
            'nazwa_firmy' => 'Gabinet Anna Nowak',
            'adres_faktury' => "ul. Polna 1\n00-001 Warszawa",
            'adres_wysylki' => "ul. Polna 1\n00-001 Warszawa",
        ], $overrides);
    }

    public function test_billing_waits_for_an_active_code(): void
    {
        $partner = $this->loggedIn();

        $this->visit('GET', '/panel/rozliczenia')->assertRedirect('/panel');
        $this->visit('GET', '/panel')->assertSee('Dane do rozliczeń uzupełnisz, gdy Twój kod zacznie działać.')->assertDontSee('href="/panel/rozliczenia"', false);
        $this->visit('POST', '/panel/rozliczenia', self::billing())->assertRedirect('/panel');

        self::assertNull($partner->billing()->first());
    }

    public function test_billing_is_saved_and_editable_after_activation(): void
    {
        $partner = $this->loggedIn();
        $this->giveCode($partner, 'ANNA5');

        $this->visit('GET', '/panel/rozliczenia')->assertOk()->assertSee('NIP')->assertSee('Adres do wysyłki');
        $this->visit('POST', '/panel/rozliczenia', self::billing(['nip' => '1234563219']))->assertRedirect('/panel/rozliczenia');
        $this->visit('GET', '/panel/rozliczenia')->assertSee('Wpisz poprawny NIP: 10 cyfr.')->assertSee('aria-describedby="roz-nip-podpowiedz roz-nip-blad"', false);
        self::assertNull($partner->billing()->first());

        $this->visit('POST', '/panel/rozliczenia', self::billing())->assertRedirect('/panel/rozliczenia');
        $billing = $partner->billing()->sole();
        self::assertSame(self::NIP, $billing->nip);
        self::assertSame('Gabinet Anna Nowak', $billing->nazwa_firmy);
        $this->visit('GET', '/panel')->assertDontSee('Uzupełnij dane do rozliczeń');

        $this->visit('POST', '/panel/rozliczenia', self::billing(['nazwa_firmy' => 'Gabinet Nowak']));
        self::assertSame('Gabinet Nowak', $billing->fresh()->nazwa_firmy);
        self::assertSame(1, PartnerBilling::query()->count());

        $audit = AuditLogEntry::query()->where('action', 'partner.billing_updated')->latest('id')->first();
        self::assertSame(['fields' => ['nazwa_firmy']], $audit->changes);
    }

    public function test_partner_a_cannot_see_or_change_partner_b_data(): void
    {
        $b = $this->makePartner(['imie_nazwisko' => 'Beata Bielska', 'identifier' => 'PC_002', 'identifier_number' => 2, 'telefon' => '600100200']);
        $this->giveCode($b, 'BEATA9');
        $b->billing()->create(self::billing(['nazwa_firmy' => 'Firma Beaty', 'nip' => self::NIP]));

        $a = $this->loggedIn(['imie_nazwisko' => 'Anna Nowak']);
        $this->giveCode($a, 'ANNA5');

        foreach (['/panel', '/panel/rozliczenia', '/panel/ustawienia'] as $path) {
            $this->visit('GET', $path)->assertOk()->assertDontSee('BEATA9')->assertDontSee('PC_002')->assertDontSee('Beata Bielska')->assertDontSee('Firma Beaty')->assertDontSee($b->email)->assertDontSee('600100200');
        }

        // Identyfikatory z formularza są ignorowane: zmiany dotyczą zawsze zalogowanego konta.
        $this->visit('POST', '/panel/rozliczenia', [...self::billing(['nazwa_firmy' => 'Firma Anny']), 'partner_id' => $b->id]);
        $this->visit('POST', '/panel/ustawienia/dane', ['imie_nazwisko' => 'Zmienione', 'profil_url' => 'https://example.com/x', 'partner_id' => $b->id, 'id' => $b->id, 'email' => $b->email]);
        $this->visit('POST', '/panel/kod', ['kod' => 'NOWY77', 'partner_id' => $b->id]);

        self::assertSame('Firma Beaty', $b->billing()->sole()->nazwa_firmy);
        self::assertSame('Firma Anny', $a->billing()->sole()->nazwa_firmy);
        self::assertSame('Beata Bielska', $b->fresh()->imie_nazwisko);
        self::assertSame('Zmienione', $a->fresh()->imie_nazwisko);
        self::assertNotSame($b->email, $a->fresh()->email);
        self::assertSame(1, $b->discountCodes()->count());
        self::assertSame(2, $a->discountCodes()->count());

        // Sprawdzanie kodu mówi tylko "zajęty", bez danych właściciela.
        $this->visit('GET', '/panel/kod/sprawdz?kod=BEATA9', headers: ['Accept' => 'application/json'])->assertExactJson(['wolny' => false, 'powod' => 'zajety']);
    }

    public function test_profile_data_can_be_changed_but_not_the_email(): void
    {
        $partner = $this->loggedIn();

        $this->visit('GET', '/panel/ustawienia')->assertOk()->assertSee($partner->email)
            ->assertSee('Adres e-mail zmienisz, pisząc do Biura PNB Premium Club: sekretariat@pro-noo-biotics.com.')
            ->assertDontSee('name="email"', false);

        $this->visit('POST', '/panel/ustawienia/dane', ['imie_nazwisko' => '', 'profil_url' => 'instagram'])->assertRedirect('/panel/ustawienia');
        $this->visit('GET', '/panel/ustawienia')->assertSee('Uzupełnij to pole.')->assertSee('Wklej pełny adres profilu')->assertSee('aria-describedby="ust-profil-podpowiedz ust-profil-blad"', false);

        $this->visit('POST', '/panel/ustawienia/dane', ['imie_nazwisko' => 'Anna Kowalska', 'telefon' => '', 'profil_url' => 'https://instagram.com/anna', 'email' => 'nowy@example.com']);
        $fresh = $partner->fresh();
        self::assertSame('Anna Kowalska', $fresh->imie_nazwisko);
        self::assertNull($fresh->telefon);
        self::assertSame('https://instagram.com/anna', $fresh->profil_url);
        self::assertSame($partner->email, $fresh->email);
        self::assertSame(['fields' => ['imie_nazwisko', 'profil_url']], AuditLogEntry::query()->where('action', 'partner.profile_updated')->sole()->changes);
    }

    public function test_password_change_needs_the_current_password_and_logs_out_other_sessions(): void
    {
        $partner = $this->loggedIn([], 'a');
        $this->login($partner, 'b');
        $this->visit('GET', '/panel', browser: 'b')->assertSee('Mój kod zniżkowy');

        $this->visit('POST', '/panel/ustawienia/haslo', ['current_password' => 'zle-haslo-1', 'password' => 'nowe-haslo-123'])->assertRedirect('/panel/ustawienia');
        $this->visit('GET', '/panel/ustawienia')->assertSee('Obecne hasło jest nieprawidłowe.');
        $this->visit('POST', '/panel/ustawienia/haslo', ['current_password' => self::PASSWORD, 'password' => 'krotkie']);
        $this->visit('GET', '/panel/ustawienia')->assertSee('Hasło ma mieć co najmniej 8 znaków.');
        self::assertTrue(Hash::check(self::PASSWORD, (string) $partner->fresh()->password));

        $this->visit('POST', '/panel/ustawienia/haslo', ['current_password' => self::PASSWORD, 'password' => 'nowe-haslo-123'])->assertRedirect('/panel/ustawienia');
        $this->visit('GET', '/panel/ustawienia')->assertOk()->assertSee('Hasło zmienione.');
        self::assertTrue(Hash::check('nowe-haslo-123', (string) $partner->fresh()->password));

        $this->visit('GET', '/panel/ustawienia', browser: 'b')->assertRedirect('/panel');
        $this->visit('GET', '/panel', browser: 'b')->assertSee('Zaloguj się do Panelu Partnera');
        $this->visit('GET', '/panel', browser: 'a')->assertSee('Mój kod zniżkowy');
        self::assertTrue(AuditLogEntry::query()->where('action', 'partner.password_changed')->exists());
    }

    public function test_newsletter_can_be_switched_on_and_off(): void
    {
        $partner = $this->loggedIn();

        $this->visit('POST', '/panel/ustawienia/newsletter', ['newsletter' => '1'])->assertRedirect('/panel/ustawienia');
        self::assertNotNull($partner->fresh()->newsletter_consent_at);
        $this->visit('GET', '/panel/ustawienia')->assertSee('Zapisano: będziesz dostawać newsletter.')->assertSee('name="newsletter" type="checkbox" value="1" checked', false);

        $this->visit('POST', '/panel/ustawienia/newsletter', []);
        self::assertNull($partner->fresh()->newsletter_consent_at);
        self::assertSame(['partner.newsletter_on', 'partner.newsletter_off'], AuditLogEntry::query()->where('action', 'like', 'partner.newsletter_%')->orderBy('id')->pluck('action')->all());
    }

    public function test_deletion_request_creates_one_office_task(): void
    {
        $partner = $this->loggedIn();

        $this->visit('POST', '/panel/ustawienia/usuniecie', [])->assertRedirect('/panel/ustawienia');
        $this->visit('GET', '/panel/ustawienia')->assertSee('Zaznacz to pole, żeby wysłać prośbę.')->assertSee('aria-describedby="ust-usuniecie-blad"', false);
        self::assertSame(0, OfficeTask::query()->count());

        $this->visit('POST', '/panel/ustawienia/usuniecie', ['potwierdzenie' => '1'])->assertRedirect('/panel/ustawienia');
        $this->visit('POST', '/panel/ustawienia/usuniecie', ['potwierdzenie' => '1']);

        $task = OfficeTask::query()->sole();
        self::assertSame(OfficeTaskType::ProsbaOUsuniecie, $task->type);
        self::assertTrue($task->subject->is($partner));
        self::assertNull($task->done_at);
        self::assertNotNull($partner->fresh()->deletion_requested_at);
        self::assertSame(1, AuditLogEntry::query()->where('action', 'partner.deletion_requested')->count());
        $this->visit('GET', '/panel/ustawienia')->assertSee('Prośba o usunięcie konta wysłana ' . now()->timezone('Europe/Warsaw')->format('d.m.Y'));
    }
}
