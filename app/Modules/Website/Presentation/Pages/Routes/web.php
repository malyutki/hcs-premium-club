<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::middleware('web')->group(static function (): void {
    Route::view('/', 'website::landing')->name('website.landing');
    Route::view('/rejestracja', 'website::rejestracja')->name('website.rejestracja');
    Route::view('/regulamin', 'website::regulamin')->name('website.regulamin');
    // Do startu kursu: przekierowanie tymczasowe na sekcję landingu.
    Route::redirect('/akademia', '/#akademia', 302);
});
