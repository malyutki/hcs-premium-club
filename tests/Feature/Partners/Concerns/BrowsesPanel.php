<?php

declare(strict_types=1);

namespace Tests\Feature\Partners\Concerns;

use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeKind;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Partners\Domain\Partner;
use Illuminate\Testing\TestResponse;

// Panel jak w przeglądarce: każda "przeglądarka" ma własne ciasteczka, a między zapytaniami
// zapominamy zalogowanego użytkownika i dane sesji w pamięci. Stan przechodzi więc wyłącznie przez ciasteczko sesji.
trait BrowsesPanel
{
    public const string PASSWORD = 'bezpieczne-haslo';

    /** @var array<string, array<string, string>> */
    private array $jars = [];

    /** @param array<string, mixed> $data */
    protected function visit(string $method, string $uri, array $data = [], string $browser = 'a', array $headers = [], string $ip = '203.0.113.10'): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->app['session']->driver()->flush();

        $server = array_merge($this->transformHeadersToServerVars($headers), ['REMOTE_ADDR' => $ip]);
        $response = $this->call($method, $uri, $data, $this->jars[$browser] ?? [], [], $server);

        foreach ($response->headers->getCookies() as $cookie) {
            // Względem czasu testu: Cookie::isCleared() porównuje z prawdziwym zegarem i psuje testy z travelTo() w przeszłość.
            if ($cookie->getExpiresTime() !== 0 && $cookie->getExpiresTime() <= now()->getTimestamp()) {
                unset($this->jars[$browser][$cookie->getName()]);
            } else {
                $this->jars[$browser][$cookie->getName()] = (string) $cookie->getValue();
            }
        }

        return $response;
    }

    protected function login(Partner $partner, string $browser = 'a', string $password = self::PASSWORD, string $ip = '203.0.113.10'): TestResponse
    {
        return $this->visit('POST', '/panel/logowanie', ['email' => $partner->email, 'password' => $password], $browser, ip: $ip);
    }

    /** @param array<string, mixed> $attributes */
    protected function makePartner(array $attributes = []): Partner
    {
        static $number = 0;
        $number++;

        $partner = new Partner([
            'imie_nazwisko' => 'Partner ' . $number,
            'email' => 'partner' . $number . '@example.com',
            'password' => self::PASSWORD,
            'zawod' => 'dietetyk kliniczny',
            'profil_url' => 'https://example.com/partner' . $number,
        ]);
        $partner->forceFill(array_merge(['email_verified_at' => now()], $attributes))->save();

        return $partner->fresh();
    }

    protected function giveCode(Partner $partner, string $code, DiscountCodeStatus $status = DiscountCodeStatus::Aktywny, DiscountCodeKind $kind = DiscountCodeKind::Pierwszy, ?string $reason = null): DiscountCode
    {
        $row = new DiscountCode(['code' => $code, 'kind' => $kind, 'status' => $status]);
        $row->forceFill(['office_reason' => $reason]);
        $partner->discountCodes()->save($row);

        return $row;
    }
}
