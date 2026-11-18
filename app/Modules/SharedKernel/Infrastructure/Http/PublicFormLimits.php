<?php

declare(strict_types=1);

namespace App\Modules\SharedKernel\Infrastructure\Http;

use App\Modules\SharedKernel\Domain\EmailAddress;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Limity publicznych formularzy (plan etapu B, 5.1): 20 na IP na godzinę i 3 na adres e-mail na godzinę.
final class PublicFormLimits
{
    public const int PER_IP_PER_HOUR = 20;

    public const int PER_EMAIL_PER_HOUR = 3;

    /** @return list<Limit> */
    public static function for(Request $request): array
    {
        $limits = [self::limit(self::PER_IP_PER_HOUR, 'ip:' . self::ipKey($request->ip()))];
        $email = $request->json('email');
        if (is_string($email) && trim($email) !== '') {
            $limits[] = self::limit(self::PER_EMAIL_PER_HOUR, 'email:' . hash('sha256', (string) EmailAddress::normalize($email)));
        }

        return $limits;
    }

    // IPv6 liczone po prefiksie /64: jedno łącze zwykle dostaje całą taką pulę adresów.
    public static function ipKey(?string $ip): string
    {
        if ($ip !== null && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            $packed = inet_pton($ip);
            if ($packed !== false) {
                return (string) inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8)) . '/64';
            }
        }

        return (string) $ip;
    }

    private static function limit(int $perHour, string $key): Limit
    {
        return Limit::perHour($perHour)->by($key)
            ->response(static fn (Request $request, array $headers): JsonResponse => new JsonResponse(['error' => 'limit'], 429, $headers));
    }
}
