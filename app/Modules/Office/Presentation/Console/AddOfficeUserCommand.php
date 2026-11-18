<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Console;

use App\Modules\Office\Domain\OfficeRole;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Domain\EmailAddress;
use Illuminate\Console\Command;

// Konto Biura HCDS (plan etapu B, 5.6). Hasło wpisywane ukryte, co najmniej 12 znaków, dwa razy.
final class AddOfficeUserCommand extends Command
{
    public const int PASSWORD_MIN_CHARS = 12;

    private const int PASSWORD_MAX_BYTES = 72;

    protected $signature = 'hcds:biuro-dodaj
        {name? : Imię i nazwisko}
        {email? : Adres e-mail (login i adres kodów logowania)}
        {--role=biuro : Rola: biuro albo piotr}';

    protected $description = 'Zakłada konto Biura HCDS (hasło wpisywane ukryte).';

    public function handle(AuditLog $auditLog): int
    {
        $name = trim((string) ($this->argument('name') ?? $this->ask('Imię i nazwisko')));
        $email = (string) EmailAddress::normalize((string) ($this->argument('email') ?? $this->ask('Adres e-mail')));
        $role = OfficeRole::tryFrom((string) $this->option('role'));

        if ($name === '') {
            $this->error('Podaj imię i nazwisko.');

            return self::FAILURE;
        }
        if (preg_match(EmailAddress::FORM_PATTERN, $email) !== 1) {
            $this->error('Podaj poprawny adres e-mail.');

            return self::FAILURE;
        }
        if ($role === null) {
            $this->error('Rola musi być: biuro albo piotr.');

            return self::FAILURE;
        }
        if (OfficeUser::query()->where('email', $email)->exists()) {
            $this->error('Konto Biura z tym adresem już istnieje.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Hasło (co najmniej ' . self::PASSWORD_MIN_CHARS . ' znaków)');
        if (mb_strlen($password) < self::PASSWORD_MIN_CHARS) {
            $this->error('Hasło ma mieć co najmniej ' . self::PASSWORD_MIN_CHARS . ' znaków.');

            return self::FAILURE;
        }
        if (strlen($password) > self::PASSWORD_MAX_BYTES) {
            $this->error('Hasło może mieć najwyżej ' . self::PASSWORD_MAX_BYTES . ' bajty.');

            return self::FAILURE;
        }
        if ((string) $this->secret('Powtórz hasło') !== $password) {
            $this->error('Hasła się różnią.');

            return self::FAILURE;
        }

        $user = OfficeUser::query()->create(['name' => $name, 'email' => $email, 'password' => $password, 'role' => $role]);
        $auditLog->record('system', 'office.user_created', $user, ['rola' => $role->value]);
        $this->info("Dodano konto Biura: {$email} (rola {$role->value}).");

        return self::SUCCESS;
    }
}
