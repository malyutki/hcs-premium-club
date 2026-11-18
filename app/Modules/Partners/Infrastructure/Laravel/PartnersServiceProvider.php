<?php

declare(strict_types=1);

namespace App\Modules\Partners\Infrastructure\Laravel;

use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Presentation\Support\PanelText;
use App\Modules\SharedKernel\Infrastructure\Http\PublicFormLimits;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

final class PartnersServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        $this->loadRoutesFrom(__DIR__ . '/../../Presentation/Http/Routes/routes.php');
        $this->loadViewsFrom(__DIR__ . '/../../Presentation/Resources/views', 'partners');
        // Teksty Panelu (resources/content/panel.php) w każdym widoku modułu jako $t.
        View::composer('partners::*', static fn ($view) => $view->with('t', PanelText::all()));
        // Stałe nazwy w dzienniku i zadaniach (subject_type), niezależne od nazw klas.
        Relation::morphMap([
            'partner' => Partner::class,
            'discount_code' => DiscountCode::class,
        ]);
        RateLimiter::for('rejestracja', static fn (Request $request): array => PublicFormLimits::for($request));
        // Sprawdzanie i zapis kodu dla pacjentów: 30 zapytań na minutę na Partnera.
        RateLimiter::for('panel-kod', static fn (Request $request): Limit => Limit::perMinute(30)->by('partner:' . $request->user('partner')?->getAuthIdentifier()));
        // Hasło z formularza v1 (pole "haslo") zostaje bez przycinania spacji.
        TrimStrings::except(['haslo']);
    }
}
