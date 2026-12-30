<?php

declare(strict_types=1);

namespace Tests\Feature\Office;

use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeKind;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Domain\ProfileStatus;
use App\Modules\SharedKernel\Infrastructure\Mail\TemplateMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Office\Concerns\BrowsesOffice;
use Tests\TestCase;

// Częściowo wykonane zakładanie kodu (pierwszy kod albo para zadań przy zmianie kodu): po odhaczeniu któregokolwiek
// zadania kodu nie można odesłać do poprawy, wyłączenie konta zostawia zadanie "wyłącz" dla każdego kodu, który jest
// albo może być w sklepie, a odhaczenie zadania nigdy nie zgłasza sukcesu bez skutku.
final class OfficeCodeSetupTest extends TestCase
{
    use BrowsesOffice;
    use RefreshDatabase;

    private const string STALE = 'Zadanie jest nieaktualne: propozycja kodu {kod} zmieniła się albo została odesłana. Sprawdź Kody.';

    private const string SEND_BACK_REFUSED = 'Kod {kod} jest już zakładany w sklepie (jedno z zadań jest odhaczone), więc nie można go odesłać do poprawy. Dokończ zadania w Zadaniach.';

    private OfficeUser $user;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->user = $this->makeOfficeUser(['name' => 'Ewa Biuro']);
        $this->loginOffice($this->user);
    }

    // (a) i (b): po odhaczeniu "załóż nowy" odesłanie jest odmówione i ukryte, a dokończenie pary działa.
    public function test_send_back_is_refused_and_hidden_once_the_new_code_is_in_the_shop(): void
    {
        [$anna, $old, $new, $setup, $shutdown] = $this->approvedChange();
        [$ticked, $other] = [$setup, $shutdown];
        $this->tick($ticked)->assertSessionHas('biuro_status', 'Zadanie odhaczone. Zmiana kodu skończy się po odhaczeniu drugiego zadania.');

        $this->office('GET', '/biuro/kody')->assertOk()->assertSee('NOWY22')
            ->assertDontSee('/biuro/kody/' . $new->id . '/popraw')
            ->assertDontSee('Odeślij kod do poprawy');
        $this->office('GET', '/biuro/partnerzy/' . $anna->id)->assertOk()->assertDontSee('/biuro/kody/' . $new->id . '/popraw');

        $this->office('POST', '/biuro/kody/' . $new->id . '/popraw', ['powod' => 'Jednak nie.'])
            ->assertSessionHas('biuro_error', strtr(self::SEND_BACK_REFUSED, ['{kod}' => 'NOWY22']));

        self::assertSame(DiscountCodeStatus::Proponowany, $new->fresh()->status);
        self::assertNull($new->fresh()->office_reason);
        self::assertSame(DiscountCodeStatus::Aktywny, $old->fresh()->status);
        self::assertNull($other->fresh()->done_at);
        self::assertFalse($ticked->fresh()->isCancelled());
        Mail::assertNotQueued(TemplateMail::class, static fn (TemplateMail $m): bool => $m->templateKey === 'popraw_kod');

        // Dokończenie pary: komunikat podaje nowy kod, który naprawdę zaczął działać.
        $this->tick($other)->assertSessionHas('biuro_status', 'Zadanie odhaczone. Kod NOWY22 działa, a Partner dostanie e-mail „Twój kod działa”.');
        self::assertSame(DiscountCodeStatus::Wylaczony, $old->fresh()->status);
        self::assertSame(DiscountCodeStatus::Aktywny, $new->fresh()->status);
        self::assertSame('NOWY22', $anna->fresh()->activeCode()?->code);
    }

    // Stary kod wyłącza się dopiero po założeniu nowego: do tego czasu nowy, którego sklep nie przyjął, można odesłać.
    public function test_the_old_code_cannot_be_ticked_off_before_the_new_one(): void
    {
        [, $old, $new, , $shutdown] = $this->approvedChange();

        $this->tick($shutdown)->assertSessionHas('biuro_error', 'Najpierw załóż nowy kod w sklepie i odhacz tamto zadanie. Stary kod STARY1 wyłącz dopiero potem.');

        self::assertNull($shutdown->fresh()->done_at);
        self::assertSame(DiscountCodeStatus::Aktywny, $old->fresh()->status);
        $this->office('POST', '/biuro/kody/' . $new->id . '/popraw', ['powod' => 'Kod jest zajęty w sklepie.'])->assertSessionHas('biuro_status');
        self::assertSame(DiscountCodeStatus::DoPoprawy, $new->fresh()->status);
    }

    public function test_send_back_before_any_task_is_done_cancels_both_tasks_and_unlocks_the_partner(): void
    {
        [$anna, $old, $new, $setup, $shutdown] = $this->approvedChange();
        $this->office('GET', '/biuro/kody')->assertSee('/biuro/kody/' . $new->id . '/popraw');

        $this->office('POST', '/biuro/kody/' . $new->id . '/popraw', ['powod' => 'Kod wprowadza w błąd.'])->assertSessionHas('biuro_status');

        self::assertTrue($setup->fresh()->isCancelled());
        self::assertTrue($shutdown->fresh()->isCancelled());
        self::assertSame(DiscountCodeStatus::DoPoprawy, $new->fresh()->status);
        self::assertSame(DiscountCodeStatus::Aktywny, $old->fresh()->status);
        self::assertFalse(OfficeTask::setupInProgress($new->fresh()));

        $this->login($anna, 'p');
        $this->visit('POST', '/panel/kod', ['kod' => 'TRZECI3'], 'p')->assertSessionHasNoErrors();
        self::assertSame('TRZECI3', $new->fresh()->code);
        self::assertSame(DiscountCodeStatus::Proponowany, $new->fresh()->status);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function shutdowns(): array
    {
        $cases = [];
        foreach (['wykluczenie', 'zamkniecie', 'usuniecie'] as $how) {
            foreach (['nic' => 'nic', 'załóż' => 'zaloz'] as $label => $first) {
                $cases[$how . ', odhaczone: ' . $label] = [$how, $first];
            }
        }

        return $cases;
    }

    // (c) i warianty: wyłączenie konta w każdym momencie zmiany kodu. Zadanie "wyłącz" dostaje każdy kod, który jest
    // albo może być w sklepie; żaden kod nie zostaje "aktywny" ani "proponowany"; zadania "załóż" nie czekają.
    #[DataProvider('shutdowns')]
    public function test_shutting_down_the_account_mid_change_leaves_a_shop_task_for_every_code_in_the_shop(string $how, string $first): void
    {
        [$anna, $old, $new, $setup, $shutdown] = $this->approvedChange();
        if ($first === 'zaloz') {
            $this->tick($setup);
        }

        $this->shutDown($anna, $how);

        $old = $old->fresh();
        $new = $new->fresh();
        self::assertSame(DiscountCodeStatus::Wylaczony, $old->status);
        self::assertNotSame(DiscountCodeStatus::Aktywny, $new->status);
        self::assertNotSame(DiscountCodeStatus::Proponowany, $new->status);
        self::assertSame(0, DiscountCode::query()->where('status', DiscountCodeStatus::Aktywny)->count());
        self::assertSame(0, OfficeTask::query()->where('type', OfficeTaskType::ZalozKodWSklepie)->whereNull('done_at')->count());

        // Kody, które są albo mogą być w sklepie: stary; nowy, gdy ktoś go założył.
        $expected = ['STARY1'];
        if ($first === 'zaloz') {
            $expected[] = 'NOWY22';
        }
        sort($expected);
        $open = OfficeTask::query()->where('type', OfficeTaskType::WylaczKodWSklepie)->whereNull('done_at')->orderBy('id')->get();
        self::assertSame($expected, $open->map(static fn (OfficeTask $task): string => $task->payload['code'])->sort()->values()->all());
        foreach ($open as $task) {
            self::assertArrayNotHasKey('replacement_code_id', $task->payload);
            self::assertTrue($task->subject->is($task->payload['code'] === 'STARY1' ? $old : $new));
        }

        // Każde otwarte zadanie "wyłącz" odhacza się zwykłym "Zadanie odhaczone" i niczego nie uruchamia.
        foreach ($open as $task) {
            $this->tick($task)->assertSessionHas('biuro_status', 'Zadanie odhaczone.');
        }
        self::assertSame(0, DiscountCode::query()->where('status', DiscountCodeStatus::Aktywny)->count());
        Mail::assertNotQueued(TemplateMail::class, static fn (TemplateMail $m): bool => $m->templateKey === 'kod_dziala');

        // Pozostałe zadania pary nie zgłaszają sukcesu bez skutku.
        foreach ([$setup, $shutdown] as $task) {
            $fresh = $task->fresh();
            if (! $fresh->isDone()) {
                self::fail('Zadanie pary zostało otwarte: ' . $fresh->type->value);
            }
            $this->tick($fresh)->assertSessionHas('biuro_error', 'To zadanie jest już odhaczone.');
        }
    }

    /** @return array<string, array{0: string}> */
    public static function shutdownRoutes(): array
    {
        return ['wykluczenie' => ['wykluczenie'], 'zamkniecie' => ['zamkniecie'], 'usuniecie' => ['usuniecie']];
    }

    // Pierwszy kod: zatwierdzony, ale niezałożony kod znika bez zadania "wyłącz"; założony działa i dostaje zadanie "wyłącz".
    #[DataProvider('shutdownRoutes')]
    public function test_first_code_shutdown_before_and_after_the_shop_task(string $how): void
    {
        $anna = $this->approvedPartner();
        $pending = $this->giveCode($anna, 'ANNA5', DiscountCodeStatus::Proponowany);
        $this->office('POST', '/biuro/kody/' . $pending->id . '/zatwierdz');
        $setup = OfficeTask::query()->sole();

        $this->shutDown($anna, $how);

        self::assertSame(DiscountCodeStatus::Odrzucony, $pending->fresh()->status);
        self::assertTrue($setup->fresh()->isCancelled());
        self::assertSame(0, OfficeTask::query()->whereNull('done_at')->where('type', '!=', OfficeTaskType::ProsbaOUsuniecie)->count());
        $this->tick($setup)->assertSessionHas('biuro_error', 'To zadanie jest już odhaczone.');

        $ewa = $this->approvedPartner();
        $code = $this->giveCode($ewa, 'EWA55', DiscountCodeStatus::Proponowany);
        $this->office('POST', '/biuro/kody/' . $code->id . '/zatwierdz');
        $this->tick(OfficeTask::query()->where('subject_id', $code->id)->sole())->assertSessionHas('biuro_status', 'Zadanie odhaczone. Kod EWA55 działa, a Partner dostanie e-mail „Twój kod działa”.');

        // Działający pierwszy kod nie czeka już na Biuro: odesłanie jest odmówione.
        $this->office('POST', '/biuro/kody/' . $code->id . '/popraw', ['powod' => 'x'])->assertSessionHas('biuro_error', 'Kod EWA55 nie czeka na zatwierdzenie.');

        $this->shutDown($ewa, $how);
        self::assertSame(DiscountCodeStatus::Wylaczony, $code->fresh()->status);
        $open = OfficeTask::query()->where('type', OfficeTaskType::WylaczKodWSklepie)->whereNull('done_at')->sole();
        self::assertSame('EWA55', $open->payload['code']);
    }

    public function test_first_code_sent_back_after_approval_unlocks_the_partner(): void
    {
        $anna = $this->approvedPartner();
        $code = $this->giveCode($anna, 'ANNA5', DiscountCodeStatus::Proponowany);
        $this->office('POST', '/biuro/kody/' . $code->id . '/zatwierdz');
        self::assertTrue(OfficeTask::setupInProgress($code->fresh()));

        $this->office('POST', '/biuro/kody/' . $code->id . '/popraw', ['powod' => 'Kod jest już w sklepie.'])->assertSessionHas('biuro_status');

        self::assertFalse(OfficeTask::setupInProgress($code->fresh()));
        $this->login($anna, 'p');
        $this->visit('POST', '/panel/kod', ['kod' => 'NOWAK5'], 'p')->assertSessionHasNoErrors();
        self::assertSame('NOWAK5', $code->fresh()->code);
        $this->office('POST', '/biuro/kody/' . $code->id . '/zatwierdz')->assertSessionHas('biuro_status');
        self::assertTrue(OfficeTask::setupInProgress($code->fresh()));
    }

    // Rozjechany stan (np. sprzed poprawki): nowy kod odesłany mimo odhaczonego "załóż". Partner nie jest zablokowany,
    // a odhaczenie "wyłącz stary" nie zgłasza, że cokolwiek działa.
    public function test_ticking_a_task_whose_codes_left_the_expected_state_is_stale_and_changes_nothing(): void
    {
        [$anna, $old, $new, $setup, $shutdown] = $this->approvedChange();
        $this->tick($setup);
        $new->forceFill(['status' => DiscountCodeStatus::DoPoprawy, 'office_reason' => 'Odesłany.'])->save();

        self::assertFalse(OfficeTask::setupInProgress($new->fresh()));
        $this->tick($shutdown)->assertSessionHas('biuro_error', strtr(self::STALE, ['{kod}' => 'STARY1']));
        self::assertNull($shutdown->fresh()->done_at);
        self::assertSame(DiscountCodeStatus::Aktywny, $old->fresh()->status);
        self::assertSame(DiscountCodeStatus::DoPoprawy, $new->fresh()->status);
        Mail::assertNotQueued(TemplateMail::class, static fn (TemplateMail $m): bool => $m->templateKey === 'kod_dziala');

        $this->login($anna, 'p');
        $this->visit('POST', '/panel/kod', ['kod' => 'TRZECI3'], 'p')->assertSessionHasNoErrors();
        self::assertSame('TRZECI3', $new->fresh()->code);
    }

    public function test_ticking_the_new_code_task_after_the_old_code_left_the_shop_otherwise_is_stale(): void
    {
        [, $old, $new, $setup, $shutdown] = $this->approvedChange();
        // Stary kod wyłączony poza parą (zadanie "wyłącz" nadal czeka na nowy kod).
        $old->forceFill(['status' => DiscountCodeStatus::Wylaczony])->save();

        $this->tick($setup)->assertSessionHas('biuro_error', strtr(self::STALE, ['{kod}' => 'NOWY22']));
        $this->tick($shutdown)->assertSessionHas('biuro_error', strtr(self::STALE, ['{kod}' => 'STARY1']));
        self::assertNull($setup->fresh()->done_at);
        self::assertSame(DiscountCodeStatus::Proponowany, $new->fresh()->status);
        self::assertSame(0, DiscountCode::query()->where('status', DiscountCodeStatus::Aktywny)->count());
    }

    public function test_ticking_a_change_task_whose_pair_was_cancelled_is_stale(): void
    {
        [, $old, $new, $setup, $shutdown] = $this->approvedChange();
        $shutdown->forceFill(['payload' => array_merge($shutdown->payload, ['cancelled' => true]), 'done_at' => now()])->save();

        $this->tick($setup)->assertSessionHas('biuro_error', strtr(self::STALE, ['{kod}' => 'NOWY22']));
        self::assertSame(DiscountCodeStatus::Proponowany, $new->fresh()->status);
        self::assertSame(DiscountCodeStatus::Aktywny, $old->fresh()->status);
    }

    /** @return array{0: Partner, 1: DiscountCode, 2: DiscountCode, 3: OfficeTask, 4: OfficeTask} */
    private function approvedChange(): array
    {
        $anna = $this->approvedPartner(['imie_nazwisko' => 'Anna Nowak']);
        $old = $this->giveCode($anna, 'STARY1');
        $new = $this->giveCode($anna, 'NOWY22', DiscountCodeStatus::Proponowany, DiscountCodeKind::Zmiana);
        $this->office('POST', '/biuro/kody/' . $new->id . '/zatwierdz')->assertSessionHas('biuro_status');

        return [
            $anna,
            $old,
            $new,
            OfficeTask::query()->where('type', OfficeTaskType::ZalozKodWSklepie)->sole(),
            OfficeTask::query()->where('type', OfficeTaskType::WylaczKodWSklepie)->sole(),
        ];
    }

    private function tick(OfficeTask $task): \Illuminate\Testing\TestResponse
    {
        return $this->office('POST', '/biuro/zadania/' . $task->id . '/wykonane', ['potwierdzenie' => '1']);
    }

    private function shutDown(Partner $partner, string $how): void
    {
        $response = match ($how) {
            'wykluczenie' => $this->office('POST', '/biuro/partnerzy/' . $partner->id . '/wykluczenie', ['wykluczenie' => '1']),
            'zamkniecie' => $this->office('POST', '/biuro/partnerzy/' . $partner->id . '/zamknij', ['potwierdzenie' => '1']),
            'usuniecie' => $this->office('POST', '/biuro/partnerzy/' . $partner->id . '/usun', ['potwierdzenie' => (string) $partner->identifier]),
        };
        $response->assertSessionHas('biuro_status');
    }

    /** @param array<string, mixed> $attributes */
    private function approvedPartner(array $attributes = []): Partner
    {
        static $number = 0;
        $number++;

        return $this->makePartner(array_merge([
            'profile_status' => ProfileStatus::Zatwierdzony,
            'identifier' => Partner::identifierFor('PC_', 300 + $number),
            'identifier_number' => 300 + $number,
        ], $attributes));
    }
}
