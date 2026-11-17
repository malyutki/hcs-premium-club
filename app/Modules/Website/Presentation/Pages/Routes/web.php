<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// Bez grupy web: strony nie potrzebują sesji, więc nie ustawiają żadnych ciasteczek przed zgodą.
Route::view('/', 'website::landing')->name('website.landing');
Route::view('/rejestracja', 'website::rejestracja')->name('website.rejestracja');
Route::view('/regulamin', 'website::regulamin')->name('website.regulamin');
// Do startu kursu: przekierowanie tymczasowe na sekcję landingu.
Route::redirect('/akademia', '/#akademia', 302);
// Dawny adres panelu: stałe przekierowanie na Panel Partnera (poprawki z 13.11.2026, Z1).
Route::permanentRedirect('/klub', '/panel');
