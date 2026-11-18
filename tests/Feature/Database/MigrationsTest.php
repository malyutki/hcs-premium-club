<?php

declare(strict_types=1);

namespace Tests\Feature\Database;

use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeKind;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Domain\ProfileStatus;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class MigrationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_stage_b_tables_exist(): void
    {
        $tables = ['partners', 'partner_billing', 'discount_codes', 'identifier_counter', 'office_tasks', 'academy_waitlist', 'office_users', 'office_login_codes', 'settings', 'email_templates', 'audit_log',
            'password_reset_tokens', 'sessions', 'jobs', 'job_batches', 'failed_jobs', 'cache', 'cache_locks'];

        foreach ($tables as $table) {
            self::assertTrue(Schema::hasTable($table), $table);
        }
        self::assertTrue(Schema::hasColumns('partners', ['email_verified_at', 'profile_status', 'identifier', 'identifier_number', 'utm_content', 'regulamin_version', 'consents_version', 'newsletter_consent_at', 'deletion_requested_at']));
        self::assertTrue(Schema::hasColumns('discount_codes', ['partner_id', 'code', 'kind', 'status', 'office_reason', 'shop_confirmed_at']));
    }

    public function test_new_partner_gets_defaults_and_a_normalised_email(): void
    {
        $partner = $this->partner('  Anna.Nowak@Example.COM ');

        $fresh = $partner->fresh();
        self::assertSame('anna.nowak@example.com', $fresh->email);
        self::assertSame(ProfileStatus::Nowy, $fresh->profile_status);
        self::assertSame(Partner::LEVEL_REGISTERED, $fresh->level);
        self::assertFalse($fresh->excluded);
        self::assertTrue(Hash::check('haslo-partnera-123', $fresh->password));
        self::assertArrayNotHasKey('password', $fresh->toArray());
    }

    public function test_one_account_per_email_after_normalisation(): void
    {
        $this->partner('anna@example.com');

        $this->expectException(UniqueConstraintViolationException::class);
        $this->partner(' ANNA@example.com');
    }

    public function test_a_discount_code_is_unique_across_partners_kinds_and_statuses(): void
    {
        $anna = $this->partner('anna@example.com');
        $ewa = $this->partner('ewa@example.com');
        $anna->discountCodes()->create(['code' => 'zima5', 'kind' => DiscountCodeKind::Pierwszy, 'status' => DiscountCodeStatus::Odrzucony]);

        $this->expectException(UniqueConstraintViolationException::class);
        $ewa->discountCodes()->create(['code' => 'ZIMA5', 'kind' => DiscountCodeKind::Zmiana, 'status' => DiscountCodeStatus::Proponowany]);
    }

    public function test_deleting_a_partner_keeps_the_code_taken_and_removes_billing(): void
    {
        $partner = $this->partner('anna@example.com');
        $code = $partner->discountCodes()->create(['code' => 'ANNA5', 'kind' => DiscountCodeKind::Pierwszy, 'status' => DiscountCodeStatus::Aktywny]);
        $partner->billing()->create(['nip' => '1234567890']);

        $partner->delete();

        $fresh = DiscountCode::query()->findOrFail($code->id);
        self::assertNull($fresh->partner_id);
        self::assertSame('ANNA5', $fresh->code);
        self::assertDatabaseCount('partner_billing', 0);
    }

    public function test_identifier_numbers_are_unique(): void
    {
        $this->partner('anna@example.com')->forceFill(['identifier' => 'HCDS1', 'identifier_number' => 1])->save();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->partner('ewa@example.com')->forceFill(['identifier' => 'HCDS1B', 'identifier_number' => 1])->save();
    }

    private function partner(string $email): Partner
    {
        return Partner::query()->create([
            'imie_nazwisko' => 'Anna Nowak',
            'email' => $email,
            'password' => 'haslo-partnera-123',
            'zawod' => 'Dietetyk kliniczny',
            'profil_url' => 'https://example.com/profil',
        ]);
    }
}
