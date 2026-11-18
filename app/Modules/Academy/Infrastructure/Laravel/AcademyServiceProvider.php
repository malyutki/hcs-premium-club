<?php

declare(strict_types=1);

namespace App\Modules\Academy\Infrastructure\Laravel;

use App\Modules\Academy\Domain\AcademyWaitlistEntry;
use App\Modules\SharedKernel\Infrastructure\Http\PublicFormLimits;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class AcademyServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        $this->loadRoutesFrom(__DIR__ . '/../../Presentation/Http/Routes/routes.php');
        Relation::morphMap([
            'academy_waitlist_entry' => AcademyWaitlistEntry::class,
        ]);
        RateLimiter::for('lista-akademii', static fn (Request $request): array => PublicFormLimits::for($request));
    }
}
