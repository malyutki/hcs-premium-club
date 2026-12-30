<?php

declare(strict_types=1);

namespace Tests\Feature\Office;

use App\Modules\Academy\Domain\AcademyWaitlistEntry;
use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Partners\Application\CodeAvailability;
use App\Modules\Partners\Domain\CodeVerdict;
use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Domain\ProfileStatus;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Domain\AuditLogEntry;
use App\Modules\SharedKernel\Infrastructure\Mail\TemplateMail;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Office\Concerns\BrowsesOffice;
use Tests\TestCase;

final class OfficePersonDataTest extends TestCase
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

    public function test_person_export_contains_everything_and_is_logged(): void
    {
        [$anna] = $this->annaWithEverything();

        $response = $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/dane')->assertOk();

        self::assertSame('attachment; filename="dane-PC_001-' . now()->timezone('Europe/Warsaw')->format('Y-m-d') . '.json"', $response->headers->get('Content-Disposition'));
        self::assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $data = json_decode((string) $response->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('anna@example.com', $data['konto']['email']);
        self::assertSame('Anna Nowak', $data['konto']['imie_nazwisko']);
        self::assertSame('facebook', $data['konto']['utm']['source']);
        self::assertSame('5260250995', $data['dane_do_rozliczen']['nip']);
        self::assertSame(['ANNA5', 'NOWA5'], array_column($data['kody'], 'kod'));
        self::assertSame('3 z 07.10.2026', $data['zgody']['regulamin_wersja']);
        self::assertNotNull($data['zgody']['oswiadczenie_apz']);
        self::assertSame('Kraków', $data['lista_akademii'][0]['miasto']);
        self::assertContains('partner.registered', array_column($data['dziennik'], 'co'));
        self::assertContains('partner.code_proposed', array_column($data['dziennik'], 'co'));
        self::assertArrayNotHasKey('password', $data['konto']);

        $entry = AuditLogEntry::query()->where('action', 'office.person_exported')->sole();
        self::assertSame($this->user->id, $entry->actor_id);
        self::assertSame($anna->id, $entry->subject_id);
        self::assertNull($entry->changes);
    }

    public function test_delete_requires_typing_the_identifier_or_email(): void
    {
        [$anna] = $this->annaWithEverything();

        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/usun', ['potwierdzenie' => 'PC_002'])
            ->assertRedirect('/biuro/partnerzy/' . $anna->id . '#usuniecie')
            ->assertSessionHasErrors('potwierdzenie', null, 'usuniecie');
        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/usun', [])->assertSessionHasErrors('potwierdzenie', null, 'usuniecie');

        self::assertNotNull($anna->fresh());
        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/usun', ['potwierdzenie' => ' ANNA@example.com '])->assertRedirect('/biuro/partnerzy');
        self::assertNull($anna->fresh());
    }

    public function test_delete_removes_everything_listed_and_keeps_the_code_reserved(): void
    {
        [$anna, $active, $pending, $other] = $this->annaWithEverything();

        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/usun', ['potwierdzenie' => 'pc_001'])
            ->assertRedirect('/biuro/partnerzy')
            ->assertSessionHas('biuro_status', 'Dane osoby PC_001 usunięte. W dzienniku został tylko wpis z identyfikatorem i datą.');

        self::assertDatabaseMissing('partners', ['id' => $anna->id]);
        self::assertDatabaseMissing('partners', ['email' => 'anna@example.com']);
        self::assertDatabaseCount('partner_billing', 0);
        self::assertDatabaseMissing('password_reset_tokens', ['email' => 'anna@example.com']);
        self::assertDatabaseHas('password_reset_tokens', ['email' => 'ewa@example.com']);
        self::assertSame(['inna-sesja'], DB::table('sessions')->pluck('id')->all());
        self::assertSame(1, DB::table('jobs')->count());
        self::assertSame(1, DB::table('failed_jobs')->count());
        self::assertStringNotContainsString('anna@example.com', (string) DB::table('jobs')->value('payload'));
        self::assertNull(AcademyWaitlistEntry::query()->where('email', 'anna@example.com')->first());
        self::assertNotNull(AcademyWaitlistEntry::query()->where('email', 'ewa@example.com')->first());

        // Kody zostają zajęte na zawsze, bez osoby; działający kod przestaje działać.
        self::assertNull($active->fresh()->partner_id);
        self::assertSame(DiscountCodeStatus::Wylaczony, $active->fresh()->status);
        self::assertSame(DiscountCodeStatus::Odrzucony, $pending->fresh()->status);
        self::assertNull($pending->fresh()->partner_id);
        self::assertSame(1, OfficeTask::query()->where('type', OfficeTaskType::WylaczKodWSklepie)->whereNull('done_at')->count());
        self::assertSame(CodeVerdict::TAKEN, app(CodeAvailability::class)->check('ANNA5', $other)->reason);
        self::assertSame(CodeVerdict::TAKEN, app(CodeAvailability::class)->check('nowa5', $other)->reason);

        // Prośba o usunięcie załatwiona.
        self::assertNotNull(OfficeTask::query()->where('type', OfficeTaskType::ProsbaOUsuniecie)->sole()->done_at);

        // Dziennik bez danych osoby: ani adresu, ani nazwiska, ani NIP w żadnym wpisie.
        foreach (AuditLogEntry::query()->get() as $entry) {
            $text = mb_strtolower((string) json_encode($entry->changes, JSON_UNESCAPED_UNICODE));
            self::assertStringNotContainsString('anna@example.com', $text);
            self::assertStringNotContainsString('anna nowak', $text);
            self::assertStringNotContainsString('5260250995', $text);
        }
        self::assertSame(0, AuditLogEntry::query()->where('subject_type', 'partner')->where('subject_id', $anna->id)->whereNotNull('ip_address')->count());
        $deleted = AuditLogEntry::query()->where('action', 'office.person_deleted')->sole();
        self::assertSame(['identyfikator' => 'PC_001', 'numer' => 1], $deleted->changes);
        self::assertSame($anna->id, $deleted->subject_id);
        self::assertSame($this->user->id, $deleted->actor_id);
        self::assertNotNull($deleted->created_at);

        // Pozostałe ekrany Biura działają po usunięciu osoby.
        $this->office('GET', '/biuro/zadania')->assertOk()->assertSee('dane osoby usunięte');
        $this->office('GET', '/biuro/dziennik')->assertOk();
        $this->office('GET', '/biuro/partnerzy/' . $anna->id)->assertNotFound();
    }

    // Eksport i usunięcie obejmują ten sam zbiór wpisów dziennika (o osobie, przez nią, o jej kodach i zadaniach), a po
    // usunięciu w żadnej kolumnie żadnej tabeli nie ma imienia, adresu, telefonu, linku do profilu, NIP ani powodu Biura.
    public function test_after_deletion_no_table_contains_the_persons_data(): void
    {
        $reason = 'Kod przypomina nazwę konkurencji, prosimy o inny.';
        $anna = $this->makePartner([
            'imie_nazwisko' => 'Anna Żółkiewska', 'email' => 'anna.zolkiewska@example.com', 'telefon' => '600700800',
            'profil_url' => 'https://example.com/gabinet/anna-zolkiewska', 'profile_status' => ProfileStatus::Zatwierdzony,
            'identifier' => 'PC_001', 'identifier_number' => 1, 'office_note' => 'Notatka o Annie',
        ]);
        $anna->billing()->create(['nip' => '5260250995', 'nazwa_firmy' => 'Gabinet Żółkiewska', 'adres_faktury' => 'ul. Krzywa 7, Lublin', 'adres_wysylki' => 'ul. Krzywa 7, Lublin']);
        $active = $this->giveCode($anna, 'ZOLKA5');
        $pending = $this->giveCode($anna, 'ZOLKA6', DiscountCodeStatus::Proponowany, \App\Modules\Partners\Domain\DiscountCodeKind::Zmiana);

        // Zatwierdzenie zmiany (zadania z kodami), odesłanie do poprawy (powód w kodzie, w dzienniku i w e-mailu).
        $this->office('POST', '/biuro/kody/' . $pending->id . '/zatwierdz')->assertSessionHas('biuro_status');
        $this->office('POST', '/biuro/kody/' . $pending->id . '/popraw', ['powod' => $reason])->assertSessionHas('biuro_status');
        self::assertSame($reason, $pending->fresh()->office_reason);
        $this->office('POST', '/biuro/kody/' . $pending->id . '/popraw', ['powod' => 'drugi raz'])->assertSessionHas('biuro_error');

        // Zadanie z danymi osoby w treści (np. starszy zapis) i wpis dziennika o zadaniu.
        $legacy = new OfficeTask(['type' => OfficeTaskType::WylaczKodWSklepie, 'payload' => ['code' => 'ZOLKA5', 'imie' => 'Anna Żółkiewska', 'uwagi' => $reason]]);
        $legacy->subject()->associate($active);
        $legacy->save();
        $other = new OfficeTask(['type' => OfficeTaskType::ProsbaOUsuniecie, 'payload' => ['telefon' => ' 600700800 ']]);
        $other->save();
        $audit = app(AuditLog::class);
        $audit->record($this->user, 'office.task_note', $legacy, ['notatka' => 'dzwoniła z 600 700 800 w sprawie: ' . $reason], '198.51.100.20');
        $audit->record($anna, 'partner.profile_updated', $anna, ['profil_url' => 'https://example.com/gabinet/anna-zolkiewska'], '203.0.113.5');

        // Kolejka: powiadomienie Biura o nowym profilu ma tylko imię i nazwisko (adres Biura) i identyfikator Partnera,
        // e-maile do osoby mają jej adres.
        $ewa = $this->makePartner(['imie_nazwisko' => 'Ewa Kowalska']);
        $this->queueMail('biuro@example.com', ['imie' => 'Anna Żółkiewska'], 'biuro_nowy_profil', partnerId: $anna->id);
        $this->queueMail('anna.zolkiewska@example.com', ['imie' => 'Anna Żółkiewska', 'kod' => 'ZOLKA6'], partnerId: $anna->id);
        $this->queueMail('biuro@example.com', ['imie' => 'Ewa Kowalska'], 'biuro_nowy_profil', partnerId: $ewa->id);
        $this->failJob($this->queueMail('biuro@example.com', ['imie' => 'ANNA ŻÓŁKIEWSKA'], 'biuro_nowy_profil', keep: false, partnerId: $anna->id));

        // Eksport obejmuje wpisy o zadaniach osoby; ten sam zbiór usunięcie czyści.
        $personData = app(\App\Modules\Office\Application\PersonData::class);
        $history = $personData->history($anna)->pluck('id')->all();
        $exported = json_decode((string) $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/dane')->getContent(), true, flags: JSON_THROW_ON_ERROR);
        self::assertContains('office_task', array_column($exported['dziennik'], 'czego_dotyczy'));
        self::assertContains('office.code_sent_back', array_column($exported['dziennik'], 'co'));
        self::assertSame($reason, $exported['kody'][1]['powod_biura']);

        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/usun', ['potwierdzenie' => 'PC_001'])->assertRedirect('/biuro/partnerzy');

        foreach (AuditLogEntry::query()->whereIn('id', $history)->get() as $entry) {
            self::assertNull($entry->changes, $entry->action);
            self::assertNull($entry->ip_address, $entry->action);
        }
        self::assertSame(['identyfikator' => 'PC_001', 'numer' => 1], AuditLogEntry::query()->where('action', 'office.person_deleted')->sole()->changes);
        self::assertNull($active->fresh()->partner_id);
        self::assertNull($pending->fresh()->office_reason);
        self::assertSame(CodeVerdict::TAKEN, app(CodeAvailability::class)->check('ZOLKA6', $this->makePartner())->reason);
        self::assertSame(['code' => 'ZOLKA5'], $legacy->fresh()->payload);
        self::assertSame([], (array) $other->fresh()->payload);
        self::assertSame(1, DB::table('jobs')->count());
        self::assertSame(0, DB::table('failed_jobs')->count());

        $needles = ['Anna Żółkiewska', 'anna.zolkiewska@example.com', '600700800', 'https://example.com/gabinet/anna-zolkiewska', '5260250995', $reason, 'ul. Krzywa 7', 'Notatka o Annie'];
        $found = [];
        foreach (\Illuminate\Support\Facades\Schema::getTables() as $table) {
            $name = $table['name'];
            foreach (DB::table($name)->get() as $row) {
                foreach ((array) $row as $column => $value) {
                    $text = mb_strtolower((string) (is_scalar($value) ? $value : json_encode($value)));
                    foreach ($needles as $needle) {
                        foreach (array_unique([$needle, trim((string) json_encode($needle), '"'), trim((string) json_encode($needle, JSON_UNESCAPED_UNICODE), '"')]) as $form) {
                            if (str_contains($text, mb_strtolower($form))) {
                                $found[] = $name . '.' . $column . ': ' . $needle;
                            }
                        }
                    }
                }
            }
        }
        self::assertSame([], array_values(array_unique($found)));
    }

    /** @return array<string, array{0: array{0: string, 1: string}, 1: array{0: string, 1: string}}> */
    public static function lookalikes(): array
    {
        return [
            'Anna Nowak i Joanna Nowak' => [['Anna Nowak', 'anna@x.pl'], ['Joanna Nowak', 'joanna@x.pl']],
            'Jan Nowak i Jan Nowakowski' => [['Jan Nowak', 'nowak@x.pl'], ['Jan Nowakowski', 'jan.nowak@x.pl']],
            'ola@x.pl i kola@x.pl' => [['Ola Lis', 'ola@x.pl'], ['Kola Lisowska', 'kola@x.pl']],
        ];
    }

    // Usunięcie danych osoby dopasowuje tylko całe wartości: cały zserializowany napis w zadaniu kolejki, całą wartość
    // pola zadania Biura, całą wartość w changes dziennika. Osoba, której imię albo adres tylko zawiera dane usuwanej
    // osoby (Joanna Nowak, Jan Nowakowski, kola@x.pl), zostaje nietknięta.
    /**
     * @param  array{0: string, 1: string}  $person
     * @param  array{0: string, 1: string}  $lookalike
     */
    #[DataProvider('lookalikes')]
    public function test_deletion_matches_whole_values_only(array $person, array $lookalike): void
    {
        [$name, $email] = $person;
        [$otherName, $otherEmail] = $lookalike;
        $gone = $this->makePartner(['imie_nazwisko' => $name, 'email' => $email]);
        $kept = $this->makePartner(['imie_nazwisko' => $otherName, 'email' => $otherEmail]);

        $goneMail = $this->queueMail($email, ['imie' => $name]);
        $this->queueMail('biuro@example.com', ['imie' => mb_strtoupper($name)], 'biuro_nowy_profil', partnerId: $gone->id);
        $keptMail = $this->queueMail($otherEmail, ['imie' => $otherName], partnerId: $kept->id);
        $keptNotice = $this->queueMail('biuro@example.com', ['imie' => $otherName], 'biuro_nowy_profil', partnerId: $kept->id);
        $this->failJob($goneMail);
        $this->failJob($keptMail);

        $keptPayload = ['code' => 'KOLA5', 'imie' => $otherName, 'email' => $otherEmail];
        $keptTask = new OfficeTask(['type' => OfficeTaskType::WylaczKodWSklepie, 'payload' => $keptPayload]);
        $keptTask->subject()->associate($kept);
        $keptTask->save();
        $mixedTask = new OfficeTask(['type' => OfficeTaskType::ProsbaOUsuniecie, 'payload' => [
            'imie' => '  ' . mb_strtoupper($name) . ' ', 'email' => $email, 'zastepca' => $otherName, 'kontakt' => $otherEmail,
        ]]);
        $mixedTask->save();

        $audit = app(AuditLog::class);
        $aboutKept = $audit->record($this->user, 'office.note_saved', $kept, ['email' => $otherEmail, 'imie_nazwisko' => $otherName], '198.51.100.20');
        $keptLogin = $audit->record('anonim', 'partner.logowanie_nieudane', null, ['email' => $otherEmail], '203.0.113.9');
        $keptRows = $audit->record($this->user, 'office.partners_exported', null, ['wiersze' => [['imie_nazwisko' => $otherName, 'email' => $otherEmail]]]);
        $goneLogin = $audit->record('anonim', 'partner.logowanie_nieudane', null, ['email' => ' ' . mb_strtoupper($email)], '203.0.113.8');

        $this->office('POST', '/biuro/partnerzy/' . $gone->id . '/usun', ['potwierdzenie' => $email])->assertRedirect('/biuro/partnerzy');

        self::assertNull($gone->fresh());
        self::assertNotNull($kept->fresh());
        self::assertSame([$keptMail, $keptNotice], DB::table('jobs')->orderBy('id')->pluck('payload')->all());
        self::assertSame([$keptMail], DB::table('failed_jobs')->orderBy('id')->pluck('payload')->all());
        self::assertSame($keptPayload, $keptTask->fresh()->payload);
        self::assertSame(['zastepca' => $otherName, 'kontakt' => $otherEmail], $mixedTask->fresh()->payload);
        self::assertSame(['email' => $otherEmail, 'imie_nazwisko' => $otherName], $aboutKept->fresh()->changes);
        self::assertSame('198.51.100.20', $aboutKept->fresh()->ip_address);
        self::assertSame(['email' => $otherEmail], $keptLogin->fresh()->changes);
        self::assertSame('203.0.113.9', $keptLogin->fresh()->ip_address);
        self::assertSame(['wiersze' => [['imie_nazwisko' => $otherName, 'email' => $otherEmail]]], $keptRows->fresh()->changes);
        self::assertNull($goneLogin->fresh()->changes);
        self::assertNull($goneLogin->fresh()->ip_address);
    }

    // Powiadomienie Biura o nowym profilu idzie na adres Biura i ma tylko imię i nazwisko. Po zmianie imienia w Panelu
    // usunięcie danych i tak znajduje oczekujące i nieudane zadania kolejki o tej osobie (po identyfikatorze Partnera).
    public function test_deletion_after_a_rename_removes_queued_and_failed_mails_about_the_partner(): void
    {
        config(['hcds.settings.biuro_email' => 'biuro@example.com']);
        $anna = $this->registerThroughTheForm('Anna Nowak', 'anna@example.com');
        $notice = $this->queuedMail('biuro_nowy_profil');
        $confirm = $this->queuedMail('potwierdz_adres');
        $this->failJob($this->queueMailable($notice, keep: false));
        $this->queueMailable($notice);
        $this->queueMailable($confirm);
        self::assertStringNotContainsString('anna@example.com', (string) DB::table('failed_jobs')->value('payload'));

        $this->login($anna, 'p')->assertRedirect();
        $this->visit('POST', '/panel/ustawienia/dane', ['imie_nazwisko' => 'Anna Kowalska', 'profil_url' => 'https://example.com/anna'], 'p')->assertRedirect('/panel/ustawienia');
        self::assertSame('Anna Kowalska', $anna->fresh()->imie_nazwisko);

        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/usun', ['potwierdzenie' => 'anna@example.com'])->assertRedirect('/biuro/partnerzy');

        self::assertNull($anna->fresh());
        self::assertSame(0, DB::table('jobs')->count());
        self::assertSame(0, DB::table('failed_jobs')->count());
    }

    // Osoba o tym samym imieniu i nazwisku zachowuje swoje e-maile w kolejce: zadanie znika po identyfikatorze
    // Partnera albo jego adresie, nigdy po samym imieniu. Identyfikator też pasuje tylko w całości (12 to nie 1).
    public function test_deletion_keeps_queued_mails_of_a_namesake(): void
    {
        config(['hcds.settings.biuro_email' => 'biuro@example.com']);
        $gone = $this->registerThroughTheForm('Anna Nowak', 'anna@example.com');
        $goneNotice = $this->queuedMail('biuro_nowy_profil');
        $kept = $this->registerThroughTheForm('Anna Nowak', 'anna.nowak@example.com');
        $keptNotice = $this->queuedMail('biuro_nowy_profil');
        $keptConfirm = $this->queuedMail('potwierdz_adres');
        self::assertSame($goneNotice->values, $keptNotice->values);

        $this->queueMailable($goneNotice);
        $this->failJob($this->queueMailable($goneNotice, keep: false));
        $keptPayloads = [$this->queueMailable($keptNotice), $this->queueMailable($keptConfirm)];
        $keptFailed = $this->queueMailable($keptNotice, keep: false);
        $this->failJob($keptFailed);
        $longerId = '{"data":{"command":"s:9:\\"partnerId\\";i:' . $gone->id . '2;"}}';
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => $longerId, 'attempts' => 0, 'available_at' => 0, 'created_at' => 0]);
        $keptPayloads[] = $longerId;

        $this->office('POST', '/biuro/partnerzy/' . $gone->id . '/usun', ['potwierdzenie' => 'anna@example.com'])->assertRedirect('/biuro/partnerzy');

        self::assertNull($gone->fresh());
        self::assertNotNull($kept->fresh());
        self::assertSame($keptPayloads, DB::table('jobs')->orderBy('id')->pluck('payload')->all());
        self::assertSame([$keptFailed], DB::table('failed_jobs')->orderBy('id')->pluck('payload')->all());
    }

    // Rejestracja przez formularz strony; e-maile zostają w Mail::fake (queuedMail), a kolejne zgłoszenie zaczyna od pustej listy.
    private function registerThroughTheForm(string $name, string $email): Partner
    {
        Mail::fake();
        $url = parse_url((string) config('app.url'));
        $origin = $url['scheme'] . '://' . $url['host'] . (isset($url['port']) ? ':' . $url['port'] : '');
        $this->withHeaders(['Origin' => $origin])->postJson('/api/rejestracja', [
            'imie_nazwisko' => $name, 'email' => $email, 'haslo' => self::PASSWORD, 'zawod' => 'dietetyk kliniczny',
            'profil_url' => 'https://example.com/anna', 'zgoda_regulamin' => 'on', 'oswiadczenie_apz' => 'on', 'zgoda_dane' => 'on',
        ])->assertOk();

        return Partner::query()->where('email', $email)->sole();
    }

    private function queuedMail(string $template): TemplateMail
    {
        $mail = Mail::queued(TemplateMail::class, static fn (TemplateMail $m): bool => $m->templateKey === $template)->sole();
        assert($mail instanceof TemplateMail);

        return $mail;
    }

    // Ten sam e-mail co w aplikacji (z miejsca wysyłki), zapisany w kolejce w bazie jak w produkcji.
    private function queueMailable(TemplateMail $mail, bool $keep = true): string
    {
        Queue::connection('database')->push(new SendQueuedMailable($mail));
        $id = DB::table('jobs')->max('id');
        $payload = (string) DB::table('jobs')->where('id', $id)->value('payload');
        if (! $keep) {
            DB::table('jobs')->where('id', $id)->delete();
        }

        return $payload;
    }

    // Wysyłka e-maila z szablonu przez kolejkę w bazie: zapisany payload jest taki sam jak w produkcji (JSON
    // z zserializowanym poleceniem). keep: false zwraca payload bez zostawiania zadania w tabeli jobs.
    /** @param array<string, string> $values */
    private function queueMail(string $to, array $values, string $template = 'popraw_kod', bool $keep = true, ?int $partnerId = null): string
    {
        Queue::connection('database')->push(new SendQueuedMailable((new TemplateMail($template, $values, $partnerId))->to($to)));
        $id = DB::table('jobs')->max('id');
        $payload = (string) DB::table('jobs')->where('id', $id)->value('payload');
        if (! $keep) {
            DB::table('jobs')->where('id', $id)->delete();
        }

        return $payload;
    }

    private function failJob(string $payload): void
    {
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => $payload, 'exception' => 'x', 'failed_at' => now(),
        ]);
    }

    /** @return array{0: Partner, 1: DiscountCode, 2: DiscountCode, 3: Partner} */
    private function annaWithEverything(): array
    {
        $anna = $this->makePartner([
            'imie_nazwisko' => 'Anna Nowak', 'email' => 'anna@example.com', 'telefon' => '600100200', 'profile_status' => ProfileStatus::Zatwierdzony,
            'identifier' => 'PC_001', 'identifier_number' => 1, 'utm_source' => 'facebook', 'regulamin_version' => '3 z 07.10.2026',
            'regulamin_accepted_at' => now(), 'apz_declared_at' => now(), 'data_consent_at' => now(), 'deletion_requested_at' => now(),
        ]);
        $anna->billing()->create(['nip' => '5260250995', 'nazwa_firmy' => 'Gabinet Anna Nowak', 'adres_faktury' => 'ul. Prosta 1, Kraków', 'adres_wysylki' => 'ul. Prosta 1, Kraków']);
        $active = $this->giveCode($anna, 'ANNA5');
        $pending = $this->giveCode($anna, 'NOWA5', DiscountCodeStatus::Proponowany, \App\Modules\Partners\Domain\DiscountCodeKind::Zmiana);
        $other = $this->makePartner(['email' => 'ewa@example.com']);

        $audit = app(AuditLog::class);
        $audit->record($anna, 'partner.registered', $anna, [], '203.0.113.5');
        $audit->record($anna, 'partner.code_proposed', $active, ['code' => 'ANNA5'], '203.0.113.5');
        $audit->record($this->user, 'office.profile_rejected', $anna, ['powod' => 'Anna Nowak bez linku'], '198.51.100.20');
        $audit->record('system', 'inny.wpis', null, ['email' => 'anna@example.com']);

        $task = new OfficeTask(['type' => OfficeTaskType::ProsbaOUsuniecie]);
        $task->subject()->associate($anna);
        $task->save();

        AcademyWaitlistEntry::query()->create(['email' => 'anna@example.com', 'miasto' => 'Kraków']);
        AcademyWaitlistEntry::query()->create(['email' => 'ewa@example.com', 'miasto' => 'Gdańsk']);

        DB::table('password_reset_tokens')->insert([
            ['email' => 'anna@example.com', 'token' => 'x', 'created_at' => now()],
            ['email' => 'ewa@example.com', 'token' => 'y', 'created_at' => now()],
        ]);

        $key = 'login_partner_' . sha1(SessionGuard::class);
        DB::table('sessions')->insert([
            ['id' => 'sesja-anny', 'user_id' => $anna->id, 'payload' => base64_encode((string) json_encode([$key => $anna->id])), 'last_activity' => now()->getTimestamp()],
            ['id' => 'inna-sesja', 'user_id' => $other->id, 'payload' => base64_encode((string) json_encode([$key => $other->id])), 'last_activity' => now()->getTimestamp()],
        ]);

        DB::table('jobs')->insert([
            ['queue' => 'default', 'payload' => '{"data":{"command":"s:16:\"anna@example.com\";"}}', 'attempts' => 0, 'available_at' => 0, 'created_at' => 0],
            ['queue' => 'default', 'payload' => '{"data":{"command":"s:15:\"ewa@example.com\";"}}', 'attempts' => 0, 'available_at' => 0, 'created_at' => 0],
        ]);
        DB::table('failed_jobs')->insert([
            ['uuid' => 'a', 'connection' => 'database', 'queue' => 'default', 'payload' => '{"data":{"command":"s:7:\"address\";s:16:\"anna@example.com\";"}}', 'exception' => 'x', 'failed_at' => now()],
            ['uuid' => 'b', 'connection' => 'database', 'queue' => 'default', 'payload' => '{"data":{"command":"s:7:\"address\";s:15:\"ewa@example.com\";"}}', 'exception' => 'x', 'failed_at' => now()],
        ]);

        return [$anna, $active, $pending, $other];
    }
}
