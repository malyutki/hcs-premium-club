<?php

declare(strict_types=1);

namespace Tests\Feature\SharedKernel;

use App\Modules\SharedKernel\Application\Settings;
use App\Modules\SharedKernel\Domain\ShopCodes;
use App\Modules\SharedKernel\Infrastructure\ShopCodes\ManualShopCodes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ManualShopCodesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_manual_adapter_is_bound_to_the_interface(): void
    {
        self::assertInstanceOf(ManualShopCodes::class, $this->app->make(ShopCodes::class));
    }

    public function test_no_code_exists_before_the_office_pastes_the_list(): void
    {
        self::assertFalse($this->app->make(ShopCodes::class)->exists('ANNA5'));
    }

    public function test_codes_from_the_pasted_list_are_found_regardless_of_case(): void
    {
        $this->app->make(Settings::class)->set('shop_codes', ['ANNA5', ' zima2026 ', 'Lato']);
        $codes = $this->app->make(ShopCodes::class);

        self::assertTrue($codes->exists('ANNA5'));
        self::assertTrue($codes->exists('anna5'));
        self::assertTrue($codes->exists('ZIMA2026'));
        self::assertTrue($codes->exists(' lato '));
        self::assertFalse($codes->exists('ANNA'));
        self::assertFalse($codes->exists(''));
    }

    public function test_a_list_stored_as_pasted_text_is_split_into_codes(): void
    {
        $this->app->make(Settings::class)->set('shop_codes', "ANNA5\r\nzima2026; LATO,JESIEN");
        $codes = $this->app->make(ShopCodes::class);

        foreach (['anna5', 'ZIMA2026', 'lato', 'jesien'] as $code) {
            self::assertTrue($codes->exists($code), $code);
        }
        self::assertFalse($codes->exists('ZIMA'));
    }
}
