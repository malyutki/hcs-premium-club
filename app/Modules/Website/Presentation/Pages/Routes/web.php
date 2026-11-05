<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::middleware('web')->group(static function (): void {
    Route::view('/', 'website::landing')->name('website.landing');
});
