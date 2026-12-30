<?php

declare(strict_types=1);

namespace Tests\Feature\SharedKernel;

use App\Modules\Office\Presentation\Http\Controllers\SettingsController;
use App\Modules\SharedKernel\Application\Settings;
use App\Modules\SharedKernel\Domain\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

final class SettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_defaults_come_from_the_config_file(): void
    {
        $settings = $this->app->make(Settings::class);

        self::assertSame('PC_', $settings->get('identifier_prefix'));
        self::assertSame(['HCDS'], $settings->get('identifier_past_prefixes'));
        self::assertSame(4, $settings->get('code_min'));
        self::assertSame(16, $settings->get('code_max'));
        self::assertSame('^[A-Z0-9]+$', $settings->get('code_pattern'));
        self::assertSame('4 z 01.12.2026', $settings->get('regulamin_version'));
        self::assertSame(1, $settings->get('consents_version'));
        self::assertSame([], $settings->get('shop_codes'));
        self::assertNull($settings->get('shop_codes_updated_at'));
        self::assertArrayHasKey('biuro_email', $settings->all());
    }

    // Domyślne prefiksy spełniają tę samą zasadę co ustawienia Biura: same litery A-Z, od 1 do 8.
    public function test_default_identifier_prefixes_are_letters_only(): void
    {
        $settings = $this->app->make(Settings::class);

        foreach ([$settings->default('identifier_prefix'), ...(array) $settings->default('identifier_past_prefixes')] as $prefix) {
            self::assertMatchesRegularExpression(SettingsController::PREFIX_PATTERN, (string) $prefix);
        }
    }

    public function test_biuro_email_default_follows_the_environment(): void
    {
        config(['hcds.settings.biuro_email' => 'biuro@example.com']);
        $this->app->forgetScopedInstances();

        self::assertSame('biuro@example.com', $this->app->make(Settings::class)->get('biuro_email'));
    }

    public function test_a_stored_value_overrides_the_default_and_keeps_its_type(): void
    {
        $settings = $this->app->make(Settings::class);

        $settings->set('code_max', 12);
        $settings->set('identifier_past_prefixes', ['HC', 'PNB']);
        $settings->set('shop_codes_updated_at', null);

        self::assertSame(12, $settings->get('code_max'));
        self::assertSame(['HC', 'PNB'], $settings->get('identifier_past_prefixes'));
        self::assertNull($settings->get('shop_codes_updated_at'));
        self::assertSame(4, $settings->get('code_min'));
        self::assertDatabaseHas('settings', ['key' => 'code_max']);

        $this->app->forgetScopedInstances();
        self::assertSame(['HC', 'PNB'], $this->app->make(Settings::class)->get('identifier_past_prefixes'));
    }

    public function test_forget_restores_the_default(): void
    {
        $settings = $this->app->make(Settings::class);
        $settings->set('identifier_prefix', 'HCX');
        $settings->forget('identifier_prefix');

        self::assertSame('PC_', $settings->get('identifier_prefix'));
        self::assertSame(0, Setting::query()->count());
    }

    public function test_unknown_keys_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->app->make(Settings::class)->set('nieznane', 1);
    }

    public function test_rows_for_unknown_keys_do_not_leak_into_all(): void
    {
        Setting::query()->create(['key' => 'stary_klucz', 'value' => 'x']);

        self::assertArrayNotHasKey('stary_klucz', $this->app->make(Settings::class)->all());
    }
}
