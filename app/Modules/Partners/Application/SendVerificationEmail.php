<?php

declare(strict_types=1);

namespace App\Modules\Partners\Application;

use App\Modules\Partners\Domain\Partner;
use App\Modules\SharedKernel\Infrastructure\Mail\TemplateMail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

// E-mail "Potwierdź adres": po rejestracji i na prośbę z Panelu ("wyślij ponownie").
final class SendVerificationEmail
{
    private const int RESEND_PER_15_MINUTES = 1;

    private const int RESEND_PER_DAY = 3;

    public function __construct(private readonly EmailVerificationLink $verificationLink)
    {
    }

    public function send(Partner $partner): void
    {
        // Kolejka po zatwierdzeniu transakcji (TemplateMail::afterCommit).
        Mail::to($partner->email)->queue(new TemplateMail('potwierdz_adres', [
            'imie' => $partner->imie_nazwisko,
            'link' => $this->verificationLink->for($partner),
        ], partnerId: (int) $partner->getKey()));
    }

    // Ponowna wysyłka z Panelu: najwyżej 1 na 15 minut i 3 na dobę na adres. Zwraca false, gdy limit nie pozwala.
    public function resend(Partner $partner): bool
    {
        if ($partner->hasVerifiedEmail()) {
            return true;
        }

        $key = 'potwierdz-adres:' . hash('sha256', (string) $partner->email);
        if (RateLimiter::tooManyAttempts($key . ':15m', self::RESEND_PER_15_MINUTES)
            || RateLimiter::tooManyAttempts($key . ':24h', self::RESEND_PER_DAY)) {
            return false;
        }
        RateLimiter::hit($key . ':15m', 15 * 60);
        RateLimiter::hit($key . ':24h', 24 * 60 * 60);

        $this->send($partner);

        return true;
    }
}
