<?php

declare(strict_types=1);

namespace App\Modules\Partners\Application;

use App\Modules\Partners\Domain\Partner;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Application\Settings;
use App\Modules\SharedKernel\Domain\EmailAddress;
use App\Modules\SharedKernel\Infrastructure\Mail\TemplateMail;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

// Rejestracja Partnera (plik 02 §2, plan etapu B 5.1). Ten sam adres nie zakłada drugiego konta:
// odpowiedź jest taka sama, a na adres idzie "masz już konto" (najwyżej 1 na 15 minut i 3 na dobę).
final class RegisterPartner
{
    private const int EXISTING_NOTICE_PER_15_MINUTES = 1;

    private const int EXISTING_NOTICE_PER_DAY = 3;

    public function __construct(
        private readonly Settings $settings,
        private readonly AuditLog $auditLog,
        private readonly SendVerificationEmail $verificationEmail,
    ) {
    }

    /** @param array<string, mixed> $data dane po walidacji */
    public function handle(array $data, ?string $ip): void
    {
        $email = (string) EmailAddress::normalize((string) $data['email']);
        $existing = Partner::query()->where('email', $email)->first();

        if ($existing !== null) {
            // Ten sam koszt co przy nowym koncie: czas odpowiedzi nie zdradza, że adres jest w bazie.
            Hash::make((string) $data['haslo']);
            $this->notifyExisting($existing);

            return;
        }

        try {
            DB::transaction(fn () => $this->create($data, $ip));
        } catch (UniqueConstraintViolationException) {
            // Dwa równoczesne zgłoszenia na ten sam adres: drugie traktujemy jak istniejące konto.
            $existing = Partner::query()->where('email', $email)->first();
            if ($existing !== null) {
                $this->notifyExisting($existing);
            }
        }
    }

    /** @param array<string, mixed> $data */
    private function create(array $data, ?string $ip): void
    {
        $now = now();
        $partner = new Partner([
            'imie_nazwisko' => $data['imie_nazwisko'],
            'email' => $data['email'],
            'password' => $data['haslo'],
            'zawod' => $data['zawod'],
            'profil_url' => $data['profil_url'],
            'telefon' => $data['telefon'] ?? null,
            'utm_source' => $data['utm_source'] ?? null,
            'utm_medium' => $data['utm_medium'] ?? null,
            'utm_campaign' => $data['utm_campaign'] ?? null,
            'utm_content' => $data['utm_content'] ?? null,
        ]);
        $partner->forceFill([
            'regulamin_version' => (string) $this->settings->get('regulamin_version'),
            'regulamin_accepted_at' => $now,
            'consents_version' => (int) $this->settings->get('consents_version'),
            'apz_declared_at' => $now,
            'data_consent_at' => $now,
            'newsletter_consent_at' => ($data['newsletter'] ?? false) === true ? $now : null,
        ])->save();

        $this->auditLog->record($partner, 'partner.registered', $partner, [], $ip);

        $this->verificationEmail->send($partner);

        $office = trim((string) $this->settings->get('biuro_email'));
        if ($office === '') {
            Log::warning('Brak adresu Biura (ustawienie biuro_email): powiadomienie o nowym profilu nie zostało wysłane.', ['partner_id' => $partner->getKey()]);

            return;
        }
        Mail::to($office)->queue(new TemplateMail('biuro_nowy_profil', [
            'imie' => $partner->imie_nazwisko,
            'link' => rtrim((string) config('app.url'), '/') . '/biuro',
        ], partnerId: (int) $partner->getKey()));
    }

    private function notifyExisting(Partner $partner): void
    {
        $key = 'masz-juz-konto:' . hash('sha256', (string) $partner->email);
        if (RateLimiter::tooManyAttempts($key . ':15m', self::EXISTING_NOTICE_PER_15_MINUTES)
            || RateLimiter::tooManyAttempts($key . ':24h', self::EXISTING_NOTICE_PER_DAY)) {
            return;
        }
        RateLimiter::hit($key . ':15m', 15 * 60);
        RateLimiter::hit($key . ':24h', 24 * 60 * 60);

        Mail::to($partner->email)->queue(new TemplateMail('masz_juz_konto', [
            'imie' => $partner->imie_nazwisko,
            'link' => rtrim((string) config('app.url'), '/') . '/panel',
        ], partnerId: (int) $partner->getKey()));
    }
}
