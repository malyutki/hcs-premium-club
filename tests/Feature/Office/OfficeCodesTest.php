<?php

declare(strict_types=1);

namespace Tests\Feature\Office;

use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Partners\Domain\DiscountCodeKind;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Domain\ProfileStatus;
use App\Modules\SharedKernel\Application\Settings;
use App\Modules\SharedKernel\Domain\AuditLogEntry;
use App\Modules\SharedKernel\Infrastructure\Mail\TemplateMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Office\Concerns\BrowsesOffice;
use Tests\TestCase;

final class OfficeCodesTest extends TestCase
{
    use BrowsesOffice;
    use RefreshDatabase;

    private const string SHOP_SETTING = '„Kwota za sztukę: 0,39 zł na każdym shocie i 0,90 zł na każdym z pozostałych produktów, zestawy bez zniżki, nie łączy się z innymi kodami”';

    private OfficeUser $user;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->user = $this->makeOfficeUser(['name' => 'Ewa Biuro']);
        $this->loginOffice($this->user);
    }

    // T3 (część HCDS): Biuro zatwierdza profil i kod; kod działa dopiero po założeniu w sklepie; Partner dostaje e-mail.
    public function test_profile_and_code_approval_activates_the_code_only_after_the_shop_task(): void
    {
        $anna = $this->makePartner(['imie_nazwisko' => 'Anna Nowak']);
        $this->login($anna, 'p');
        $this->visit('POST', '/panel/kod', ['kod' => 'anna5'], 'p')->assertRedirect('/panel');
        $code = $anna->discountCodes()->sole();

        $this->office('GET', '/biuro/kody')->assertOk()->assertSee('ANNA5');
        $this->office('POST', '/biuro/kody/' . $code->id . '/zatwierdz')
            ->assertSessionHas('biuro_error', 'Nie można zatwierdzić kodu ANNA5: najpierw zatwierdź profil Partnera.');
        self::assertSame(0, OfficeTask::query()->count());

        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/zatwierdz');
        $this->office('POST', '/biuro/kody/' . $code->id . '/zatwierdz')->assertSessionHas('biuro_status');

        $task = OfficeTask::query()->sole();
        self::assertSame(OfficeTaskType::ZalozKodWSklepie, $task->type);
        self::assertSame(DiscountCodeStatus::Proponowany, $code->fresh()->status);
        self::assertNull($code->fresh()->approved_at);
        Mail::assertNotQueued(TemplateMail::class, static fn (TemplateMail $m): bool => $m->templateKey === 'kod_dziala');

        $this->office('GET', '/biuro/zadania')->assertOk()
            ->assertSee('Załóż kod w sklepie PNB')
            ->assertSee(self::SHOP_SETTING)
            ->assertSee('kod założony w sklepie PNB');

        // Bez zaznaczenia potwierdzenia zadanie zostaje otwarte.
        $this->office('POST', '/biuro/zadania/' . $task->id . '/wykonane', [])->assertSessionHasErrors('potwierdzenie', null, 'zadanie_' . $task->id);
        self::assertNull($task->fresh()->done_at);

        $this->office('POST', '/biuro/zadania/' . $task->id . '/wykonane', ['potwierdzenie' => '1'])
            ->assertSessionHas('biuro_status', 'Zadanie odhaczone. Kod ANNA5 działa, a Partner dostanie e-mail „Twój kod działa”.');

        $fresh = $code->fresh();
        self::assertSame(DiscountCodeStatus::Aktywny, $fresh->status);
        self::assertNotNull($fresh->shop_confirmed_at);
        self::assertNotNull($fresh->approved_at);
        self::assertNotNull($task->fresh()->done_at);
        self::assertSame($this->user->id, $task->fresh()->done_by);
        Mail::assertQueued(TemplateMail::class, static fn (TemplateMail $m): bool => $m->templateKey === 'kod_dziala'
            && $m->hasTo($anna->email)
            && $m->values['kod'] === 'ANNA5'
            && $m->values['identyfikator'] === 'PC_001');
        self::assertTrue(AuditLogEntry::query()->where('action', 'office.code_activated')->exists());
        self::assertTrue(AuditLogEntry::query()->where('action', 'office.task_done')->exists());

        $this->visit('GET', '/panel', [], 'p')->assertSee('ANNA5')->assertSee('PC_001')->assertSee('Działa');
    }

    public function test_code_cannot_be_approved_without_a_verified_email(): void
    {
        $anna = $this->makePartner(['profile_status' => ProfileStatus::Zatwierdzony, 'email_verified_at' => null]);
        $code = $this->giveCode($anna, 'ANNA5', DiscountCodeStatus::Proponowany);

        $this->office('POST', '/biuro/kody/' . $code->id . '/zatwierdz')->assertSessionHas('biuro_error', 'Nie można zatwierdzić kodu ANNA5: adres e-mail Partnera nie jest potwierdzony.');
        self::assertSame(0, OfficeTask::query()->count());
    }

    public function test_partner_cannot_change_a_code_that_is_being_set_up_in_the_shop(): void
    {
        $anna = $this->approvedPartner();
        $code = $this->giveCode($anna, 'ANNA5', DiscountCodeStatus::Proponowany);
        $this->office('POST', '/biuro/kody/' . $code->id . '/zatwierdz');

        $this->login($anna, 'p');
        $this->visit('POST', '/panel/kod', ['kod' => 'INNY5'], 'p')->assertSessionHasErrors('kod', null, 'kod');

        self::assertSame('ANNA5', $code->fresh()->code);
        $this->office('POST', '/biuro/kody/' . $code->id . '/zatwierdz')->assertSessionHas('biuro_error', 'Kod ANNA5 jest już zatwierdzony i czeka na założenie w sklepie.');
        self::assertSame(1, OfficeTask::query()->count());
    }

    public function test_send_back_requires_a_reason_and_sends_fix_your_code(): void
    {
        $anna = $this->approvedPartner(['imie_nazwisko' => 'Anna Nowak']);
        $code = $this->giveCode($anna, 'ANNA5', DiscountCodeStatus::Proponowany);

        $this->office('POST', '/biuro/kody/' . $code->id . '/popraw', [])->assertSessionHasErrors('powod', null, 'popraw_' . $code->id);
        self::assertSame(DiscountCodeStatus::Proponowany, $code->fresh()->status);

        $this->office('POST', '/biuro/kody/' . $code->id . '/popraw', ['powod' => 'Kod wprowadza w błąd.'])->assertSessionHas('biuro_status');

        self::assertSame(DiscountCodeStatus::DoPoprawy, $code->fresh()->status);
        self::assertSame('Kod wprowadza w błąd.', $code->fresh()->office_reason);
        Mail::assertQueued(TemplateMail::class, static fn (TemplateMail $m): bool => $m->templateKey === 'popraw_kod'
            && $m->hasTo($anna->email) && $m->values['kod'] === 'ANNA5' && $m->values['powod'] === 'Kod wprowadza w błąd.');

        // Partner wpisuje nowy kod; ten sam wiersz wraca do Biura.
        $this->login($anna, 'p');
        $this->visit('GET', '/panel', [], 'p')->assertSee('Kod wprowadza w błąd.');
        $this->visit('POST', '/panel/kod', ['kod' => 'NOWAK5'], 'p');
        self::assertSame('NOWAK5', $code->fresh()->code);
        self::assertSame(DiscountCodeStatus::Proponowany, $code->fresh()->status);
    }

    public function test_sending_back_an_approved_code_cancels_its_shop_task(): void
    {
        $anna = $this->approvedPartner();
        $code = $this->giveCode($anna, 'ANNA5', DiscountCodeStatus::Proponowany);
        $this->office('POST', '/biuro/kody/' . $code->id . '/zatwierdz');
        $task = OfficeTask::query()->sole();

        $this->office('POST', '/biuro/kody/' . $code->id . '/popraw', ['powod' => 'Kod jest już w sklepie.']);

        self::assertNotNull($task->fresh()->done_at);
        self::assertTrue($task->fresh()->isCancelled());
        $this->office('POST', '/biuro/zadania/' . $task->id . '/wykonane', ['potwierdzenie' => '1'])->assertSessionHas('biuro_error');
        self::assertSame(DiscountCodeStatus::DoPoprawy, $code->fresh()->status);
    }

    public function test_change_request_needs_both_shop_tasks_before_switching_codes(): void
    {
        $anna = $this->approvedPartner();
        $old = $this->giveCode($anna, 'ANNA5');
        $this->login($anna, 'p');
        $this->visit('POST', '/panel/kod', ['kod' => 'NOWAK5'], 'p');
        $new = $anna->discountCodes()->where('code', 'NOWAK5')->sole();
        self::assertSame(DiscountCodeKind::Zmiana, $new->kind);

        $this->office('GET', '/biuro/kody')->assertSee('NOWAK5')->assertSee('Zastępuje kod')->assertSee('ANNA5');
        $this->office('POST', '/biuro/kody/' . $new->id . '/zatwierdz')->assertSessionHas('biuro_status');

        $setup = OfficeTask::query()->where('type', OfficeTaskType::ZalozKodWSklepie)->sole();
        $shutdown = OfficeTask::query()->where('type', OfficeTaskType::WylaczKodWSklepie)->sole();
        self::assertTrue($setup->subject->is($new));
        self::assertTrue($shutdown->subject->is($old));
        $this->office('GET', '/biuro/zadania')->assertSee('stary kod ANNA5, nowy kod NOWAK5');

        $this->office('POST', '/biuro/zadania/' . $setup->id . '/wykonane', ['potwierdzenie' => '1'])
            ->assertSessionHas('biuro_status', 'Zadanie odhaczone. Zmiana kodu skończy się po odhaczeniu drugiego zadania.');
        self::assertSame(DiscountCodeStatus::Aktywny, $old->fresh()->status);
        self::assertSame(DiscountCodeStatus::Proponowany, $new->fresh()->status);
        Mail::assertNotQueued(TemplateMail::class, static fn (TemplateMail $m): bool => $m->templateKey === 'kod_dziala');

        // W połowie zmiany Partner nie podmienia nowego kodu.
        $this->visit('POST', '/panel/kod', ['kod' => 'TRZECI5'], 'p')->assertSessionHasErrors('kod', null, 'kod');
        self::assertSame('NOWAK5', $new->fresh()->code);

        $this->office('POST', '/biuro/zadania/' . $shutdown->id . '/wykonane', ['potwierdzenie' => '1'])->assertSessionHas('biuro_status');

        self::assertSame(DiscountCodeStatus::Wylaczony, $old->fresh()->status);
        self::assertNotNull($old->fresh()->deactivated_at);
        self::assertSame(DiscountCodeStatus::Aktywny, $new->fresh()->status);
        Mail::assertQueued(TemplateMail::class, static fn (TemplateMail $m): bool => $m->templateKey === 'kod_dziala' && $m->values['kod'] === 'NOWAK5');
        self::assertSame('NOWAK5', $anna->fresh()->activeCode()?->code);
    }

    // Para, w której stary kod wyłączono jako pierwszy (tak można było przed automatem sklepu), nadal się kończy.
    public function test_a_change_whose_old_code_was_ticked_off_first_can_still_be_finished(): void
    {
        $anna = $this->approvedPartner();
        $old = $this->giveCode($anna, 'ANNA5');
        $new = $this->giveCode($anna, 'NOWAK5', DiscountCodeStatus::Proponowany, DiscountCodeKind::Zmiana);
        $this->office('POST', '/biuro/kody/' . $new->id . '/zatwierdz');

        $shutdown = OfficeTask::query()->where('type', OfficeTaskType::WylaczKodWSklepie)->sole();
        $setup = OfficeTask::query()->where('type', OfficeTaskType::ZalozKodWSklepie)->sole();
        $shutdown->forceFill(['done_at' => now(), 'done_by' => $this->user->id])->save();
        $this->office('POST', '/biuro/zadania/' . $setup->id . '/wykonane', ['potwierdzenie' => '1']);

        self::assertSame(DiscountCodeStatus::Wylaczony, $old->fresh()->status);
        self::assertSame(DiscountCodeStatus::Aktywny, $new->fresh()->status);
    }

    public function test_code_now_in_the_shop_list_is_refused_inside_the_approval(): void
    {
        $anna = $this->approvedPartner();
        $code = $this->giveCode($anna, 'ANNA5', DiscountCodeStatus::Proponowany);
        app(Settings::class)->set('shop_codes', ['ZIMA10', 'anna5']);

        $this->office('POST', '/biuro/kody/' . $code->id . '/zatwierdz')
            ->assertSessionHas('biuro_error', 'Kod ANNA5 jest już na liście kodów sklepu. Odeślij go do poprawy.');

        self::assertSame(0, OfficeTask::query()->count());
        self::assertSame(DiscountCodeStatus::Proponowany, $code->fresh()->status);
    }

    public function test_code_looking_like_an_identifier_after_a_prefix_change_is_refused(): void
    {
        $anna = $this->approvedPartner();
        $code = $this->giveCode($anna, 'PNB12', DiscountCodeStatus::Proponowany);
        app(Settings::class)->set('identifier_prefix', 'PNB');

        $this->office('POST', '/biuro/kody/' . $code->id . '/zatwierdz')
            ->assertSessionHas('biuro_error', 'Kod PNB12 wygląda jak Identyfikator Partnera. Odeślij go do poprawy.');
        self::assertSame(0, OfficeTask::query()->count());
    }

    public function test_unique_violation_during_approval_shows_a_friendly_message(): void
    {
        $anna = $this->approvedPartner();
        $code = $this->giveCode($anna, 'ANNA5', DiscountCodeStatus::Proponowany);
        // Unikalny indeks rozstrzyga równoległe zapisy: tu wymuszamy go wyzwalaczem przy zapisie zadania.
        \Illuminate\Support\Facades\DB::statement("CREATE TRIGGER zadanie_konflikt BEFORE INSERT ON office_tasks BEGIN SELECT RAISE(ABORT, 'UNIQUE constraint failed: discount_codes.code'); END");

        $this->office('POST', '/biuro/kody/' . $code->id . '/zatwierdz')
            ->assertSessionHas('biuro_error', 'Kod ANNA5 jest już zajęty. Odeślij go do poprawy.');
        self::assertSame(DiscountCodeStatus::Proponowany, $code->fresh()->status);
    }

    public function test_tasks_screen_lists_open_tasks_by_type_and_who_ticked_them(): void
    {
        $anna = $this->approvedPartner(['imie_nazwisko' => 'Anna Nowak']);
        $this->giveCode($anna, 'ANNA5');
        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/wykluczenie', ['wykluczenie' => '1']);
        $ewa = $this->makePartner(['imie_nazwisko' => 'Ewa Kowalska']);
        $this->login($ewa, 'p');
        $this->visit('POST', '/panel/ustawienia/usuniecie', ['potwierdzenie' => '1'], 'p');

        $response = $this->office('GET', '/biuro/zadania')->assertOk();
        $response->assertSeeInOrder(['Załóż kod w sklepie PNB', 'Wyłącz kod w sklepie PNB', 'ANNA5', 'Anna Nowak', 'Prośby o usunięcie konta', 'Ewa Kowalska']);

        $deletion = OfficeTask::query()->where('type', OfficeTaskType::ProsbaOUsuniecie)->sole();
        $this->office('POST', '/biuro/zadania/' . $deletion->id . '/wykonane', ['potwierdzenie' => '1'])->assertSessionHas('biuro_status', 'Zadanie odhaczone.');
        $this->office('GET', '/biuro/zadania')->assertSee('Ostatnio odhaczone')->assertSee('Ewa Biuro, ');
        self::assertSame($this->user->id, $deletion->fresh()->done_by);
    }

    /** @param array<string, mixed> $attributes */
    private function approvedPartner(array $attributes = []): Partner
    {
        static $number = 0;
        $number++;

        return $this->makePartner(array_merge([
            'profile_status' => ProfileStatus::Zatwierdzony,
            'identifier' => Partner::identifierFor('PC_', 100 + $number),
            'identifier_number' => 100 + $number,
        ], $attributes));
    }
}
