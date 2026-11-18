<?php

declare(strict_types=1);

namespace App\Modules\Partners\Application;

use App\Modules\Partners\Domain\Partner;
use Illuminate\Support\Facades\URL;

// Link "Potwierdź adres": podpis liczony ze ścieżki (bez hosta), a adres budowany wyłącznie z APP_URL,
// więc nagłówek Host z zapytania nigdy nie trafia do e-maila. Link ważny 48 godzin.
final class EmailVerificationLink
{
    public const int VALID_HOURS = 48;

    public function for(Partner $partner): string
    {
        $path = URL::temporarySignedRoute(
            'panel.weryfikacja',
            now()->addHours(self::VALID_HOURS),
            ['id' => $partner->getKey(), 'hash' => self::hash($partner)],
            absolute: false,
        );

        return rtrim((string) config('app.url'), '/') . $path;
    }

    // Link przestaje działać po zmianie adresu e-mail.
    public static function hash(Partner $partner): string
    {
        return sha1((string) $partner->email);
    }
}
