<?php

declare(strict_types=1);

namespace Tests\Feature\Office;

use App\Modules\Office\Application\ProfileDecisions;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Partners\Domain\IdentifierCounter;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Domain\ProfileStatus;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Application\Settings;
use App\Modules\SharedKernel\Domain\AuditLogEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Office\Concerns\BrowsesOffice;
use Tests\TestCase;

// Numer identyfikatora jest wspólny dla wszystkich prefiksów i nigdy nie wraca: kolejny numer jest większy od każdego
// numeru z liczników, z partners.identifier_number i z numerów (changes.numer) zapisanych w dzienniku przy nadaniu
// i przy usunięciu osoby. Numer nigdy nie jest odczytywany z tekstu identyfikatora.
final class OfficeIdentifierNumbersTest extends TestCase
{
    use BrowsesOffice;
    use RefreshDatabase;

    private OfficeUser $user;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->user = $this->makeOfficeUser();
        $this->loginOffice($this->user);
    }

    public const string PREFIX_ERROR = 'Prefiks: od 1 do 8 liter A-Z, na końcu może być znak _. Bez cyfr, spacji i innych znaków. Numer identyfikatora dopisuje się sam.';

    // Prefiks z cyfrą na końcu (HCDS26) sklejał się z numerem: każde zatwierdzenie odczytywało większy numer z tekstu.
    // Teraz prefiks to litery i najwyżej jeden znak _ na końcu, w ustawieniach i na liście dawnych prefiksów.
    public function test_settings_accept_only_a_prefix_of_letters(): void
    {
        foreach (['HCDS26', 'HC2', '26', 'HC-DS', 'PC__', '_PC', 'HCDSABCDE', 'HĆDS'] as $prefix) {
            $this->office('POST', '/biuro/ustawienia', $this->settings(['identifier_prefix' => $prefix]))
                ->assertSessionHasErrors(['identifier_prefix' => self::PREFIX_ERROR], null, 'ustawienia');
        }
        foreach (["PNB\nHC2", 'PNB, 7', 'HC_DS'] as $past) {
            $this->office('POST', '/biuro/ustawienia', $this->settings(['identifier_past_prefixes' => $past]))
                ->assertSessionHasErrors(['identifier_past_prefixes' => self::PREFIX_ERROR], null, 'ustawienia');
        }
        self::assertSame('PC_', app(Settings::class)->get('identifier_prefix'));
        self::assertSame(['HCDS'], app(Settings::class)->get('identifier_past_prefixes'));

        $this->office('POST', '/biuro/ustawienia', $this->settings(['identifier_prefix' => 'pnbabcde', 'identifier_past_prefixes' => "hc\nHCSD"]))
            ->assertSessionHasNoErrors();
        self::assertSame('PNBABCDE', app(Settings::class)->get('identifier_prefix'));
        self::assertSame(['HC', 'HCSD', 'PC_'], app(Settings::class)->get('identifier_past_prefixes'));
        self::assertSame('PNBABCDE001', $this->approve($this->makePartner()));
    }

    public function test_five_approvals_with_one_prefix_get_consecutive_numbers(): void
    {
        $identifiers = [];
        for ($i = 0; $i < 5; $i++) {
            $identifiers[] = $this->approve($this->makePartner());
        }

        self::assertSame(['PC_001', 'PC_002', 'PC_003', 'PC_004', 'PC_005'], $identifiers);
        self::assertSame([1, 2, 3, 4, 5], Partner::query()->orderBy('identifier_number')->pluck('identifier_number')->all());
        self::assertSame([1, 2, 3, 4, 5], AuditLogEntry::query()->where('action', 'office.profile_approved')->orderBy('id')->get()
            ->map(static fn (AuditLogEntry $entry): mixed => $entry->changes['numer'] ?? null)->all());
        self::assertSame(5, IdentifierCounter::query()->findOrFail(ProfileDecisions::GLOBAL_COUNTER)->last_number);
    }

    // Z32b: zera do trzech cyfr, a po numerze 999 kolejny to PC_1000.
    public function test_identifier_is_padded_to_three_digits(): void
    {
        foreach ([1 => 'PC_001', 27 => 'PC_027', 140 => 'PC_140', 999 => 'PC_999', 1000 => 'PC_1000'] as $number => $identifier) {
            self::assertSame($identifier, Partner::identifierFor('PC_', $number));
        }
        $this->makePartner(['identifier' => 'PC_999', 'identifier_number' => 999, 'profile_status' => ProfileStatus::Zatwierdzony]);
        self::assertSame('PC_1000', $this->approve($this->makePartner()));
    }

    // Numer bierze się tylko z liczb (licznik, partners.identifier_number, changes.numer w dzienniku), nigdy z tekstu
    // identyfikatora: cyfry w identyfikatorze nie podbijają numeru.
    public function test_numbers_come_only_from_integers_never_from_identifier_text(): void
    {
        $this->makePartner(['identifier' => 'PC_261', 'identifier_number' => 3, 'profile_status' => ProfileStatus::Zatwierdzony]);
        app(AuditLog::class)->record($this->user, 'office.profile_approved', null, ['identyfikator' => 'PC_099']);
        app(AuditLog::class)->record($this->user, 'office.person_deleted', null, ['identyfikator' => 'PC_26262']);
        app(AuditLog::class)->record($this->user, 'office.person_deleted', null, ['identyfikator' => 'X', 'numer' => '50']);

        self::assertSame('PC_004', $this->approve($this->makePartner()));
        self::assertSame('PC_005', $this->approve($this->makePartner()));

        app(AuditLog::class)->record($this->user, 'office.person_deleted', null, ['identyfikator' => 'PNB', 'numer' => 40]);
        self::assertSame('PC_041', $this->approve($this->makePartner()));
    }

    public function test_changing_the_prefix_and_back_continues_the_global_numbering(): void
    {
        self::assertSame('PC_001', $this->approve($this->makePartner()));
        $this->setPrefix('HCSD');
        self::assertSame('HCSD002', $this->approve($this->makePartner()));
        $this->setPrefix('PC_');
        self::assertSame('PC_003', $this->approve($this->makePartner()));
        $this->setPrefix('HCSD');
        self::assertSame('HCSD004', $this->approve($this->makePartner()));
        $this->setPrefix('PC_');
        self::assertSame('PC_005', $this->approve($this->makePartner()));

        self::assertSame([1, 2, 3, 4, 5], Partner::query()->orderBy('identifier_number')->pluck('identifier_number')->all());
        self::assertSame(5, Partner::query()->whereNotNull('identifier')->distinct()->count('identifier'));
    }

    public function test_numbers_of_deleted_partners_are_never_reused(): void
    {
        $this->approve($this->makePartner());
        $ewa = $this->makePartner();
        self::assertSame('PC_002', $this->approve($ewa));

        $this->office('POST', '/biuro/partnerzy/' . $ewa->id . '/usun', ['potwierdzenie' => 'PC_002'])->assertRedirect('/biuro/partnerzy');
        self::assertSame('PC_003', $this->approve($this->makePartner()));

        // Nowy prefiks po usunięciu osoby z najwyższym numerem też nie wraca do jej numeru.
        $ola = Partner::query()->where('identifier', 'PC_003')->sole();
        $this->office('POST', '/biuro/partnerzy/' . $ola->id . '/usun', ['potwierdzenie' => 'PC_003'])->assertRedirect('/biuro/partnerzy');
        $this->setPrefix('PNB');
        self::assertSame('PNB004', $this->approve($this->makePartner()));
    }

    // Po usunięciu osoby jej numer zna tylko wpis office.person_deleted (identyfikator i numer). Odtworzona kopia bez
    // liczników i bez wiersza osoby nadal nie wraca do tego numeru.
    public function test_deleted_partners_number_is_kept_by_the_audit_number_alone(): void
    {
        self::assertSame('PC_001', $this->approve($this->makePartner()));
        $ewa = $this->makePartner();
        self::assertSame('PC_002', $this->approve($ewa));
        $this->office('POST', '/biuro/partnerzy/' . $ewa->id . '/usun', ['potwierdzenie' => 'PC_002'])->assertRedirect('/biuro/partnerzy');

        $deleted = AuditLogEntry::query()->where('action', 'office.person_deleted')->sole();
        self::assertSame(['identyfikator' => 'PC_002', 'numer' => 2], $deleted->changes);
        self::assertNull(AuditLogEntry::query()->where('action', 'office.profile_approved')->where('subject_id', $ewa->id)->sole()->changes);

        IdentifierCounter::query()->delete();
        self::assertNull(Partner::query()->find($ewa->id));
        $this->setPrefix('PNB');

        self::assertSame('PNB003', $this->approve($this->makePartner()));
    }

    public function test_numbers_kept_only_in_the_audit_log_are_not_reused(): void
    {
        $ewa = $this->makePartner();
        self::assertSame('PC_001', $this->approve($ewa));
        $this->office('POST', '/biuro/partnerzy/' . $ewa->id . '/usun', ['potwierdzenie' => 'PC_001'])->assertRedirect('/biuro/partnerzy');

        // Odtworzona kopia bez liczników: o numerze 1 wie już tylko wpis o usunięciu osoby w dzienniku.
        IdentifierCounter::query()->delete();

        self::assertSame('PC_002', $this->approve($this->makePartner()));
    }

    public function test_counter_behind_the_data_skips_numbers_already_taken(): void
    {
        $this->makePartner(['identifier' => 'PC_001', 'identifier_number' => 1, 'profile_status' => ProfileStatus::Zatwierdzony]);
        $this->makePartner(['identifier' => 'PNB007', 'identifier_number' => 7, 'profile_status' => ProfileStatus::Zatwierdzony]);
        IdentifierCounter::query()->create(['prefix' => 'PC_', 'last_number' => 0]);

        self::assertSame('PC_008', $this->approve($this->makePartner()));
        self::assertSame(8, IdentifierCounter::query()->findOrFail('PC_')->last_number);
    }

    public function test_repeated_approve_does_not_take_a_second_number(): void
    {
        $anna = $this->makePartner();
        self::assertSame('PC_001', $this->approve($anna));
        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/zatwierdz')
            ->assertSessionHas('biuro_error', 'Profil był już zatwierdzony. Identyfikator bez zmian: PC_001.');
        $this->setPrefix('PNB');
        $this->office('POST', '/biuro/partnerzy/' . $anna->id . '/zatwierdz')->assertSessionHas('biuro_error');

        self::assertSame('PC_001', $anna->fresh()->identifier);
        self::assertSame(1, AuditLogEntry::query()->where('action', 'office.profile_approved')->count());
        self::assertSame(1, IdentifierCounter::query()->findOrFail(ProfileDecisions::GLOBAL_COUNTER)->last_number);
        self::assertSame('PNB002', $this->approve($this->makePartner()));
        self::assertSame(1, DB::table('partners')->where('identifier_number', 1)->count());
    }

    private function approve(Partner $partner): ?string
    {
        $this->office('POST', '/biuro/partnerzy/' . $partner->id . '/zatwierdz')->assertSessionHas('biuro_status');

        return $partner->fresh()?->identifier;
    }

    private function setPrefix(string $prefix): void
    {
        $this->office('POST', '/biuro/ustawienia', $this->settings(['identifier_prefix' => $prefix]))->assertSessionHasNoErrors();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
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
