<?php

declare(strict_types=1);

use App\Modules\Office\Presentation\Http\Controllers\AuditLogController;
use App\Modules\Office\Presentation\Http\Controllers\CatalogController;
use App\Modules\Office\Presentation\Http\Controllers\NewPartnerController;
use App\Modules\Office\Presentation\Http\Controllers\OrderController;
use App\Modules\Office\Presentation\Http\Controllers\SettlementController;
use App\Modules\Office\Presentation\Http\Controllers\ClinicController;
use App\Modules\Office\Presentation\Http\Controllers\DashboardController;
use App\Modules\Office\Presentation\Http\Controllers\DiscountCodeController;
use App\Modules\Office\Presentation\Http\Controllers\DocumentController;
use App\Modules\Office\Presentation\Http\Controllers\LibraryController;
use App\Modules\Office\Presentation\Http\Controllers\MonthClosingController;
use App\Modules\Office\Presentation\Http\Controllers\LoginController;
use App\Modules\Office\Presentation\Http\Controllers\PartnerController;
use App\Modules\Office\Presentation\Http\Controllers\PersonDataController;
use App\Modules\Office\Presentation\Http\Controllers\ProfileController;
use App\Modules\Office\Presentation\Http\Controllers\SettingsController;
use App\Modules\Office\Presentation\Http\Controllers\TaskController;
use App\Modules\Office\Presentation\Http\Controllers\TemplateController;
use App\Modules\Office\Presentation\Http\Controllers\WaitlistController;
use App\Modules\Office\Presentation\Http\Middleware\OfficeIdleTimeout;
use App\Modules\SharedKernel\Infrastructure\Http\Middleware\PrivateAreaHeaders;
use App\Modules\SharedKernel\Infrastructure\Http\Middleware\RequireHttps;
use Illuminate\Support\Facades\Route;

// Biuro HCDS: sesja i CSRF (grupa web), strażnik "office", wylogowanie po 30 minutach bezczynności.
// Eksporty to POST (bez pobierania z linku i bez wstępnego ładowania przez przeglądarkę); adresy nie kończą się na .csv.
Route::middleware([RequireHttps::class, PrivateAreaHeaders::class, 'web', OfficeIdleTimeout::class])
    ->prefix('biuro')
    ->name('biuro.')
    ->group(static function (): void {
        Route::get('/', DashboardController::class)->name('start');
        Route::post('/logowanie', [LoginController::class, 'password'])->middleware('throttle:biuro-logowanie')->name('logowanie');
        Route::post('/wyloguj', [LoginController::class, 'logout'])->name('wyloguj');

        Route::middleware('auth:office')->group(static function (): void {
            Route::get('/profile', [ProfileController::class, 'queue'])->name('profile');
            Route::post('/partnerzy/{partner}/zatwierdz', [ProfileController::class, 'approve'])->whereNumber('partner')->name('profil.zatwierdz');
            Route::post('/partnerzy/{partner}/odrzuc', [ProfileController::class, 'reject'])->whereNumber('partner')->name('profil.odrzuc');
            Route::post('/partnerzy/{partner}/dopytaj', [ProfileController::class, 'ask'])->whereNumber('partner')->name('profil.dopytaj');
            Route::post('/partnerzy/{partner}/notatka', [ProfileController::class, 'note'])->whereNumber('partner')->name('profil.notatka');
            Route::post('/partnerzy/{partner}/wykluczenie', [ProfileController::class, 'exclusion'])->whereNumber('partner')->name('profil.wykluczenie');
            Route::post('/partnerzy/{partner}/zamknij', [ProfileController::class, 'close'])->whereNumber('partner')->name('profil.zamknij');

            Route::get('/kody', [DiscountCodeController::class, 'index'])->name('kody');
            Route::post('/kody/{code}/zatwierdz', [DiscountCodeController::class, 'approve'])->whereNumber('code')->name('kody.zatwierdz');
            Route::post('/kody/{code}/popraw', [DiscountCodeController::class, 'sendBack'])->whereNumber('code')->name('kody.popraw');
            Route::post('/kody/sklep', [DiscountCodeController::class, 'registerShop'])->name('kody.sklep');
            Route::post('/partnerzy/{partner}/kod', [DiscountCodeController::class, 'assign'])->whereNumber('partner')->name('partnerzy.kod');

            Route::get('/zadania', [TaskController::class, 'index'])->name('zadania');
            Route::post('/zadania/{task}/wykonane', [TaskController::class, 'complete'])->whereNumber('task')->name('zadania.wykonane');
            Route::post('/zadania/{task}/recznie', [TaskController::class, 'manual'])->whereNumber('task')->name('zadania.recznie');
            Route::post('/zadania/{task}/ponow', [TaskController::class, 'retry'])->whereNumber('task')->name('zadania.ponow');

            Route::get('/partnerzy', [PartnerController::class, 'index'])->name('partnerzy');
            Route::get('/partnerzy/nowy', [NewPartnerController::class, 'create'])->name('partnerzy.nowy');
            Route::post('/partnerzy/nowy', [NewPartnerController::class, 'store'])->name('partnerzy.dodaj');
            Route::post('/partnerzy/eksport', [PartnerController::class, 'export'])->name('partnerzy.eksport');
            Route::get('/partnerzy/{partner}', [PartnerController::class, 'show'])->whereNumber('partner')->name('partnerzy.karta');
            Route::post('/partnerzy/{partner}/dane', [PersonDataController::class, 'export'])->whereNumber('partner')->name('dane.eksport');
            Route::post('/partnerzy/{partner}/usun', [PersonDataController::class, 'destroy'])->whereNumber('partner')->name('dane.usun');

            Route::get('/lista-akademii', [WaitlistController::class, 'index'])->name('lista');
            Route::post('/lista-akademii/eksport', [WaitlistController::class, 'export'])->name('lista.eksport');

            Route::get('/szablony', [TemplateController::class, 'index'])->name('szablony');
            Route::get('/szablony/{key}', [TemplateController::class, 'edit'])->where('key', '[a-z_]+')->name('szablony.edycja');
            Route::post('/szablony/{key}', [TemplateController::class, 'update'])->where('key', '[a-z_]+')->name('szablony.zapisz');
            Route::post('/szablony/{key}/domyslny', [TemplateController::class, 'reset'])->where('key', '[a-z_]+')->name('szablony.domyslny');

            Route::get('/ustawienia', [SettingsController::class, 'edit'])->name('ustawienia');
            Route::post('/ustawienia', [SettingsController::class, 'update'])->name('ustawienia.zapisz');

            Route::get('/dziennik', AuditLogController::class)->name('dziennik');

            Route::get('/zamkniecie', [MonthClosingController::class, 'index'])->name('zamkniecie');
            Route::post('/zamkniecie/{month}/remis', [MonthClosingController::class, 'resolve'])->where('month', '\d{4}-\d{2}')->name('zamkniecie.remis');
            Route::post('/zamkniecie/{month}/zastosuj', [MonthClosingController::class, 'apply'])->where('month', '\d{4}-\d{2}')->name('zamkniecie.zastosuj');
            Route::post('/partnerzy/{partner}/poziom', [MonthClosingController::class, 'changeLevel'])->whereNumber('partner')->name('partnerzy.poziom');

            Route::get('/zamowienia', [OrderController::class, 'index'])->name('zamowienia');
            Route::post('/zamowienia/synchronizuj', [OrderController::class, 'sync'])->middleware('throttle:6,1')->name('zamowienia.synchronizuj');
            Route::get('/zamowienia/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('zamowienia.karta');
            Route::post('/zamowienia/{order}/korekta', [OrderController::class, 'correct'])->whereNumber('order')->name('zamowienia.korekta');

            Route::get('/katalog', [CatalogController::class, 'index'])->name('katalog');
            Route::get('/katalog/produkt', [CatalogController::class, 'product'])->name('katalog.nowy');
            Route::post('/katalog/produkt', [CatalogController::class, 'saveProduct'])->name('katalog.dodaj');
            Route::get('/katalog/produkt/{product}', [CatalogController::class, 'product'])->whereNumber('product')->name('katalog.produkt');
            Route::post('/katalog/produkt/{product}', [CatalogController::class, 'saveProduct'])->whereNumber('product')->name('katalog.zapisz');
            Route::get('/katalog/zestaw', [CatalogController::class, 'bundle'])->name('katalog.zestaw');
            Route::post('/katalog/zestaw', [CatalogController::class, 'saveBundle'])->name('katalog.zestaw.zapisz');

            Route::get('/rozliczenia', [SettlementController::class, 'index'])->name('rozliczenia');
            Route::post('/rozliczenia/eksport', [SettlementController::class, 'export'])->name('rozliczenia.eksport');
            Route::get('/rozliczenia/faktura/{invoice}', [SettlementController::class, 'download'])->whereNumber('invoice')->name('rozliczenia.faktura');
            Route::post('/rozliczenia/faktura/{invoice}/przyjmij', [SettlementController::class, 'accept'])->whereNumber('invoice')->name('rozliczenia.przyjmij');
            Route::post('/rozliczenia/faktura/{invoice}/popraw', [SettlementController::class, 'sendBack'])->whereNumber('invoice')->name('rozliczenia.popraw');
            Route::post('/rozliczenia/faktura/{invoice}/oplacona', [SettlementController::class, 'paid'])->whereNumber('invoice')->name('rozliczenia.oplacona');
            Route::post('/rozliczenia/cashback/{cashbackRequest}/odrzuc', [SettlementController::class, 'rejectCashback'])->whereNumber('cashbackRequest')->name('rozliczenia.cashback.odrzuc');

            Route::get('/biblioteka', [LibraryController::class, 'index'])->name('biblioteka');
            Route::get('/biblioteka/{product}', [LibraryController::class, 'show'])->where('product', '[a-z0-9-]+')->name('biblioteka.produkt');
            Route::post('/biblioteka/{product}/tagi', [LibraryController::class, 'tags'])->where('product', '[a-z0-9-]+')->name('biblioteka.tagi');
            Route::post('/biblioteka/{product}/{kind}', [LibraryController::class, 'store'])->where('product', '[a-z0-9-]+')->name('biblioteka.zapisz');
            Route::post('/biblioteka/{product}/{kind}/usun', [LibraryController::class, 'destroy'])->where('product', '[a-z0-9-]+')->name('biblioteka.usun');
            Route::get('/biblioteka/{product}/{kind}/plik', [LibraryController::class, 'download'])->where('product', '[a-z0-9-]+')->name('biblioteka.plik');

            Route::get('/klinika', [ClinicController::class, 'index'])->name('klinika');
            Route::post('/klinika/spotkanie', [ClinicController::class, 'saveMeeting'])->name('klinika.spotkanie');
            Route::post('/klinika/odcinki', [ClinicController::class, 'storeEpisode'])->name('klinika.odcinek.nowy');
            Route::post('/klinika/odcinki/{episode}', [ClinicController::class, 'updateEpisode'])->whereNumber('episode')->name('klinika.odcinek');

            Route::get('/dokumenty', [DocumentController::class, 'index'])->name('dokumenty');
            Route::post('/dokumenty/{slot}', [DocumentController::class, 'store'])->name('dokumenty.zapisz');
            Route::get('/dokumenty/{slot}/plik', [DocumentController::class, 'download'])->name('dokumenty.plik');
        });
    });
