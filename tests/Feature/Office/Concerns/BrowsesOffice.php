<?php

declare(strict_types=1);

namespace Tests\Feature\Office\Concerns;

use App\Modules\Office\Domain\OfficeUser;
use App\Modules\SharedKernel\Infrastructure\Mail\TemplateMail;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Partners\Concerns\BrowsesPanel;

// Biuro jak w przeglądarce (BrowsesPanel: osobne ciasteczka, stan tylko przez ciasteczko sesji) plus logowanie hasłem i kodem z e-maila.
// Wymaga Mail::fake() w setUp.
trait BrowsesOffice
{
    use BrowsesPanel;

    public const string OFFICE_PASSWORD = 'haslo-biura-12345';

    /** @param array<string, mixed> $attributes */
    protected function makeOfficeUser(array $attributes = []): OfficeUser
    {
        static $number = 0;
        $number++;

        return OfficeUser::query()->create(array_merge([
            'name' => 'Biuro ' . $number,
            'email' => 'biuro' . $number . '@example.com',
            'password' => self::OFFICE_PASSWORD,
            'role' => 'biuro',
        ], $attributes));
    }

    protected function officePassword(OfficeUser $user, string $browser = 'b', string $password = self::OFFICE_PASSWORD, string $ip = '198.51.100.20'): TestResponse
    {
        return $this->visit('POST', '/biuro/logowanie', ['email' => $user->email, 'password' => $password], $browser, ip: $ip);
    }

    protected function officeCode(string $code, string $browser = 'b', string $ip = '198.51.100.20'): TestResponse
    {
        return $this->visit('POST', '/biuro/kod', ['kod' => $code], $browser, ip: $ip);
    }

    // Ostatni kod logowania wysłany e-mailem na adres konta.
    protected function lastSentCode(OfficeUser $user): ?string
    {
        $mail = Mail::sent(TemplateMail::class, static fn (TemplateMail $m): bool => $m->templateKey === 'biuro_kod_logowania' && $m->hasTo($user->email))->last();

        return $mail?->values['kod'] ?? null;
    }

    protected function loginOffice(OfficeUser $user, string $browser = 'b'): void
    {
        $this->officePassword($user, $browser)->assertRedirect('/biuro');
        $code = $this->lastSentCode($user);
        self::assertNotNull($code);
        $this->officeCode($code, $browser)->assertRedirect('/biuro');
    }

    /** @param array<string, mixed> $data */
    protected function office(string $method, string $uri, array $data = [], string $browser = 'b'): TestResponse
    {
        return $this->visit($method, $uri, $data, $browser, ip: '198.51.100.20');
    }
}
