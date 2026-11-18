<?php

declare(strict_types=1);

use App\Modules\Academy\Presentation\Http\Controllers\WaitlistController;
use App\Modules\SharedKernel\Infrastructure\Http\Middleware\RequireJson;
use App\Modules\SharedKernel\Infrastructure\Http\Middleware\RequireSameOrigin;
use Illuminate\Support\Facades\Route;

// Bez grupy web: bez sesji i bez ciasteczek, jak strony landingu.
Route::post('/api/lista-akademii', WaitlistController::class)
    ->middleware([RequireSameOrigin::class, RequireJson::class, 'throttle:lista-akademii'])
    ->name('api.lista-akademii');
