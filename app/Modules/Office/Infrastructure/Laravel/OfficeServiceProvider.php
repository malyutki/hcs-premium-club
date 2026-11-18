<?php

declare(strict_types=1);

namespace App\Modules\Office\Infrastructure\Laravel;

use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Office\Domain\ProgramDocument;
use App\Modules\Office\Presentation\Console\AddOfficeUserCommand;
use App\Modules\Office\Presentation\Console\ImportDocumentCommand;
use App\Modules\Office\Presentation\Console\PrintLoginCodeCommand;
use App\Modules\Office\Presentation\Support\OfficeText;
use App\Modules\SharedKernel\Infrastructure\Http\PublicFormLimits;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

final class OfficeServiceProvider extends ServiceProvider
{
    // Zapytania logowania do Biura (hasło, kod, nowy kod) z jednego adresu IP: 30 na 15 minut.
    private const int LOGIN_REQUESTS_PER_IP = 30;

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        $this->loadRoutesFrom(__DIR__ . '/../../Presentation/Http/Routes/routes.php');
        $this->loadViewsFrom(__DIR__ . '/../../Presentation/Resources/views', 'office');
        // Teksty Biura (resources/content/biuro.php) w każdym widoku modułu jako $t.
        View::composer('office::*', static fn ($view) => $view->with('t', OfficeText::all()));
        // Stałe nazwy w dzienniku (actor_type, subject_type), niezależne od nazw klas.
        Relation::morphMap([
            'office_user' => OfficeUser::class,
            'office_task' => OfficeTask::class,
            'program_document' => ProgramDocument::class,
        ]);
        RateLimiter::for('biuro-logowanie', static fn (Request $request): Limit => Limit::perMinutes(15, self::LOGIN_REQUESTS_PER_IP)
            ->by('biuro-logowanie:' . PublicFormLimits::ipKey($request->ip()))
            ->response(static fn () => redirect('/biuro')->with('biuro_error', OfficeText::get('bledy.limit'))));

        if ($this->app->runningInConsole()) {
            $this->commands([AddOfficeUserCommand::class, PrintLoginCodeCommand::class, ImportDocumentCommand::class]);
        }
    }
}
