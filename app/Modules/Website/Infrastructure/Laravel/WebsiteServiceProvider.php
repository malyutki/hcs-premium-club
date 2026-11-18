<?php

declare(strict_types=1);

namespace App\Modules\Website\Infrastructure\Laravel;

use App\Modules\SharedKernel\Application\Settings;
use App\Modules\Website\Presentation\Pages\Support\Copy;
use App\Modules\Website\Presentation\Pages\Support\Icon;
use App\Modules\Website\Presentation\Pages\Support\RegulaminVersion;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

final class WebsiteServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../../Presentation/Pages/Resources/views', 'website');
        $this->loadRoutesFrom(__DIR__ . '/../../Presentation/Pages/Routes/web.php');
        Blade::directive('copy', static fn (string $expression): string => '<?php echo ' . Copy::class . '::html(' . $expression . '); ?>');
        Blade::directive('words', static fn (string $expression): string => '<?php echo ' . Copy::class . '::words(' . $expression . '); ?>');
        Blade::directive('icon', static fn (string $expression): string => '<?php echo ' . Icon::class . '::svg(' . $expression . '); ?>');
        // /regulamin: widoczna wersja z ustawień Biura (plik 03). Sam odczyt z bazy, bez sesji i bez ciasteczek.
        View::composer('website::regulamin', static fn ($view) => $view->with('regulaminVersion', RegulaminVersion::line(app(Settings::class))));
    }
}
