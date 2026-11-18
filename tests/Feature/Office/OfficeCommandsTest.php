<?php

declare(strict_types=1);

namespace Tests\Feature\Office;

use App\Modules\Office\Domain\OfficeRole;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Office\Domain\ProgramDocument;
use App\Modules\SharedKernel\Domain\AuditLogEntry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Office\Concerns\BrowsesOffice;
use Tests\TestCase;

final class OfficeCommandsTest extends TestCase
{
    use BrowsesOffice;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_add_office_user_asks_for_a_hidden_password_twice(): void
    {
        $this->artisan('hcds:biuro-dodaj', ['name' => 'Piotr Kaczka', 'email' => ' Piotr@Example.com ', '--role' => 'piotr'])
            ->expectsQuestion('Hasło (co najmniej 12 znaków)', 'dlugie-haslo-123')
            ->expectsQuestion('Powtórz hasło', 'dlugie-haslo-123')
            ->expectsOutputToContain('Dodano konto Biura: piotr@example.com (rola piotr).')
            ->assertSuccessful();

        $user = OfficeUser::query()->sole();
        self::assertSame('Piotr Kaczka', $user->name);
        self::assertSame(OfficeRole::Piotr, $user->role);
        self::assertTrue(Hash::check('dlugie-haslo-123', $user->password));
        self::assertTrue(AuditLogEntry::query()->where('action', 'office.user_created')->exists());
    }

    public function test_add_office_user_rejects_short_or_mismatched_passwords_and_bad_input(): void
    {
        $this->artisan('hcds:biuro-dodaj', ['name' => 'Anna', 'email' => 'anna@example.com'])
            ->expectsQuestion('Hasło (co najmniej 12 znaków)', 'krotkie-123')
            ->expectsOutputToContain('co najmniej 12 znaków')
            ->assertFailed();
        $this->artisan('hcds:biuro-dodaj', ['name' => 'Anna', 'email' => 'anna@example.com'])
            ->expectsQuestion('Hasło (co najmniej 12 znaków)', 'dlugie-haslo-123')
            ->expectsQuestion('Powtórz hasło', 'inne-haslo-1234')
            ->assertFailed();
        $this->artisan('hcds:biuro-dodaj', ['name' => 'Anna', 'email' => 'anna@example.com', '--role' => 'admin'])->assertFailed();
        $this->artisan('hcds:biuro-dodaj', ['name' => 'Anna', 'email' => 'zly-adres'])->assertFailed();
        self::assertSame(0, OfficeUser::query()->count());

        $this->makeOfficeUser(['email' => 'anna@example.com']);
        $this->artisan('hcds:biuro-dodaj', ['name' => 'Anna', 'email' => 'anna@example.com'])->expectsOutputToContain('już istnieje')->assertFailed();
    }

    public function test_add_office_user_asks_for_missing_name_and_email(): void
    {
        $this->artisan('hcds:biuro-dodaj')
            ->expectsQuestion('Imię i nazwisko', 'Ewa Biuro')
            ->expectsQuestion('Adres e-mail', 'ewa@example.com')
            ->expectsQuestion('Hasło (co najmniej 12 znaków)', 'dlugie-haslo-123')
            ->expectsQuestion('Powtórz hasło', 'dlugie-haslo-123')
            ->assertSuccessful();

        self::assertSame(OfficeRole::Biuro, OfficeUser::query()->sole()->role);
    }

    public function test_printed_login_code_works_after_the_password_step(): void
    {
        $user = $this->makeOfficeUser();
        $this->officePassword($user);

        Artisan::call('hcds:biuro-kod', ['email' => strtoupper($user->email)]);
        preg_match('/Kod logowania: (\d{6})/', Artisan::output(), $match);
        self::assertNotEmpty($match);
        self::assertTrue(AuditLogEntry::query()->where('action', 'office.login_code_printed')->exists());

        $this->officeCode($match[1])->assertRedirect('/biuro');
        $this->office('GET', '/biuro/profile')->assertOk();
    }

    public function test_print_login_code_fails_for_an_unknown_or_locked_account(): void
    {
        $this->artisan('hcds:biuro-kod', ['email' => 'nikt@example.com'])->assertFailed();

        $user = $this->makeOfficeUser();
        $user->forceFill(['locked_until' => now()->addMinutes(10)])->save();
        $this->artisan('hcds:biuro-kod', ['email' => $user->email])->expectsOutputToContain('zablokowane')->assertFailed();
    }

    public function test_documents_import_command(): void
    {
        Storage::fake(ProgramDocument::DISK);
        $dir = sys_get_temp_dir() . '/hcds-dokumenty-' . bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir . '/tabela.pdf', "%PDF-1.7\n%%EOF\n");
        file_put_contents($dir . '/tabela.txt', 'nie pdf');

        try {
            $this->artisan('hcds:dokumenty-import', ['slot' => 'tabela_punktow', 'path' => $dir . '/tabela.pdf', 'version_label' => 'Załącznik 5, 2026'])
                ->expectsOutputToContain('Zapisano tabela_punktow: tabela.pdf, wersja Załącznik 5, 2026.')
                ->assertSuccessful();
            $this->artisan('hcds:dokumenty-import', ['slot' => 'tabela_punktow', 'path' => $dir . '/tabela.txt', 'version_label' => '1'])->assertFailed();
            $this->artisan('hcds:dokumenty-import', ['slot' => 'cennik', 'path' => $dir . '/tabela.pdf', 'version_label' => '1'])->assertFailed();
            $this->artisan('hcds:dokumenty-import', ['slot' => 'regulamin', 'path' => $dir . '/brak.pdf', 'version_label' => '1'])->assertFailed();
        } finally {
            array_map('unlink', glob($dir . '/*') ?: []);
            rmdir($dir);
        }

        $document = ProgramDocument::query()->sole();
        self::assertNull($document->uploaded_by);
        Storage::disk(ProgramDocument::DISK)->assertExists($document->path);
        self::assertSame('system', AuditLogEntry::query()->where('action', 'office.document_uploaded')->sole()->actor_type);
    }
}
