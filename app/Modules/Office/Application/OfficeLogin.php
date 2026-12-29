<?php

declare(strict_types=1);

namespace App\Modules\Office\Application;

use App\Modules\Office\Domain\OfficeUser;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Domain\EmailAddress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

// Logowanie do Biura HCDS (plan etapu B, 5.6): e-mail i hasło, bez drugiego kroku (decyzja z 28.12.2026).
// Po 10 błędach hasła konto jest zablokowane na 15 minut.
final class OfficeLogin
{
    public const int MAX_FAILURES = 10;

    public const int LOCK_MINUTES = 15;

    // bcrypt bierze pod uwagę najwyżej 72 bajty.
    private const int PASSWORD_MAX_BYTES = 72;

    private static ?string $dummyHash = null;

    public function __construct(private readonly AuditLog $auditLog)
    {
    }

    // Konto, gdy e-mail i hasło się zgadzają; null w każdym innym przypadku (bez zdradzania, który się nie zgadza).
    public function checkPassword(string $email, string $password): ?OfficeUser
    {
        $user = OfficeUser::query()->where('email', EmailAddress::normalize($email))->first();
        if ($user === null) {
            // Ten sam koszt co przy istniejącym koncie: czas odpowiedzi nie zdradza, czy adres jest w bazie.
            Hash::check($password, self::$dummyHash ??= Hash::make(bin2hex(random_bytes(8))));

            return null;
        }

        return strlen($password) <= self::PASSWORD_MAX_BYTES && Hash::check($password, (string) $user->password) ? $user : null;
    }

    // Nieudana próba: wpis w dzienniku i licznik konta. Zwraca true, gdy ta próba zablokowała konto.
    public function registerFailure(?OfficeUser $user, ?string $ip): bool
    {
        $this->auditLog->record('system', 'office.login_failed', $user, [], $ip);
        if ($user === null) {
            return false;
        }

        return DB::transaction(function () use ($user, $ip): bool {
            $locked = OfficeUser::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $attempts = $locked->failed_attempts + 1;

            if ($attempts < self::MAX_FAILURES) {
                $locked->forceFill(['failed_attempts' => $attempts])->save();

                return false;
            }

            $locked->forceFill(['failed_attempts' => 0, 'locked_until' => now()->addMinutes(self::LOCK_MINUTES)])->save();
            $this->auditLog->record('system', 'office.login_locked', $locked, [], $ip);

            return true;
        });
    }

    public function succeeded(OfficeUser $user, ?string $ip): void
    {
        $user->forceFill(['failed_attempts' => 0, 'locked_until' => null])->save();
        $this->auditLog->record($user, 'office.logged_in', $user, [], $ip);
    }
}
