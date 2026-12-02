<?php

declare(strict_types=1);

namespace App\Modules\Programme\Infrastructure\Laravel;

use App\Modules\Programme\Application\ProgrammeCatalog;
use App\Modules\Programme\Application\ShopOrdersClient;
use App\Modules\Programme\Domain\CatalogBundle;
use App\Modules\Programme\Domain\LedgerEntry;
use App\Modules\Programme\Domain\ShopOrder;
use App\Modules\Programme\Infrastructure\Shop\HttpShopOrdersClient;
use App\Modules\Programme\Presentation\Console\CloseMonthCommand;
use App\Modules\Programme\Presentation\Console\ImportCatalogCommand;
use App\Modules\Programme\Presentation\Console\ShopCodeCommand;
use App\Modules\Programme\Presentation\Console\SyncShopOrdersCommand;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\ServiceProvider;

// Program partnerski (plan etapu C): katalog z punktami, zamówienia ze sklepu PNB, księga faktów.
final class ProgrammeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ProgrammeCatalog::class);
        $this->app->bind(ShopOrdersClient::class, static fn (): ShopOrdersClient => new HttpShopOrdersClient(
            (string) config('hcds.shop_api_url'),
            (string) config('hcds.shop_api_token'),
        ));
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        Relation::morphMap([
            'catalog_bundle' => CatalogBundle::class,
            'shop_order' => ShopOrder::class,
            'ledger_entry' => LedgerEntry::class,
        ]);
        if ($this->app->runningInConsole()) {
            $this->commands([ImportCatalogCommand::class, SyncShopOrdersCommand::class, ShopCodeCommand::class, CloseMonthCommand::class]);
        }
        $this->callAfterResolving(Schedule::class, static function (Schedule $schedule): void {
            // Zamknięcie poprzedniego miesiąca: codziennie o 3:00, działa tylko raz na miesiąc (kolejne próby nic nie robią),
            // a przy remisie na granicy czeka na decyzję Biura i ponawia podgląd.
            $schedule->command('hcds:zamkniecie-miesiaca')->dailyAt('03:00')->timezone('Europe/Warsaw')->withoutOverlapping(60);
            // Tylko gdy API sklepu jest skonfigurowane; bez tego podgląd działa jak dotąd.
            if ((string) config('hcds.shop_api_url') !== '' && (string) config('hcds.shop_api_token') !== '') {
                $schedule->command('hcds:zamowienia-synchronizuj')->everyFifteenMinutes()->withoutOverlapping(30);
            }
        });
    }
}
