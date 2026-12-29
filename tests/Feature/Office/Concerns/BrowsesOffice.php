<?php

declare(strict_types=1);

namespace Tests\Feature\Office\Concerns;

use App\Modules\Office\Domain\OfficeUser;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Partners\Concerns\BrowsesPanel;

// Biuro jak w przeglądarce (BrowsesPanel: osobne ciasteczka, stan tylko przez ciasteczko sesji) plus logowanie e-mailem i hasłem.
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

    protected function loginOffice(OfficeUser $user, string $browser = 'b'): void
    {
        $this->officePassword($user, $browser)->assertRedirect('/biuro');
        self::assertAuthenticatedAs($user, 'office');
    }

    /** @param array<string, mixed> $data */
    protected function office(string $method, string $uri, array $data = [], string $browser = 'b'): TestResponse
    {
        return $this->visit($method, $uri, $data, $browser, ip: '198.51.100.20');
    }
}
