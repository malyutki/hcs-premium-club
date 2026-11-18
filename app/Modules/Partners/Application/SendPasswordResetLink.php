<?php

declare(strict_types=1);

namespace App\Modules\Partners\Application;

use App\Modules\Partners\Domain\Partner;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Domain\EmailAddress;
use App\Modules\SharedKernel\Infrastructure\Mail\TemplateMail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Timebox;

// Odzyskiwanie hasła (plan etapu B, 5.3): link ważny 60 minut i jednorazowy (broker "partners" w config/auth.php),
// zbudowany wyłącznie z APP_URL. Znany i nieznany adres dają tę samą odpowiedź i podobny czas odpowiedzi.
final class SendPasswordResetLink
{
    // Dłużej niż utworzenie tokenu (bcrypt) i zapis, więc czas odpowiedzi nie zdradza, czy adres jest w bazie.
    private const int MIN_MICROSECONDS = 400_000;

    public function __construct(private readonly AuditLog $auditLog)
    {
    }

    public function handle(string $email, ?string $ip): void
    {
        $email = (string) EmailAddress::normalize($email);

        (new Timebox())->call(function () use ($email, $ip): void {
            Password::broker('partners')->sendResetLink(['email' => $email], function (Partner $partner, string $token) use ($ip): void {
                Mail::to($partner->email)->queue(new TemplateMail('odzyskiwanie_hasla', [
                    'imie' => $partner->imie_nazwisko,
                    'link' => self::link($token, (string) $partner->email),
                ], partnerId: (int) $partner->getKey()));
                $this->auditLog->record($partner, 'partner.password_reset_requested', $partner, [], $ip);
            });
        }, self::MIN_MICROSECONDS);
    }

    public static function link(string $token, string $email): string
    {
        return rtrim((string) config('app.url'), '/') . '/panel/haslo/' . rawurlencode($token) . '?email=' . rawurlencode($email);
    }
}
