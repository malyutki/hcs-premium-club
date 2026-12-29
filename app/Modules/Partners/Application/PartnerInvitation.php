<?php

declare(strict_types=1);

namespace App\Modules\Partners\Application;

use App\Modules\Partners\Domain\Partner;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Application\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

// Pierwsze wejście osoby dodanej przez Biuro: link, pod którym sama ustawia hasło i zaznacza zgody.
// Podpis liczony ze ścieżki, a adres z APP_URL (jak EmailVerificationLink). Skrót obejmuje e-mail i skrót hasła,
// więc link przestaje działać po ustawieniu hasła i po zmianie adresu.
final class PartnerInvitation
{
    public const int VALID_DAYS = 14;

    public function __construct(
        private readonly Settings $settings,
        private readonly AuditLog $auditLog,
    ) {
    }

    public static function url(Partner $partner): string
    {
        return rtrim((string) config('app.url'), '/') . self::path($partner);
    }

    public static function path(Partner $partner): string
    {
        return URL::temporarySignedRoute(
            'panel.zaproszenie',
            now()->addDays(self::VALID_DAYS),
            ['id' => $partner->getKey(), 'hash' => self::hash($partner)],
            absolute: false,
        );
    }

    // Osoba z linku; null, gdy zaproszenia już nie da się przyjąć.
    public static function find(int $id, string $hash): ?Partner
    {
        $partner = Partner::query()->find($id);

        return $partner !== null && self::matches($partner, $hash) ? $partner : null;
    }

    public function accept(int $id, string $hash, string $password, bool $newsletter, ?string $ip): ?Partner
    {
        return DB::transaction(function () use ($id, $hash, $password, $newsletter, $ip): ?Partner {
            // Blokada wiersza: ten sam link wysłany dwa razy naraz ustawia hasło raz.
            $partner = Partner::query()->whereKey($id)->lockForUpdate()->first();
            if ($partner === null || ! self::matches($partner, $hash)) {
                return null;
            }

            $now = now();
            $partner->forceFill([
                'password' => $password,
                'email_verified_at' => $partner->email_verified_at ?? $now,
                'regulamin_version' => (string) $this->settings->get('regulamin_version'),
                'regulamin_accepted_at' => $now,
                'consents_version' => (int) $this->settings->get('consents_version'),
                'apz_declared_at' => $now,
                'data_consent_at' => $now,
                'newsletter_consent_at' => $newsletter ? $now : null,
            ])->save();
            $this->auditLog->record($partner, 'partner.invitation_accepted', $partner, [], $ip);

            return $partner;
        });
    }

    private static function matches(Partner $partner, string $hash): bool
    {
        return $partner->invitationPending() && ! $partner->isLockedOut() && hash_equals(self::hash($partner), $hash);
    }

    private static function hash(Partner $partner): string
    {
        return hash_hmac('sha256', $partner->email . '|' . $partner->getAuthPassword(), (string) config('app.key'));
    }
}
