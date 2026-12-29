<?php

declare(strict_types=1);

namespace App\Modules\SharedKernel\Infrastructure\Laravel;

use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Application\EmailTemplates;
use App\Modules\SharedKernel\Application\Settings;
use App\Modules\SharedKernel\Domain\ShopCodes;
use App\Modules\SharedKernel\Domain\ShopCodesClient;
use App\Modules\SharedKernel\Infrastructure\ShopCodes\HttpShopCodesClient;
use App\Modules\SharedKernel\Infrastructure\ShopCodes\ManualShopCodes;
use Illuminate\Support\ServiceProvider;

final class SharedKernelServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Jedna instancja na zapytanie: ustawienia czytane z bazy raz, bez pamięci między zapytaniami.
        $this->app->scoped(Settings::class, static fn ($app): Settings => new Settings((array) $app['config']->get('hcds.settings', [])));
        $this->app->scoped(EmailTemplates::class, static fn (): EmailTemplates => new EmailTemplates(require resource_path('content/emaile.php')));
        $this->app->singleton(AuditLog::class);
        $this->app->scoped(ShopCodes::class, ManualShopCodes::class);
        $this->app->bind(ShopCodesClient::class, static fn (): ShopCodesClient => new HttpShopCodesClient(
            (string) config('hcds.shop_api_url'),
            (string) config('hcds.shop_codes_api_token'),
        ));
    }

    public function boot(): void
    {
        // Sesje, cache, kolejka oraz ustawienia, szablony e-maili i dziennik.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        // Widok e-maili z szablonów (TemplateMail).
        $this->loadViewsFrom(__DIR__ . '/../Mail/Resources/views', 'shared');
    }
}
