<?php

declare(strict_types=1);

namespace Tests\Feature\Office;

use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Partners\Domain\IdentifierCounter;
use App\Modules\Partners\Domain\ProfileStatus;
use App\Modules\SharedKernel\Domain\AuditLogEntry;
use App\Modules\SharedKernel\Infrastructure\Mail\TemplateMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Office\Concerns\BrowsesOffice;
use Tests\TestCase;

final class OfficeProfilesTest extends TestCase
{
    use BrowsesOffice;
    use RefreshDatabase;

    private OfficeUser $user;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->user = $this->makeOfficeUser(['name' => 'Ewa Biuro']);
        $this->loginOffice($this->user);
    }

    public function test_queue_shows_new_and_asked_profiles_oldest_first_with_all_data(): void
    {
        $this->travel(-2)->days();
        $older = $this->makePartner(['imie_nazwisko' => 'Starsza Osoba', 'utm_source' => 'facebook', 'utm_campaign' => 'jesien', 'office_note' => 'Sprawdzić APZ']);
        $this->travelBack();
        $this->travel(-1)->days();
        $asked = $this->makePartner(['imie_nazwisko' => 'Dopytana Osoba', 'profile_status' => ProfileStatus::Dopytanie, 'email_verified_at' => null]);
        $this->travelBack();
        $this->makePartner(['imie_nazwisko' => 'Zatwierdzona Osoba', 'profile_status' => ProfileStatus::Zatwierdzony]);
        $this->giveCode($older, 'ANNA5', DiscountCodeStatus::Proponowany);

        $response = $this->office('GET', '/biuro/profile')->assertOk();

        $response->assertSeeInOrder(['Starsza Osoba', 'Dopytana Osoba'])
            ->assertDontSee('Zatwierdzona Osoba')
            ->assertSee('href="' . $older->profil_url . '" target="_blank" rel="noopener noreferrer"', false)
            ->assertSee('source: facebook')
            ->assertSee('campaign: jesien')
            ->assertSee('ANNA5')
            ->assertSee('Propozycja')
            ->assertSee('Sprawdzić APZ')
            ->assertSee('niepotwierdzony')
            ->assertSee('dietetyk kliniczny')
            ->assertSee('Profil zatwierdzisz po potwierdzeniu adresu e-mail przez Partnera.');
        self::assertNotNull($asked);
    }

    // T39: zawód nie jest warunkiem, Biuro ocenia sam profil.
    public function test_profession_other_does_not_block_the_profile(): void
    {
        $anna = $this->makePartner(['zawod' => 'inny']);

        $this->office('GET', '/biuro/profile')->assertOk()
            ->assertSee('Oceniamy, czy profil jest spójny i poważny, bez wulgaryzmów i ekscesów. Zawód nie jest warunkiem.');
        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/zatwierdz')->assertSessionHas('biuro_status');
        self::assertSame('PC_001', $anna->fresh()->identifier);
    }

    public function test_approving_assigns_identifiers_from_one_in_order(): void
    {
        $anna = $this->makePartner();
        $ewa = $this->makePartner();

        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/zatwierdz', ['wroc' => '/biuro/profile'])
            ->assertRedirect('/biuro/profile')
            ->assertSessionHas('biuro_status', 'Profil zatwierdzony: ' . $anna->imie_nazwisko . ', identyfikator PC_001.');
        $this->office('POST', '/biuro/partnerzy/' . $ewa->id . '/zatwierdz');

        self::assertSame('PC_001', $anna->fresh()->identifier);
        self::assertSame(1, $anna->fresh()->identifier_number);
        self::assertSame(ProfileStatus::Zatwierdzony, $anna->fresh()->profile_status);
        self::assertSame('PC_002', $ewa->fresh()->identifier);
        self::assertSame(2, IdentifierCounter::query()->findOrFail('PC_')->last_number);

        $entry = AuditLogEntry::query()->where('action', 'office.profile_approved')->where('subject_id', $anna->id)->sole();
        self::assertSame('office_user', $entry->actor_type);
        self::assertSame($this->user->id, $entry->actor_id);
        self::assertSame('PC_001', $entry->changes['identyfikator']);
    }

    public function test_repeated_approve_does_not_assign_a_second_identifier(): void
    {
        $anna = $this->makePartner();

        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/zatwierdz');
        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/zatwierdz')
            ->assertSessionHas('biuro_error', 'Profil był już zatwierdzony. Identyfikator bez zmian: PC_001.');

        self::assertSame('PC_001', $anna->fresh()->identifier);
        self::assertSame(1, IdentifierCounter::query()->findOrFail('PC_')->last_number);
        $ewa = $this->makePartner();
        $this->office('POST', '/biuro/partnerzy/' . $ewa->id . '/zatwierdz');
        self::assertSame('PC_002', $ewa->fresh()->identifier);
    }

    public function test_approve_requires_a_verified_email(): void
    {
        $anna = $this->makePartner(['email_verified_at' => null]);

        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/zatwierdz')
            ->assertSessionHas('biuro_error', 'Nie można zatwierdzić profilu: adres e-mail nie jest potwierdzony.');

        self::assertNull($anna->fresh()->identifier);
        self::assertSame(ProfileStatus::Nowy, $anna->fresh()->profile_status);
        self::assertFalse(IdentifierCounter::query()->where('last_number', '>', 0)->exists());
    }

    public function test_excluded_or_closed_profile_cannot_be_approved(): void
    {
        $excluded = $this->makePartner(['excluded' => true]);
        $closed = $this->makePartner(['profile_status' => ProfileStatus::Zamkniety]);

        $this->office('POST', '/biuro/partnerzy/' . $excluded->id . '/zatwierdz')->assertSessionHas('biuro_error');
        $this->office('POST', '/biuro/partnerzy/' . $closed->id . '/zatwierdz')->assertSessionHas('biuro_error');

        self::assertNull($excluded->fresh()->identifier);
        self::assertNull($closed->fresh()->identifier);
    }

    public function test_identifier_number_conflict_shows_a_friendly_message_and_changes_nothing(): void
    {
        // Licznik rozjechany z danymi numer pomija sam (OfficeIdentifierNumbersTest). Tu zostaje równoległy zapis tego samego
        // numeru: unikalny indeks rozstrzyga, a wymuszamy go wyzwalaczem przy zapisie identyfikatora.
        IdentifierCounter::query()->create(['prefix' => 'PC_', 'last_number' => 0]);
        $anna = $this->makePartner();
        \Illuminate\Support\Facades\DB::statement("CREATE TRIGGER numer_konflikt BEFORE UPDATE OF identifier_number ON partners WHEN NEW.identifier_number IS NOT NULL BEGIN SELECT RAISE(ABORT, 'UNIQUE constraint failed: partners.identifier_number'); END");

        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/zatwierdz')
            ->assertSessionHas('biuro_error', 'Nie udało się nadać identyfikatora: numer jest już zajęty. Spróbuj ponownie za chwilę.');

        self::assertNull($anna->fresh()->identifier);
        self::assertSame(ProfileStatus::Nowy, $anna->fresh()->profile_status);
        self::assertSame(0, IdentifierCounter::query()->findOrFail('PC_')->last_number);
    }

    public function test_new_prefix_continues_after_the_highest_number(): void
    {
        $anna = $this->makePartner();
        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/zatwierdz');
        $this->office('POST', '/biuro/ustawienia', $this->settings(['identifier_prefix' => 'PNB']));

        $ewa = $this->makePartner();
        $this->office('POST', '/biuro/partnerzy/' . $ewa->id . '/zatwierdz');

        self::assertSame('PNB002', $ewa->fresh()->identifier);
    }

    public function test_reject_requires_a_reason_and_sends_the_completion_email(): void
    {
        $anna = $this->makePartner(['imie_nazwisko' => 'Anna Nowak']);

        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/odrzuc', ['powod' => '  '])
            ->assertSessionHasErrors('powod', null, 'odrzuc_' . $anna->id);
        self::assertSame(ProfileStatus::Nowy, $anna->fresh()->profile_status);
        Mail::assertNothingQueued();

        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/odrzuc', ['powod' => 'Brak linku do profilu zawodowego.'])
            ->assertSessionHas('biuro_status');

        self::assertSame(ProfileStatus::Odrzucony, $anna->fresh()->profile_status);
        Mail::assertQueued(TemplateMail::class, static fn (TemplateMail $m): bool => $m->templateKey === 'uzupelnienie'
            && $m->hasTo($anna->email)
            && $m->values['powod'] === 'Brak linku do profilu zawodowego.'
            && $m->values['imie'] === 'Anna Nowak');
        $entry = AuditLogEntry::query()->where('action', 'office.profile_rejected')->sole();
        self::assertSame('Brak linku do profilu zawodowego.', $entry->changes['powod']);
    }

    public function test_ask_requires_a_message_and_sends_the_same_template(): void
    {
        $anna = $this->makePartner();

        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/dopytaj', [])->assertSessionHasErrors('wiadomosc', null, 'dopytaj_' . $anna->id);
        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/dopytaj', ['wiadomosc' => 'Czy współpracujesz z siecią APZ?'])->assertSessionHas('biuro_status');

        self::assertSame(ProfileStatus::Dopytanie, $anna->fresh()->profile_status);
        Mail::assertQueued(TemplateMail::class, static function (TemplateMail $m) use ($anna): bool {
            $m->assertSeeInText('Czy współpracujesz z siecią APZ?');

            return $m->templateKey === 'uzupelnienie' && $m->hasTo($anna->email);
        });
        self::assertTrue(AuditLogEntry::query()->where('action', 'office.profile_asked')->exists());
        // Po dopytaniu profil zostaje w kolejce.
        $this->office('GET', '/biuro/profile')->assertSee($anna->imie_nazwisko);
    }

    public function test_note_is_saved_without_its_text_in_the_audit_log(): void
    {
        $anna = $this->makePartner();

        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/notatka', ['notatka' => 'Liga Ekspertów PNB? Sprawdzić.'])->assertSessionHas('biuro_status');

        self::assertSame('Liga Ekspertów PNB? Sprawdzić.', $anna->fresh()->office_note);
        $entry = AuditLogEntry::query()->where('action', 'office.note_saved')->sole();
        self::assertSame(['pusta' => false], $entry->changes);
    }

    public function test_exclusion_disables_the_active_code_and_creates_a_shop_task(): void
    {
        $anna = $this->makePartner(['profile_status' => ProfileStatus::Zatwierdzony, 'identifier' => 'PC_001', 'identifier_number' => 1]);
        $active = $this->giveCode($anna, 'ANNA5');

        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/wykluczenie', ['wykluczenie' => '1'])->assertSessionHas('biuro_status');

        self::assertTrue($anna->fresh()->excluded);
        self::assertSame(DiscountCodeStatus::Wylaczony, $active->fresh()->status);
        self::assertNotNull($active->fresh()->deactivated_at);
        $task = OfficeTask::query()->sole();
        self::assertSame(OfficeTaskType::WylaczKodWSklepie, $task->type);
        self::assertTrue($task->subject->is($active));
        self::assertSame('ANNA5', $task->payload['code']);
        self::assertTrue(AuditLogEntry::query()->where('action', 'office.partner_excluded')->exists());

        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/wykluczenie', [])->assertSessionHas('biuro_status');
        self::assertFalse($anna->fresh()->excluded);
        self::assertSame(DiscountCodeStatus::Wylaczony, $active->fresh()->status);
        self::assertSame(1, OfficeTask::query()->count());
    }

    public function test_closing_requires_confirmation_and_disables_the_code(): void
    {
        $anna = $this->makePartner(['profile_status' => ProfileStatus::Zatwierdzony]);
        $active = $this->giveCode($anna, 'ANNA5');
        $pending = $this->giveCode($anna, 'ANNA6', DiscountCodeStatus::Proponowany, \App\Modules\Partners\Domain\DiscountCodeKind::Zmiana);

        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/zamknij', [])->assertSessionHasErrors('potwierdzenie', null, 'zamknij_' . $anna->id);
        self::assertSame(ProfileStatus::Zatwierdzony, $anna->fresh()->profile_status);

        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/zamknij', ['potwierdzenie' => '1'])->assertSessionHas('biuro_status', 'Konto zamknięte.');

        self::assertSame(ProfileStatus::Zamkniety, $anna->fresh()->profile_status);
        self::assertSame(DiscountCodeStatus::Wylaczony, $active->fresh()->status);
        self::assertSame(DiscountCodeStatus::Odrzucony, $pending->fresh()->status);
        self::assertSame(1, OfficeTask::query()->where('type', OfficeTaskType::WylaczKodWSklepie)->whereNull('done_at')->count());
        self::assertTrue(AuditLogEntry::query()->where('action', 'office.account_closed')->exists());

        // Zamknięte konto: Partner loguje się, ale widzi tylko informację.
        $this->login($anna, 'p');
        $this->visit('GET', '/panel', [], 'p')->assertSee('Panel Partnera jest niedostępny');
    }

    public function test_return_address_must_stay_inside_the_office(): void
    {
        $anna = $this->makePartner();

        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/notatka', ['notatka' => 'x', 'wroc' => 'https://evil.example/biuro'])
            ->assertRedirect('/biuro/partnerzy/' . $anna->id);
        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/notatka', ['notatka' => 'x', 'wroc' => '//evil.example'])
            ->assertRedirect('/biuro/partnerzy/' . $anna->id);
    }

    /** @param array<string, mixed> $overrides */
    private function settings(array $overrides = []): array
    {
        return array_merge([
            'identifier_prefix' => 'PC_',
            'identifier_past_prefixes' => '',
            'code_min' => 4,
            'code_max' => 16,
            'code_pattern' => '^[A-Z0-9]+$',
            'regulamin_version' => '3 z 07.10.2026',
            'biuro_email' => '',
            'shop_codes' => '',
        ], $overrides);
    }
}
