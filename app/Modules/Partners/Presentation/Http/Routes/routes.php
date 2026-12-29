<?php

declare(strict_types=1);

use App\Modules\Partners\Presentation\Http\Controllers\Panel\BillingController;
use App\Modules\Partners\Presentation\Http\Controllers\Panel\CashbackController;
use App\Modules\Partners\Presentation\Http\Controllers\Panel\InvitationController;
use App\Modules\Partners\Presentation\Http\Controllers\Panel\InvoiceController;
use App\Modules\Partners\Presentation\Http\Controllers\Panel\RankingController;
use App\Modules\Partners\Presentation\Http\Controllers\Panel\ClinicController;
use App\Modules\Partners\Presentation\Http\Controllers\Panel\DiscountCodeController;
use App\Modules\Partners\Presentation\Http\Controllers\Panel\DocumentController;
use App\Modules\Partners\Presentation\Http\Controllers\Panel\EarningsController;
use App\Modules\Partners\Presentation\Http\Controllers\Panel\LibraryController;
use App\Modules\Partners\Presentation\Http\Controllers\Panel\LoginController;
use App\Modules\Partners\Presentation\Http\Controllers\Panel\LogoutController;
use App\Modules\Partners\Presentation\Http\Controllers\Panel\PanelController;
use App\Modules\Partners\Presentation\Http\Controllers\Panel\PasswordResetController;
use App\Modules\Partners\Presentation\Http\Controllers\Panel\ResendVerificationController;
use App\Modules\Partners\Presentation\Http\Controllers\Panel\SettingsController;
use App\Modules\Partners\Presentation\Http\Controllers\RegistrationController;
use App\Modules\Partners\Presentation\Http\Controllers\VerifyEmailController;
use App\Modules\Partners\Presentation\Http\Middleware\EnsureEmailVerified;
use App\Modules\Partners\Presentation\Http\Middleware\EnsurePanelAccess;
use App\Modules\SharedKernel\Infrastructure\Http\Middleware\PrivateAreaHeaders;
use App\Modules\SharedKernel\Infrastructure\Http\Middleware\RequireHttps;
use App\Modules\SharedKernel\Infrastructure\Http\Middleware\RequireJson;
use App\Modules\SharedKernel\Infrastructure\Http\Middleware\RequireSameOrigin;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;

// Bez grupy web: bez sesji i bez ciasteczek, jak strony landingu.
Route::post('/api/rejestracja', RegistrationController::class)
    ->middleware([RequireSameOrigin::class, RequireJson::class, 'throttle:rejestracja'])
    ->name('api.rejestracja');

// Link z e-maila "Potwierdź adres": podpis względny (bez hosta), ważny 48 godzin. Nie loguje.
Route::get('/panel/weryfikacja/{id}/{hash}', VerifyEmailController::class)
    ->whereNumber('id')
    ->middleware([RequireHttps::class, PrivateAreaHeaders::class, 'signed:relative'])
    ->name('panel.weryfikacja');

// Panel Partnera: sesja i CSRF (grupa web) tylko tutaj. AuthenticateSession wylogowuje sesje założone przed zmianą hasła.
Route::middleware([RequireHttps::class, PrivateAreaHeaders::class, 'web', AuthenticateSession::class])
    ->prefix('panel')
    ->name('panel.')
    ->group(static function (): void {
        Route::get('/', PanelController::class)->name('start');
        Route::post('/logowanie', LoginController::class)->name('logowanie');

        Route::get('/haslo', [PasswordResetController::class, 'requestForm'])->name('haslo');
        Route::post('/haslo', [PasswordResetController::class, 'sendLink'])->name('haslo.wyslij');
        Route::get('/haslo/{token}', [PasswordResetController::class, 'resetForm'])->name('haslo.nowe');
        Route::post('/haslo/nowe', [PasswordResetController::class, 'reset'])->middleware('throttle:20,15')->name('haslo.zapisz');

        // Zaproszenie osoby dodanej przez Biuro: podpis względny sprawdza kontroler (wygasły link ma swój ekran).
        Route::get('/zaproszenie/{id}/{hash}', [InvitationController::class, 'show'])->whereNumber('id')->name('zaproszenie');
        Route::post('/zaproszenie/{id}/{hash}', [InvitationController::class, 'store'])->whereNumber('id')->middleware('throttle:20,15')->name('zaproszenie.przyjmij');

        Route::middleware('auth:partner')->group(static function (): void {
            Route::post('/wyloguj', LogoutController::class)->name('wyloguj');

            Route::middleware(EnsurePanelAccess::class)->group(static function (): void {
                Route::post('/weryfikacja/wyslij', ResendVerificationController::class)->name('weryfikacja.wyslij');

                Route::middleware(EnsureEmailVerified::class)->group(static function (): void {
                    Route::get('/kod/sprawdz', [DiscountCodeController::class, 'check'])->middleware('throttle:panel-kod')->name('kod.sprawdz');
                    Route::post('/kod', [DiscountCodeController::class, 'store'])->middleware('throttle:panel-kod')->name('kod');
                });

                // Dokumenty programu: także dla niepotwierdzonego e-maila, nigdy dla zablokowanego profilu (EnsurePanelAccess).
                Route::get('/dokumenty', [DocumentController::class, 'index'])->name('dokumenty');
                Route::get('/klinika', ClinicController::class)->name('klinika');
                Route::get('/zamowienia', EarningsController::class)->name('zamowienia');
                Route::get('/ranking', RankingController::class)->name('ranking');
                Route::get('/cashback', [CashbackController::class, 'show'])->name('cashback');
                Route::post('/cashback', [CashbackController::class, 'store'])->middleware('throttle:10,1')->name('cashback.zamow');
                Route::get('/faktura/{month}', [InvoiceController::class, 'download'])->where('month', '\d{4}-(0[1-9]|1[0-2])')->name('faktura');
                Route::post('/faktura/{month}', [InvoiceController::class, 'store'])->where('month', '\d{4}-(0[1-9]|1[0-2])')->middleware('throttle:10,1')->name('faktura.wgraj');
                Route::get('/biblioteka', [LibraryController::class, 'index'])->name('biblioteka');
                Route::get('/biblioteka/{product}', [LibraryController::class, 'show'])->where('product', '[a-z0-9-]+')->name('biblioteka.produkt');
                Route::get('/biblioteka/{product}/{kind}', [LibraryController::class, 'download'])->where('product', '[a-z0-9-]+')->name('biblioteka.plik');
                Route::get('/dokumenty/{slot}/plik', [DocumentController::class, 'download'])->name('dokumenty.plik');

                Route::get('/rozliczenia', [BillingController::class, 'edit'])->name('rozliczenia');
                Route::post('/rozliczenia', [BillingController::class, 'update'])->name('rozliczenia.zapisz');

                Route::get('/ustawienia', [SettingsController::class, 'show'])->name('ustawienia');
                Route::post('/ustawienia/dane', [SettingsController::class, 'updateProfile'])->name('ustawienia.dane');
                Route::post('/ustawienia/haslo', [SettingsController::class, 'updatePassword'])->name('ustawienia.haslo');
                Route::post('/ustawienia/newsletter', [SettingsController::class, 'updateNewsletter'])->name('ustawienia.newsletter');
                Route::post('/ustawienia/usuniecie', [SettingsController::class, 'requestDeletion'])->name('ustawienia.usuniecie');
            });
        });
    });
