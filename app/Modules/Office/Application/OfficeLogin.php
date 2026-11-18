<?php

declare(strict_types=1);

namespace App\Modules\Office\Application;

use App\Modules\Office\Domain\OfficeLoginCode;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Domain\EmailAddress;
use App\Modules\SharedKernel\Infrastructure\Mail\TemplateMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

// Logowanie do Biura HCDS (plan etapu B, 5.6): hasło, potem kod 6 cyfr e-mailem.
// Kod ważny 10 minut i jednorazowy; w bazie tylko HMAC-SHA256 z kluczem APP_KEY, porównanie przez hash_equals.
// Najwyżej 3 kody na 15 minut na konto. Po 10 błędach hasła albo kodu łącznie konto jest zablokowane na 15 minut.
final class OfficeLogin
{
    public const int CODE_TTL_MINUTES = 10;

    public const int CODES_PER_WINDOW = 3;

    public const int CODE_WINDOW_MINUTES = 15;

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

    // Nieudana próba (hasło albo kod): wpis w dzienniku i licznik konta. Zwraca true, gdy ta próba zablokowała konto.
    public function registerFailure(?OfficeUser $user, string $step, ?string $ip): bool
    {
        $this->auditLog->record('system', 'office.login_failed', $user, ['krok' => $step], $ip);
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
            // Zablokowane konto nie przyjmie już żadnego z wysłanych kodów.
            $locked->loginCodes()->whereNull('used_at')->update(['used_at' => now()]);
            $this->auditLog->record('system', 'office.login_locked', $locked, [], $ip);

            return true;
        });
    }

    // Nowy kod albo null, gdy w ostatnich 15 minutach powstały już 3 kody. $ignoreLimit tylko dla polecenia awaryjnego.
    public function issueCode(OfficeUser $user, bool $ignoreLimit = false): ?string
    {
        return DB::transaction(function () use ($user, $ignoreLimit): ?string {
            OfficeUser::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            $recent = $user->loginCodes()->where('created_at', '>=', now()->subMinutes(self::CODE_WINDOW_MINUTES))->count();
            if (! $ignoreLimit && $recent >= self::CODES_PER_WINDOW) {
                return null;
            }

            $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
            $user->loginCodes()->create([
                'code_hmac' => self::hmac((int) $user->getKey(), $code),
                'expires_at' => now()->addMinutes(self::CODE_TTL_MINUTES),
            ]);

            return $code;
        });
    }

    // Wysyłka od razu, bez kolejki: kod jest ważny tylko 10 minut. False, gdy poczta nie działa.
    public function sendCode(OfficeUser $user, string $code): bool
    {
        try {
            Mail::to($user->email)->sendNow(new TemplateMail('biuro_kod_logowania', ['imie' => $user->name, 'kod' => $code]));

            return true;
        } catch (Throwable $exception) {
            Log::error('Nie udało się wysłać kodu logowania Biura.', ['office_user_id' => $user->getKey(), 'error' => $exception->getMessage()]);

            return false;
        }
    }

    // Sprawdza kod i od razu go zużywa. Pozostałe kody konta przestają działać po udanym logowaniu.
    public function verifyCode(OfficeUser $user, string $input): bool
    {
        $code = preg_replace('/\s+/', '', $input) ?? '';
        if (preg_match('/^\d{6}$/', $code) !== 1) {
            return false;
        }

        $expected = self::hmac((int) $user->getKey(), $code);
        $candidates = $user->loginCodes()->whereNull('used_at')->where('expires_at', '>', now())->get();
        foreach ($candidates as $candidate) {
            if (hash_equals($candidate->code_hmac, $expected)) {
                // Jednorazowy także przy dwóch równoczesnych zapytaniach: zużywa go tylko pierwsze.
                $used = OfficeLoginCode::query()->whereKey($candidate->getKey())->whereNull('used_at')->update(['used_at' => now()]);
                if ($used !== 1) {
                    return false;
                }
                $user->loginCodes()->whereNull('used_at')->update(['used_at' => now()]);

                return true;
            }
        }

        $latest = $candidates->sortByDesc('id')->first();
        if ($latest instanceof OfficeLoginCode) {
            OfficeLoginCode::query()->whereKey($latest->getKey())->increment('attempts');
        }

        return false;
    }

    public function succeeded(OfficeUser $user, ?string $ip): void
    {
        $user->forceFill(['failed_attempts' => 0, 'locked_until' => null])->save();
        $this->auditLog->record($user, 'office.logged_in', $user, [], $ip);
    }

    public static function hmac(int $userId, string $code): string
    {
        return hash_hmac('sha256', $userId . '|' . $code, self::key());
    }

    private static function key(): string
    {
        $key = (string) config('app.key');
        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);
            $key = $decoded === false ? $key : $decoded;
        }

        return $key;
    }
}
