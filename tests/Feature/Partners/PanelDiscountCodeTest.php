<?php

declare(strict_types=1);

namespace Tests\Feature\Partners;

use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeKind;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Partners\Domain\Partner;
use App\Modules\SharedKernel\Application\Settings;
use App\Modules\SharedKernel\Domain\AuditLogEntry;
use App\Modules\SharedKernel\Infrastructure\Mail\TemplateMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Partners\Concerns\BrowsesPanel;
use Tests\TestCase;

final class PanelDiscountCodeTest extends TestCase
{
    use BrowsesPanel;
    use RefreshDatabase;

    private function check(string $code, string $browser = 'a'): TestResponse
    {
        return $this->visit('GET', '/panel/kod/sprawdz?kod=' . rawurlencode($code), browser: $browser, headers: ['Accept' => 'application/json']);
    }

    // Komunikat błędu przy polu kodu (te same teksty są też w data-messages dla panel.js, więc szukamy samego akapitu błędu).
    private function codeError(): ?string
    {
        $html = (string) $this->visit('GET', '/panel')->getContent();

        return preg_match('#<p class="hc-error" id="kod-blad">.*?<span>(.*?)</span>#s', $html, $m) === 1 ? html_entity_decode($m[1]) : null;
    }

    private function loggedIn(array $attributes = []): Partner
    {
        $partner = $this->makePartner($attributes);
        $this->login($partner)->assertRedirect('/panel');

        return $partner;
    }

    public function test_first_visit_without_a_code_shows_the_proposal_form(): void
    {
        $this->loggedIn();

        $this->visit('GET', '/panel')->assertOk()
            ->assertSee('Wpisz kod dla pacjentów')
            ->assertSee('Od 4 do 16 znaków: wielkie litery i cyfry, bez spacji i polskich znaków.')
            ->assertSee('action="/panel/kod"', false)
            ->assertSee('data-url="/panel/kod/sprawdz"', false)
            ->assertSee('aria-describedby="kod-podpowiedz kod-stan"', false);
    }

    public function test_proposal_is_saved_in_capitals_and_waits_for_the_office(): void
    {
        $partner = $this->loggedIn();

        $this->visit('POST', '/panel/kod', ['kod' => ' anna5 '])->assertRedirect('/panel');

        $code = DiscountCode::query()->sole();
        self::assertSame('ANNA5', $code->code);
        self::assertSame($partner->id, $code->partner_id);
        self::assertSame(DiscountCodeKind::Pierwszy, $code->kind);
        self::assertSame(DiscountCodeStatus::Proponowany, $code->status);
        self::assertSame(['code' => 'ANNA5', 'kind' => 'pierwszy'], AuditLogEntry::query()->where('action', 'partner.code_proposed')->sole()->changes);

        $this->visit('GET', '/panel')->assertSee('Kod wysłany do zatwierdzenia przez Biuro PNB Premium Club.')->assertSee('Czeka na zatwierdzenie')->assertSee('ANNA5')->assertSee('Zapisz poprawiony kod');
    }

    public function test_unverified_partner_cannot_propose_a_code(): void
    {
        $this->loggedIn(['email_verified_at' => null]);

        $this->visit('GET', '/panel')->assertSee('Potwierdź adres e-mail.')->assertSee('Wyślij link ponownie')
            ->assertSee('Kod dla pacjentów zaproponujesz po potwierdzeniu adresu e-mail.')->assertDontSee('action="/panel/kod"', false);
        $this->visit('POST', '/panel/kod', ['kod' => 'ANNA5'])->assertRedirect('/panel');
        $this->visit('GET', '/panel')->assertSee('Najpierw potwierdź adres e-mail.');
        $this->check('ANNA5')->assertForbidden()->assertExactJson(['wolny' => false, 'powod' => 'weryfikacja']);

        self::assertSame(0, DiscountCode::query()->count());
    }

    public function test_resend_verification_is_limited_to_one_per_fifteen_minutes_and_three_per_day(): void
    {
        Mail::fake();
        $partner = $this->loggedIn(['email_verified_at' => null]);

        $this->visit('POST', '/panel/weryfikacja/wyslij')->assertRedirect('/panel');
        $this->visit('GET', '/panel')->assertSee('Wysłaliśmy nowy link.');
        $this->visit('POST', '/panel/weryfikacja/wyslij');
        $this->visit('GET', '/panel')->assertSee('Link wysłaliśmy niedawno.');
        Mail::assertQueued(TemplateMail::class, 1);
        Mail::assertQueued(TemplateMail::class, fn (TemplateMail $mail): bool => $mail->templateKey === 'potwierdz_adres' && $mail->hasTo($partner->email)
            && str_starts_with((string) $mail->values['link'], rtrim((string) config('app.url'), '/') . '/panel/weryfikacja/'));

        foreach ([2, 3] as $expected) {
            $this->travel(16)->minutes();
            $this->visit('GET', '/panel');
            $this->visit('POST', '/panel/weryfikacja/wyslij');
            Mail::assertQueued(TemplateMail::class, $expected);
        }
        $this->travel(16)->minutes();
        $this->visit('GET', '/panel');
        $this->visit('POST', '/panel/weryfikacja/wyslij');
        Mail::assertQueued(TemplateMail::class, 3);
    }

    public function test_code_rules_come_from_settings(): void
    {
        $this->loggedIn();

        $this->check('anna5')->assertOk()->assertExactJson(['wolny' => true, 'powod' => null]);
        $this->check('ABC')->assertExactJson(['wolny' => false, 'powod' => 'dlugosc']);
        $this->check(str_repeat('A', 17))->assertExactJson(['wolny' => false, 'powod' => 'dlugosc']);
        $this->check('ŁÓDŹ1')->assertExactJson(['wolny' => false, 'powod' => 'znaki']);
        $this->check('ANNA 5')->assertExactJson(['wolny' => false, 'powod' => 'znaki']);
        $this->check('ANNA-5')->assertExactJson(['wolny' => false, 'powod' => 'znaki']);
        $this->check('')->assertExactJson(['wolny' => false, 'powod' => 'pusty']);

        $settings = app(Settings::class);
        $settings->set('code_min', 6);
        $settings->set('code_pattern', '^[A-Z]+[0-9]*$');
        $this->check('ANNA5')->assertExactJson(['wolny' => false, 'powod' => 'dlugosc']);
        $this->check('5ANNA5')->assertExactJson(['wolny' => false, 'powod' => 'znaki']);
        $this->check('ANNAAB5')->assertExactJson(['wolny' => true, 'powod' => null]);

        $this->visit('POST', '/panel/kod', ['kod' => 'ANNA5'])->assertRedirect('/panel');
        self::assertSame('Kod ma mieć od 6 do 16 znaków.', $this->codeError());
        $this->visit('POST', '/panel/kod', ['kod' => 'ANNA5']);
        $this->visit('GET', '/panel')->assertSee('aria-describedby="kod-podpowiedz kod-stan kod-blad"', false)->assertSee('value="ANNA5"', false);
        self::assertSame(0, DiscountCode::query()->count());
    }

    public function test_t28_code_taken_by_another_partner_in_any_state_or_in_the_shop_is_rejected(): void
    {
        $other = $this->makePartner();
        $this->giveCode($other, 'AKTYWNY1');
        $this->giveCode($other, 'WYLACZONY1', DiscountCodeStatus::Wylaczony);
        $this->giveCode($other, 'ODRZUCONY1', DiscountCodeStatus::Odrzucony);
        $this->giveCode($other, 'ZMIANA1', DiscountCodeStatus::Proponowany, DiscountCodeKind::Zmiana);
        $orphan = $this->giveCode($other, 'USUNIETY1', DiscountCodeStatus::Wylaczony);
        $orphan->forceFill(['partner_id' => null])->save();
        app(Settings::class)->set('shop_codes', "LATO10\nzima2026, PROMO5");
        $this->loggedIn();

        foreach (['AKTYWNY1', 'wylaczony1', 'ODRZUCONY1', 'ZMIANA1', 'USUNIETY1'] as $code) {
            $this->check($code)->assertExactJson(['wolny' => false, 'powod' => 'zajety']);
        }
        foreach (['LATO10', 'ZIMA2026', 'promo5'] as $code) {
            $this->check($code)->assertExactJson(['wolny' => false, 'powod' => 'sklep']);
        }

        $this->visit('POST', '/panel/kod', ['kod' => 'aktywny1'])->assertRedirect('/panel');
        self::assertSame('Ten kod jest już zajęty. Wpisz inny.', $this->codeError());
        $this->visit('POST', '/panel/kod', ['kod' => 'zima2026'])->assertRedirect('/panel');
        self::assertSame('Ten kod jest już zajęty. Wpisz inny.', $this->codeError());

        self::assertSame(5, DiscountCode::query()->count());
    }

    public function test_t29_identifier_lookalikes_are_rejected_even_before_they_are_issued(): void
    {
        app(Settings::class)->set('identifier_past_prefixes', ['HCDS', 'PNB']);
        $this->loggedIn();

        // Obecny format ma znak _, którego kod mieć nie może. Zasady kodu się nie zmieniły (Z32b), więc PC027 jest zwykłym słowem.
        $this->check('PC_027')->assertExactJson(['wolny' => false, 'powod' => 'znaki']);
        $this->check('PC027')->assertExactJson(['wolny' => true, 'powod' => null]);
        $this->check('HCDS27')->assertExactJson(['wolny' => false, 'powod' => 'identyfikator']);
        $this->check('hcds1')->assertExactJson(['wolny' => false, 'powod' => 'identyfikator']);
        $this->check('PNB12')->assertExactJson(['wolny' => false, 'powod' => 'identyfikator']);
        $this->check('HCDSANNA')->assertExactJson(['wolny' => true, 'powod' => null]);
        $this->check('ANNAHCDS27')->assertExactJson(['wolny' => true, 'powod' => null]);

        $this->visit('POST', '/panel/kod', ['kod' => 'HCDS27'])->assertRedirect('/panel');
        self::assertSame('Kod nie może wyglądać jak Identyfikator Partnera. Wpisz inny.', $this->codeError());
        $this->visit('POST', '/panel/kod', ['kod' => 'pnb12'])->assertRedirect('/panel');
        self::assertSame('Kod nie może wyglądać jak Identyfikator Partnera. Wpisz inny.', $this->codeError());
        self::assertSame(0, DiscountCode::query()->count());

        // Nowy prefiks z ustawień Biura obowiązuje od razu.
        app(Settings::class)->set('identifier_prefix', 'DIET');
        $this->check('DIET3')->assertExactJson(['wolny' => false, 'powod' => 'identyfikator']);
    }

    public function test_pending_proposal_can_be_corrected_in_place(): void
    {
        $partner = $this->loggedIn();
        $this->visit('POST', '/panel/kod', ['kod' => 'ANNA5']);
        $this->check('ANNA5')->assertExactJson(['wolny' => false, 'powod' => 'bez_zmian']);

        $this->visit('POST', '/panel/kod', ['kod' => 'ANNA6'])->assertRedirect('/panel');
        $code = DiscountCode::query()->sole();
        self::assertSame('ANNA6', $code->code);
        self::assertSame(DiscountCodeStatus::Proponowany, $code->status);

        $code->forceFill(['status' => DiscountCodeStatus::DoPoprawy, 'office_reason' => 'Kod wprowadza w błąd.'])->save();
        $this->visit('GET', '/panel')->assertSee('Do poprawy')->assertSee('Biuro PNB Premium Club prosi o inny kod.')->assertSee('Kod wprowadza w błąd.');

        $this->visit('POST', '/panel/kod', ['kod' => 'NOWAK7'])->assertRedirect('/panel');
        $code->refresh();
        self::assertSame('NOWAK7', $code->code);
        self::assertSame(DiscountCodeStatus::Proponowany, $code->status);
        self::assertNull($code->office_reason);
        self::assertSame(1, $partner->discountCodes()->count());
        $audit = AuditLogEntry::query()->where('action', 'partner.code_updated')->latest('id')->first();
        self::assertSame(['code' => 'ANNA6', 'status' => 'do_poprawy', 'office_reason' => 'Kod wprowadza w błąd.'], $audit->changes['before']);
    }

    public function test_active_code_shows_copy_instruction_and_identifier_and_allows_a_change_request(): void
    {
        $partner = $this->loggedIn(['identifier' => 'PC_027', 'identifier_number' => 27, 'profile_status' => 'zatwierdzony']);
        $this->giveCode($partner, 'ANNA5');

        $this->visit('GET', '/panel')->assertOk()
            ->assertSee('Działa')
            ->assertSee('data-copy="ANNA5"', false)
            ->assertSee('Kopiuj kod')
            ->assertSee('Instrukcja dla pacjenta')
            ->assertSee('PC_027')
            ->assertSee('Pod tym identyfikatorem jesteś w rankingu.')
            ->assertSee('Poproś o zmianę kodu')
            ->assertSee('Uzupełnij dane do rozliczeń');

        $this->visit('POST', '/panel/kod', ['kod' => 'ANNA5'])->assertRedirect('/panel');
        self::assertSame('Ten kod jest już zajęty. Wpisz inny.', $this->codeError());

        $this->visit('POST', '/panel/kod', ['kod' => 'nowak7'])->assertRedirect('/panel');
        $change = DiscountCode::query()->where('code', 'NOWAK7')->sole();
        self::assertSame(DiscountCodeKind::Zmiana, $change->kind);
        self::assertSame(DiscountCodeStatus::Proponowany, $change->status);
        self::assertSame(DiscountCodeStatus::Aktywny, DiscountCode::query()->where('code', 'ANNA5')->sole()->status);
        self::assertSame(['code' => 'NOWAK7', 'kind' => 'zmiana', 'replaces' => 'ANNA5'], AuditLogEntry::query()->where('action', 'partner.code_change_requested')->sole()->changes);

        $this->visit('GET', '/panel')->assertSee('Prośba o zmianę kodu wysłana do Biura PNB Premium Club.')->assertSee('Prośba o zmianę kodu na NOWAK7 czeka na zatwierdzenie')->assertSee('data-copy="ANNA5"', false);

        // Druga prośba poprawia tę samą propozycję zmiany.
        $this->visit('POST', '/panel/kod', ['kod' => 'NOWAK8']);
        self::assertSame(2, $partner->discountCodes()->count());
        self::assertSame('NOWAK8', $change->fresh()->code);
    }

    private function approveForShop(DiscountCode $code): void
    {
        $task = new OfficeTask(['type' => OfficeTaskType::ZalozKodWSklepie, 'payload' => ['code' => $code->code]]);
        $task->subject()->associate($code);
        $task->save();
    }

    public function test_first_code_approved_by_the_office_shows_set_up_in_shop_instead_of_the_form(): void
    {
        $partner = $this->loggedIn(['identifier' => 'PC_027', 'identifier_number' => 27, 'profile_status' => 'zatwierdzony']);
        $code = $this->giveCode($partner, 'ANNA5', DiscountCodeStatus::Proponowany);
        $this->approveForShop($code);

        $html = (string) $this->visit('GET', '/panel')->assertOk()->getContent();

        self::assertStringContainsString('<span class="hc-badge">Zakładany w sklepie</span>', $html);
        self::assertStringContainsString('ANNA5', $html);
        self::assertStringContainsString('Biuro PNB Premium Club zatwierdziło Twój kod i zakłada go w sklepie PRO-NOO-BIOTICS.', $html);
        self::assertStringNotContainsString('action="/panel/kod"', $html);
        self::assertStringNotContainsString('Czeka na zatwierdzenie', $html);
        self::assertStringNotContainsString('Zapisz poprawiony kod', $html);
    }

    public function test_approved_change_shows_set_up_in_shop_and_keeps_the_current_code(): void
    {
        $partner = $this->loggedIn(['identifier' => 'PC_027', 'identifier_number' => 27, 'profile_status' => 'zatwierdzony']);
        $this->giveCode($partner, 'ANNA5');
        $change = $this->giveCode($partner, 'NOWAK7', DiscountCodeStatus::Proponowany, DiscountCodeKind::Zmiana);
        $this->approveForShop($change);

        $html = (string) $this->visit('GET', '/panel')->assertOk()->getContent();

        self::assertStringContainsString('data-copy="ANNA5"', $html);
        self::assertStringContainsString('Biuro PNB Premium Club zatwierdziło nowy kod NOWAK7 i zakłada go w sklepie PRO-NOO-BIOTICS. Do tego czasu działa obecny kod.', $html);
        self::assertStringContainsString('<span class="hc-badge">Zakładany w sklepie</span>', $html);
        self::assertStringNotContainsString('action="/panel/kod"', $html);
        self::assertStringNotContainsString('czeka na zatwierdzenie', $html);
    }

    public function test_cancelled_setup_lets_the_partner_correct_the_code_again(): void
    {
        $partner = $this->loggedIn(['profile_status' => 'zatwierdzony']);
        $code = $this->giveCode($partner, 'ANNA5', DiscountCodeStatus::Proponowany);
        $task = new OfficeTask(['type' => OfficeTaskType::ZalozKodWSklepie, 'payload' => ['code' => 'ANNA5', 'cancelled' => true]]);
        $task->subject()->associate($code);
        $task->save();

        $this->visit('GET', '/panel')->assertOk()->assertSee('Czeka na zatwierdzenie')->assertSee('action="/panel/kod"', false)->assertDontSee('Zakładany w sklepie');
    }

    public function test_unique_index_race_ends_with_a_friendly_message(): void
    {
        $other = $this->makePartner();
        $this->loggedIn();
        // Inny Partner zapisuje ten sam kod między sprawdzeniem a zapisem.
        DiscountCode::creating(static function (DiscountCode $code) use ($other): void {
            DB::table('discount_codes')->insert(['partner_id' => $other->id, 'code' => $code->code, 'kind' => 'pierwszy', 'status' => 'proponowany', 'created_at' => now(), 'updated_at' => now()]);
        });

        $this->visit('POST', '/panel/kod', ['kod' => 'WYSCIG1'])->assertRedirect('/panel');
        DiscountCode::flushEventListeners();

        self::assertSame('Ten kod jest już zajęty. Wpisz inny.', $this->codeError());
        self::assertSame(0, DiscountCode::query()->count());
    }

    public function test_dashboard_cards_for_stage_c_are_marked_in_preparation(): void
    {
        $this->loggedIn();

        $html = (string) $this->visit('GET', '/panel')->getContent();

        foreach (['Biblioteka Wiedzy i Przypadków', 'Piątkowa Klinika PNB', 'Trudne Przypadki', 'E-mail konsultacyjny'] as $title) {
            self::assertStringContainsString('<h3 class="hc-h3">' . $title . '</h3>', $html);
        }
        // Prognoza i Moje miejsce działają od iteracji 3 etapu C (z rankingu miesiąca).
        self::assertStringContainsString('<h2 id="prognoza-tytul" class="hc-h3">Prognoza</h2>', $html);
        self::assertStringContainsString('<h2 id="miejsce-tytul" class="hc-h3">Moje miejsce</h2>', $html);
        // Od etapu C "Moje punkty" i "Moja prowizja" pokazują dane z księgi, a Biblioteka i Klinika mają linki.
        self::assertStringContainsString('<h2 id="punkty-tytul" class="hc-h3">Moje punkty</h2>', $html);
        self::assertStringContainsString('<h2 id="prowizja-tytul" class="hc-h3">Moja prowizja</h2>', $html);
        self::assertSame(2, substr_count($html, '<span class="hc-badge">W przygotowaniu</span>'));
        self::assertStringContainsString('<a class="hc-link" href="/panel/klinika">', $html);
        self::assertStringContainsString('<a class="hc-link" href="/panel/biblioteka">', $html);
        // Dokumenty programu działają od etapu B: karta z linkiem zamiast "w przygotowaniu".
        self::assertStringContainsString('<h2 id="dokumenty-tytul" class="hc-h3">Dokumenty programu</h2>', $html);
        self::assertStringNotContainsString('data-card="dokumenty"', $html);
        self::assertSame(1, substr_count($html, 'Dostępne od poziomu Active Specialist.'));
        self::assertStringContainsString('Registered Partner', $html);
        self::assertSame(1, substr_count($html, '<h1'));
        self::assertDoesNotMatchRegularExpression('/[\x{2013}\x{2014}]|\bklub/iu', strip_tags($html));
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function lockedProfiles(): iterable
    {
        yield 'odrzucony' => [['profile_status' => 'odrzucony']];
        yield 'zamkniety' => [['profile_status' => 'zamkniety']];
        yield 'wykluczony' => [['excluded' => true, 'profile_status' => 'zatwierdzony']];
    }

    #[DataProvider('lockedProfiles')]
    public function test_locked_profile_sees_only_the_information_screen(array $attributes): void
    {
        $partner = $this->loggedIn($attributes);
        $this->giveCode($partner, 'ANNA5');

        $this->visit('GET', '/panel')->assertOk()
            ->assertSee('Panel Partnera jest niedostępny')
            ->assertSee('+48 531 198 828')
            ->assertSee('sekretariat@pro-noo-biotics.com')
            ->assertDontSee('ANNA5')
            ->assertDontSee('Ustawienia konta')
            ->assertSee('Wyloguj się');
        $this->visit('GET', '/panel/ustawienia')->assertRedirect('/panel');
        $this->visit('GET', '/panel/rozliczenia')->assertRedirect('/panel');
        $this->visit('POST', '/panel/kod', ['kod' => 'NOWAK7'])->assertRedirect('/panel');
        $this->check('NOWAK7')->assertForbidden();
        $this->visit('POST', '/panel/wyloguj')->assertRedirect('/panel');

        self::assertSame(1, DiscountCode::query()->count());
    }
}
