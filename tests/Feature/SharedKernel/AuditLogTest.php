<?php

declare(strict_types=1);

namespace Tests\Feature\SharedKernel;

use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Partners\Domain\Partner;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Domain\AuditLogEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_records_actor_action_subject_and_changes(): void
    {
        $office = $this->officeUser();
        $partner = $this->partner('anna@example.com', 'Anna Nowak');

        $entry = $this->app->make(AuditLog::class)->record($office, 'profil.zatwierdz', $partner, ['profile_status' => ['nowy', 'zatwierdzony']], '203.0.113.7');

        self::assertSame('office_user', $entry->actor_type);
        self::assertSame($office->id, $entry->actor_id);
        self::assertSame('partner', $entry->subject_type);
        self::assertSame($partner->id, $entry->subject_id);
        self::assertSame(['profile_status' => ['nowy', 'zatwierdzony']], $entry->fresh()->changes);
        self::assertNotNull($entry->fresh()->created_at);
    }

    public function test_records_actions_without_an_account(): void
    {
        $entry = $this->app->make(AuditLog::class)->record('anonim', 'biuro.logowanie_nieudane', changes: ['email' => 'x@example.com']);

        self::assertSame('anonim', $entry->actor_type);
        self::assertNull($entry->actor_id);
        self::assertNull($entry->subject_type);
    }

    public function test_scrub_removes_a_persons_data_but_keeps_the_entries(): void
    {
        $log = $this->app->make(AuditLog::class);
        $office = $this->officeUser();
        $anna = $this->partner('anna@example.com', 'Anna Żółć');
        $ewa = $this->partner('ewa@example.com', 'Ewa Kowalska');

        $aboutAnna = $log->record($office, 'profil.notatka', $anna, ['office_note' => 'telefon 600'], '203.0.113.7');
        $byAnna = $log->record($anna, 'konto.zmiana_danych', $anna, ['telefon' => ['1', '2']], '203.0.113.8');
        $mentionsAnna = $log->record('anonim', 'partner.logowanie_nieudane', changes: ['email' => 'ANNA@example.com']);
        $mentionsName = $log->record($office, 'eksport.partnerzy', changes: ['rows' => [['imie_nazwisko' => 'anna żółć']]]);
        $aboutEwa = $log->record($office, 'profil.notatka', $ewa, ['office_note' => 'ok', 'email' => 'ewa@example.com'], '203.0.113.9');

        $count = $log->scrubPerson('partner', $anna->id, ['anna@example.com', 'Anna Żółć', 'AN', null]);

        self::assertSame(4, $count);
        foreach ([$aboutAnna, $byAnna, $mentionsAnna, $mentionsName] as $entry) {
            $fresh = $entry->fresh();
            self::assertNull($fresh->changes, $fresh->action);
            self::assertNull($fresh->ip_address, $fresh->action);
            self::assertNotNull($fresh->action);
        }
        self::assertSame(['office_note' => 'ok', 'email' => 'ewa@example.com'], $aboutEwa->fresh()->changes);
        self::assertSame('203.0.113.9', $aboutEwa->fresh()->ip_address);
        self::assertSame(5, AuditLogEntry::query()->count());
    }

    // Wpisy, które nie dotyczą osoby, czyści tylko cała wartość w changes równa jej danym (bez względu na wielkość liter
    // i spacje na brzegach). Wartość, która tylko zawiera dane osoby (Joanna Nowak, joanna@x.pl), zostaje.
    public function test_scrub_by_value_matches_whole_values_only(): void
    {
        $log = $this->app->make(AuditLog::class);
        $office = $this->officeUser();
        $anna = $this->partner('anna@x.pl', 'Anna Nowak');
        $joanna = $this->partner('joanna@x.pl', 'Joanna Nowak');

        $aboutJoanna = $log->record($office, 'profil.notatka', $joanna, ['email' => 'joanna@x.pl', 'imie_nazwisko' => 'Joanna Nowak'], '203.0.113.9');
        $joannaLogin = $log->record('anonim', 'partner.logowanie_nieudane', changes: ['email' => 'JOANNA@x.pl']);
        $joannaRows = $log->record($office, 'eksport.partnerzy', changes: ['rows' => [['imie_nazwisko' => 'Joanna Nowak', 'telefon' => 600100200]]]);
        $annaLogin = $log->record('anonim', 'partner.logowanie_nieudane', changes: ['email' => ' ANNA@x.pl '], ip: '203.0.113.8');
        $annaRows = $log->record($office, 'eksport.partnerzy', changes: ['rows' => [['imie_nazwisko' => 'anna nowak']]]);
        $annaPhone = $log->record($office, 'eksport.partnerzy', changes: ['rows' => [['telefon' => 600700800]]]);

        $count = $log->scrubPerson('partner', $anna->id, ['anna@x.pl', 'Anna Nowak', '600700800']);

        self::assertSame(3, $count);
        foreach ([$annaLogin, $annaRows, $annaPhone] as $entry) {
            self::assertNull($entry->fresh()->changes, $entry->action);
            self::assertNull($entry->fresh()->ip_address, $entry->action);
        }
        self::assertSame(['email' => 'joanna@x.pl', 'imie_nazwisko' => 'Joanna Nowak'], $aboutJoanna->fresh()->changes);
        self::assertSame('203.0.113.9', $aboutJoanna->fresh()->ip_address);
        self::assertSame(['email' => 'JOANNA@x.pl'], $joannaLogin->fresh()->changes);
        self::assertSame(['rows' => [['imie_nazwisko' => 'Joanna Nowak', 'telefon' => 600100200]]], $joannaRows->fresh()->changes);
    }

    private function officeUser(): OfficeUser
    {
        return OfficeUser::query()->create(['name' => 'Biuro', 'email' => 'biuro@example.com', 'password' => 'haslo-biura-123', 'role' => 'biuro']);
    }

    private function partner(string $email, string $name): Partner
    {
        return Partner::query()->create([
            'imie_nazwisko' => $name,
            'email' => $email,
            'password' => 'haslo-partnera-123',
            'zawod' => 'Dietetyk kliniczny',
            'profil_url' => 'https://example.com/profil',
        ]);
    }
}
