<?php

declare(strict_types=1);

namespace App\Modules\Partners\Application;

use App\Modules\SharedKernel\Domain\EmailAddress;
use App\Modules\SharedKernel\Infrastructure\Http\PublicFormLimits;
use Illuminate\Support\Facades\RateLimiter;

// Blokady logowania Partnera (plan etapu B, 5.3): 5 nieudanych prób na e-mail i IP, 10 na sam e-mail,
// potem 15 minut przerwy liczonych od chwili blokady. Klucze ze skrótu adresu, bez adresu w pamięci podręcznej.
final class LoginThrottle
{
    public const int PER_EMAIL_AND_IP = 5;

    public const int PER_EMAIL = 10;

    public const int LOCKOUT_SECONDS = 15 * 60;

    public function locked(string $email, ?string $ip): bool
    {
        foreach (array_keys($this->keys($email, $ip)) as $key) {
            if (RateLimiter::attempts($key . ':blokada') > 0) {
                return true;
            }
        }

        return false;
    }

    // Zwraca true, gdy ta próba założyła blokadę.
    public function failed(string $email, ?string $ip): bool
    {
        $lockedNow = false;
        foreach ($this->keys($email, $ip) as $key => $limit) {
            RateLimiter::hit($key, self::LOCKOUT_SECONDS);
            if (RateLimiter::attempts($key) >= $limit) {
                RateLimiter::hit($key . ':blokada', self::LOCKOUT_SECONDS);
                RateLimiter::clear($key);
                $lockedNow = true;
            }
        }

        return $lockedNow;
    }

    // Po udanym logowaniu licznik dla tego adresu i IP zaczyna się od zera.
    public function succeeded(string $email, ?string $ip): void
    {
        foreach (array_keys($this->keys($email, $ip)) as $key) {
            RateLimiter::clear($key);
        }
    }

    /** @return array<string, int> klucz => liczba prób */
    private function keys(string $email, ?string $ip): array
    {
        $hash = hash('sha256', (string) EmailAddress::normalize($email));

        return [
            'panel-logowanie:' . $hash . ':' . PublicFormLimits::ipKey($ip) => self::PER_EMAIL_AND_IP,
            'panel-logowanie:' . $hash => self::PER_EMAIL,
        ];
    }
}
