<?php

declare(strict_types=1);

namespace Tests\Feature\Programme;

use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Programme\Application\Cashback;
use App\Modules\Programme\Application\CommissionInvoices;
use App\Modules\Programme\Application\MonthClosings;
use App\Modules\Programme\Application\ProgrammeMails;
use App\Modules\Programme\Domain\CashbackRequest;
use App\Modules\Programme\Domain\CommissionInvoice;
use App\Modules\Programme\Domain\MonthClosing;
use App\Modules\Programme\Domain\Money;
use App\Modules\Programme\Domain\PartnerMonth;
use App\Modules\SharedKernel\Application\Settings;
use App\Modules\SharedKernel\Domain\AuditLogEntry;
use App\Modules\SharedKernel\Infrastructure\Mail\TemplateMail;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Office\Concerns\BrowsesOffice;
use Tests\Feature\Programme\Concerns\ClosedDecember;
use Tests\TestCase;

// Rozliczenia (plik 02, rozdziały 7 i 15): faktura za zamknięty miesiąc, przyjęcie i płatność w Biurze, CSV,
// cashback do salda po przyjęciu faktury, paczka cashback jako zadanie Biura, e-maile programu po zamknięciu.
final class SettlementTest extends TestCase
{
    use BrowsesOffice;
    use ClosedDecember;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('rozliczenia');
    }

    // Active Specialist w grudniu: prowizja według stawek AS, cashback 5% prowizji z pełnych kuracji i produktów.
    private static function expectedCommission(): int
    {
        return Money::percentOf(40283, 1170) + Money::percentOf(10246, 1365) + Money::percentOf(154722, 1365) + Money::percentOf(41714, 1170);
    }

    #[Test]
    public function partner_uploads_the_invoice_and_office_accepts_and_pays_it(): void
    {
        $partner = $this->closedDecember();
        $month = PartnerMonth::query()->where('partner_id', $partner->id)->where('month', '2026-12')->sole();
        self::assertSame(self::expectedCommission(), $month->commission_minor);
        self::assertSame(Money::percentOf(self::expectedCommission(), 500), $month->cashback_minor);

        $this->login($partner)->assertRedirect('/panel');
        $this->visit('GET', '/panel/zamowienia?miesiac=2026-12')->assertOk()->assertSee('Faktura za grudzień 2026')->assertSee('prowizja PNB Premium Club za grudzień 2026, identyfikator PC_001');
        // Nie PDF: błąd przy polu, nic nie zapisane.
        $this->visit('POST', '/panel/faktura/2026-12', ['faktura' => UploadedFile::fake()->createWithContent('f.pdf', '<html>')])->assertSessionHasErrors(['faktura'], null, 'faktura');
        self::assertSame(0, CommissionInvoice::query()->count());
        // Miesiąc otwarty: bez faktury.
        $this->visit('POST', '/panel/faktura/2027-01', ['faktura' => UploadedFile::fake()->createWithContent('f.pdf', self::PDF)])->assertSessionHasErrors(['faktura'], null, 'faktura');

        $this->visit('POST', '/panel/faktura/2026-12', ['faktura' => UploadedFile::fake()->createWithContent('FV 1-12.pdf', self::PDF)])->assertRedirect('/panel/zamowienia?miesiac=2026-12#faktura');
        $invoice = CommissionInvoice::query()->sole();
        self::assertSame(['wgrana', self::expectedCommission(), 'FV 1-12.pdf'], [$invoice->status, $invoice->amount_minor, $invoice->original_name]);
        Storage::disk('rozliczenia')->assertExists($invoice->path);
        $this->visit('GET', '/panel/faktura/2026-12')->assertOk()->assertHeader('content-type', 'application/pdf');
        // Przed przyjęciem faktury cashback nie jest jeszcze w saldzie.
        self::assertSame(0, $this->app->make(Cashback::class)->balance($partner));

        $office = $this->makeOfficeUser();
        $this->loginOffice($office);
        $this->office('GET', '/biuro/rozliczenia')->assertOk()->assertSee('PC_001')->assertSee('wgrana, do sprawdzenia');
        $this->office('GET', '/biuro/rozliczenia/faktura/' . $invoice->id)->assertOk();
        $this->office('POST', '/biuro/rozliczenia/faktura/' . $invoice->id . '/oplacona')->assertSessionHasErrors(['faktura'], null, 'faktura_' . $invoice->id);
        // Bez wersji pliku (np. stary formularz) decyzja nie przechodzi.
        $this->office('POST', '/biuro/rozliczenia/faktura/' . $invoice->id . '/przyjmij')->assertSessionHasErrors(['faktura'], null, 'faktura_' . $invoice->id);
        self::assertSame('wgrana', $invoice->fresh()->status);
        $this->office('POST', '/biuro/rozliczenia/faktura/' . $invoice->id . '/przyjmij', ['wersja' => $invoice->revision()])->assertSessionHas('biuro_status');
        self::assertSame('przyjeta', $invoice->fresh()->status);
        self::assertSame(Money::percentOf(self::expectedCommission(), 500), $this->app->make(Cashback::class)->balance($partner));

        // Po przyjęciu Partner nie podmienia już faktury.
        $this->visit('POST', '/panel/faktura/2026-12', ['faktura' => UploadedFile::fake()->createWithContent('inna.pdf', self::PDF)])->assertSessionHasErrors(['faktura'], null, 'faktura');
        $this->office('POST', '/biuro/rozliczenia/faktura/' . $invoice->id . '/oplacona')->assertSessionHas('biuro_status');
        self::assertSame('oplacona', $invoice->fresh()->status);

        $csv = $this->office('POST', '/biuro/rozliczenia/eksport', ['miesiac' => '2026-12'])->assertOk()->streamedContent();
        self::assertStringContainsString('PC_001', $csv);
        self::assertStringContainsString('5260250995', $csv);
        self::assertStringContainsString(number_format(self::expectedCommission() / 100, 2, ',', ''), $csv);
        self::assertStringContainsString('opłacona', $csv);
        self::assertTrue(AuditLogEntry::query()->where('action', 'office.settlement_exported')->exists());
        foreach (['partner.invoice_uploaded', 'office.invoice_accepted', 'office.invoice_paid'] as $action) {
            self::assertTrue(AuditLogEntry::query()->where('action', $action)->exists(), $action);
        }
    }

    #[Test]
    public function office_sends_an_invoice_back_and_the_partner_replaces_it(): void
    {
        $partner = $this->closedDecember();
        $this->login($partner);
        $this->visit('POST', '/panel/faktura/2026-12', ['faktura' => UploadedFile::fake()->createWithContent('a.pdf', self::PDF)]);
        $invoice = CommissionInvoice::query()->sole();
        $oldPath = $invoice->path;

        $this->loginOffice($this->makeOfficeUser());
        // Pusta uwaga: błąd przy polu w wierszu faktury, pole uwagi otwarte.
        $this->office('POST', '/biuro/rozliczenia/faktura/' . $invoice->id . '/popraw', ['uwaga' => '', 'wersja' => $invoice->revision()])
            ->assertRedirect('/biuro/rozliczenia?miesiac=2026-12#faktura-' . $invoice->id)->assertSessionHasErrors(['uwaga'], null, 'faktura_' . $invoice->id);
        $html = $this->office('GET', '/biuro/rozliczenia?miesiac=2026-12')->getContent();
        self::assertMatchesRegularExpression('~<details class="hc-panel-details"\s+open\s*>\s*<summary>Odeślij do poprawy~', $html);
        self::assertMatchesRegularExpression('~id="uwaga-' . $invoice->id . '"[^>]*aria-invalid="true"~', $html);
        $this->office('POST', '/biuro/rozliczenia/faktura/' . $invoice->id . '/popraw', ['uwaga' => 'Brak NIP nabywcy.', 'wersja' => $invoice->revision()])->assertSessionHas('biuro_status');
        $this->visit('GET', '/panel/zamowienia?miesiac=2026-12')->assertSee('Biuro PNB Premium Club prosi o poprawę faktury.')->assertSee('Brak NIP nabywcy.');

        $this->visit('POST', '/panel/faktura/2026-12', ['faktura' => UploadedFile::fake()->createWithContent('b.pdf', self::PDF)])->assertSessionHasNoErrors();
        $invoice->refresh();
        self::assertSame(['wgrana', null], [$invoice->status, $invoice->office_note]);
        Storage::disk('rozliczenia')->assertMissing($oldPath);
    }

    #[Test]
    public function invoice_needs_billing_data(): void
    {
        $partner = $this->closedDecember(billing: false);
        $this->login($partner);
        $this->visit('GET', '/panel/zamowienia?miesiac=2026-12')->assertSee('Zanim wgrasz fakturę, uzupełnij dane do rozliczeń');
        $this->visit('POST', '/panel/faktura/2026-12', ['faktura' => UploadedFile::fake()->createWithContent('a.pdf', self::PDF)])->assertSessionHasErrors(['faktura'], null, 'faktura');
        self::assertSame(0, CommissionInvoice::query()->count());
    }

    #[Test]
    public function cashback_package_reserves_the_balance_until_sent_or_rejected(): void
    {
        $partner = $this->closedDecember();
        $settled = PartnerMonth::query()->where('partner_id', $partner->id)->where('month', '2026-12')->sole();
        CommissionInvoice::query()->create(['partner_id' => $partner->id, 'partner_month_id' => $settled->id, 'month' => '2026-12', 'amount_minor' => 1, 'path' => 'x.pdf', 'original_name' => 'x.pdf', 'status' => 'przyjeta', 'uploaded_at' => now()]);
        $balance = Money::percentOf(self::expectedCommission(), 500);
        $flexi = \App\Modules\Knowledge\Domain\CatalogProduct::query()->where('shop_slug', 'flexi-care-biotic')->sole();
        self::assertGreaterThan(1499, $balance);
        self::assertLessThan(2 * 1499, $balance);

        $this->login($partner);
        $this->visit('GET', '/panel/cashback')->assertOk()->assertSee(\App\Modules\Partners\Presentation\Support\PanelFormat::money($balance), false);
        $this->visit('GET', '/panel/cashback')->assertSee('data-submit-once', false);
        // Suma na żywo: saldo w formularzu i cena katalogowa przy polu ilości (panel.js).
        $this->visit('GET', '/panel/cashback')->assertSee('data-cashback="' . $balance . '"', false)->assertSee('data-price="1499"', false)->assertSee('data-cashback-sum', false);
        // Błąd przy polach: powrót do sekcji wyboru, pola oznaczone i pierwsze z fokusem.
        $this->visit('POST', '/panel/cashback', ['ilosc' => [$flexi->id => 2]])->assertRedirect('/panel/cashback#wybor-tytul')->assertSessionHasErrors(['ilosc'], null, 'cashback');
        $html = $this->visit('GET', '/panel/cashback')->getContent();
        self::assertMatchesRegularExpression('~<input id="ilosc-\d+"[^>]*aria-invalid="true" aria-describedby="cashback-blad"\s+autofocus~', $html);
        self::assertSame(1, substr_count($html, 'autofocus'));
        $this->visit('POST', '/panel/cashback', ['ilosc' => []])->assertSessionHasErrors(['ilosc'], null, 'cashback');
        // Ten sam formularz wysłany dwa razy (ten sam token): jedna paczka.
        $token = (string) \Illuminate\Support\Str::uuid();
        $this->visit('POST', '/panel/cashback', ['ilosc' => [$flexi->id => 1], 'token' => $token])->assertRedirect('/panel/cashback');
        $this->visit('POST', '/panel/cashback', ['ilosc' => [$flexi->id => 1], 'token' => $token])->assertRedirect('/panel/cashback');
        $request = CashbackRequest::query()->sole();
        self::assertSame(['zlozona', 1499], [$request->status, $request->value_minor]);
        self::assertSame($balance - 1499, $this->app->make(Cashback::class)->balance($partner));
        $task = OfficeTask::query()->where('type', OfficeTaskType::PaczkaCashback)->sole();

        // Odrzucenie: wartość wraca, zadanie anulowane.
        $this->loginOffice($this->makeOfficeUser());
        $this->office('GET', '/biuro/zadania')->assertOk()->assertSee('Wyślij paczkę cashback')->assertSee('1 × FLEXI CARE BIOTIC');
        // Pusty powód: błąd przy paczce, pole powodu otwarte.
        $this->office('POST', '/biuro/rozliczenia/cashback/' . $request->id . '/odrzuc', ['powod' => ' '])
            ->assertRedirect('/biuro/rozliczenia#cashback-' . $request->id)->assertSessionHasErrors(['powod'], null, 'cashback_' . $request->id);
        $html = $this->office('GET', '/biuro/rozliczenia')->getContent();
        self::assertMatchesRegularExpression('~<article class="hc-card hc-panel-card" id="cashback-' . $request->id . '">(?:(?!</article>).)*<details class="hc-panel-details"\s+open\s*>~s', $html);
        $this->office('POST', '/biuro/rozliczenia/cashback/' . $request->id . '/odrzuc', ['powod' => 'Brak towaru.'])->assertSessionHas('biuro_status');
        // Paczka już odrzucona: błąd przy niej.
        $this->office('POST', '/biuro/rozliczenia/cashback/' . $request->id . '/odrzuc', ['powod' => 'Drugi raz.'])->assertSessionHasErrors(['paczka'], null, 'cashback_' . $request->id);
        self::assertSame('odrzucona', $request->fresh()->status);
        self::assertTrue($task->fresh()->isCancelled());
        self::assertSame($balance, $this->app->make(Cashback::class)->balance($partner));
        // W dzienniku wartość paczki, bez treści powodu (wolny tekst Biura jest przy wniosku).
        self::assertSame(['wartosc_grosze' => 1499], AuditLogEntry::query()->where('action', 'office.cashback_rejected')->sole()->changes);

        // Druga paczka: odhaczenie zadania oznacza wysyłkę.
        $this->visit('POST', '/panel/cashback', ['ilosc' => [$flexi->id => 1]]);
        $second = CashbackRequest::query()->where('status', 'zlozona')->sole();
        $secondTask = OfficeTask::query()->where('type', OfficeTaskType::PaczkaCashback)->whereNull('done_at')->sole();
        $this->office('POST', '/biuro/zadania/' . $secondTask->id . '/wykonane', ['potwierdzenie' => '1', 'wroc' => '/biuro/zadania'])->assertRedirect();
        self::assertSame('wyslana', $second->fresh()->status);
        self::assertSame($balance - 1499, $this->app->make(Cashback::class)->balance($partner));
    }

    #[Test]
    public function programme_mails_wait_for_the_office_switch(): void
    {
        $this->closedDecember();
        Mail::assertNotQueued(TemplateMail::class, static fn (TemplateMail $m): bool => in_array($m->templateKey, ['poziom_na_miesiac', 'zestawienie_prowizji'], true));
    }

    #[Test]
    public function closing_queues_level_and_commission_mails_when_enabled(): void
    {
        $this->app->make(Settings::class)->set('emaile_programu', true);
        $partner = $this->closedDecember();

        Mail::assertQueued(TemplateMail::class, static fn (TemplateMail $m): bool => $m->templateKey === 'poziom_na_miesiac' && $m->hasTo($partner->email) && $m->values['miesiac'] === 'styczeń 2027');
        Mail::assertQueued(TemplateMail::class, static fn (TemplateMail $m): bool => $m->templateKey === 'zestawienie_prowizji' && $m->values['miesiac'] === 'grudzień 2026' && str_contains((string) $m->values['link'], '/panel/zamowienia?miesiac=2026-12'));
        Mail::assertNotQueued(TemplateMail::class, static fn (TemplateMail $m): bool => $m->templateKey === 'miesiac_ochronny');
    }

    // T41: linki w e-mailach programu prowadzą na adres z APP_URL (pozostałe szablony: PartnerMailIdTest).
    #[Test]
    public function every_programme_mail_links_to_the_app_url(): void
    {
        $settings = $this->app->make(Settings::class);
        $partner = $this->closedDecember();
        $settings->set('emaile_programu', true);
        $settings->set('ranking_dzien', 6);
        PartnerMonth::query()->updateOrCreate(['partner_id' => $partner->getKey(), 'month' => '2027-01'], ['level' => 'clinical_expert', 'protected' => true, 'level_source' => PartnerMonth::SOURCE_OFFICE]);
        config(['app.url' => 'https://premiumclub.pro-noo-biotics.com']);

        $mails = $this->app->make(ProgrammeMails::class);
        $mails->afterClosing(MonthClosing::query()->where('month', '2026-12')->sole());
        $mails->kitSent($partner);
        $mails->weeklyRanking(CarbonImmutable::parse('2027-01-02 08:00:00', 'Europe/Warsaw'));

        $links = Mail::queued(TemplateMail::class)->mapWithKeys(static fn (TemplateMail $m): array => [$m->templateKey => $m->values['link'] ?? null])
            ->only(['komplet_gabinetowy', 'miesiac_ochronny', 'poziom_na_miesiac', 'ranking_tygodniowy', 'zestawienie_prowizji'])->sortKeys()->all();
        $site = 'https://premiumclub.pro-noo-biotics.com/panel';
        self::assertSame([
            'komplet_gabinetowy' => $site, 'miesiac_ochronny' => $site, 'poziom_na_miesiac' => $site,
            'ranking_tygodniowy' => $site . '/ranking', 'zestawienie_prowizji' => $site . '/zamowienia?miesiac=2026-12',
        ], $links);
    }

    #[Test]
    public function weekly_ranking_goes_out_once_on_the_chosen_day(): void
    {
        $settings = $this->app->make(Settings::class);
        $partner = $this->closedDecember();
        $mails = $this->app->make(ProgrammeMails::class);
        $saturday = CarbonImmutable::parse('2027-01-02 08:00:00', 'Europe/Warsaw');

        self::assertSame(0, $mails->weeklyRanking($saturday));
        $settings->set('emaile_programu', true);
        $settings->set('ranking_dzien', 6);
        self::assertSame(0, $mails->weeklyRanking($saturday->addDay()));
        self::assertSame(1, $mails->weeklyRanking($saturday));
        self::assertSame(0, $mails->weeklyRanking($saturday->addHour()));
        // Zmiana dnia w tym samym tygodniu ISO nie wysyła rankingu drugi raz; następny tydzień już tak.
        $settings->set('ranking_dzien', 7);
        self::assertSame(0, $mails->weeklyRanking($saturday->addDay()));
        $settings->set('ranking_dzien', 6);
        self::assertSame(1, $mails->weeklyRanking($saturday->addWeek()));
        Mail::assertQueued(TemplateMail::class, static fn (TemplateMail $m): bool => $m->templateKey === 'ranking_tygodniowy' && $m->hasTo($partner->email) && $m->values['miejsce'] === 1);
    }

    #[Test]
    public function kit_task_shows_in_the_panel_and_its_mail_goes_after_shipping(): void
    {
        $this->app->make(Settings::class)->set('emaile_programu', true);
        $partner = $this->closedDecember();
        $task = new OfficeTask(['type' => OfficeTaskType::KompletGabinetowy, 'payload' => ['code' => 'PC_001', 'miesiac' => '2027-01']]);
        $task->subject()->associate($partner);
        $task->save();

        $this->login($partner);
        $this->visit('GET', '/panel')->assertSee('Biuro PNB Premium Club przygotowuje dla Ciebie komplet gabinetowy');
        $this->loginOffice($this->makeOfficeUser());
        $this->office('POST', '/biuro/zadania/' . $task->id . '/wykonane', ['potwierdzenie' => '1', 'wroc' => '/biuro/zadania']);
        $this->visit('GET', '/panel')->assertSee('Komplet gabinetowy wysłany 02.01.2027.');
        Mail::assertQueued(TemplateMail::class, static fn (TemplateMail $m): bool => $m->templateKey === 'komplet_gabinetowy' && $m->hasTo($partner->email));
        self::assertSame(MonthClosings::currentMonth(), '2027-01');
    }

    #[Test]
    public function cashback_of_a_month_without_commission_is_credited_without_an_invoice(): void
    {
        $partner = $this->closedDecember();
        // Zwroty shotów zjadły prowizję, a pełne kuracje dały cashback: faktury nie ma za co wystawić.
        PartnerMonth::query()->where('partner_id', $partner->id)->where('month', '2026-12')->update(['commission_minor' => -500, 'cashback_minor' => 700]);

        self::assertSame(700, $this->app->make(Cashback::class)->balance($partner));
        self::assertSame(0, \App\Modules\Programme\Application\CommissionInvoices::amountDue($partner, '2026-12'));
        $this->login($partner);
        $this->visit('GET', '/panel/cashback')->assertSeeInOrder(['grudzień 2026:', '7,00', 'w saldzie']);
    }

    #[Test]
    public function settlement_csv_keeps_negative_amounts_as_numbers(): void
    {
        $partner = $this->closedDecember();
        PartnerMonth::query()->where('partner_id', $partner->id)->where('month', '2026-12')->update(['commission_minor' => -1234, 'cashback_minor' => -62]);
        $this->loginOffice($this->makeOfficeUser());
        $csv = $this->office('POST', '/biuro/rozliczenia/eksport', ['miesiac' => '2026-12'])->assertOk()->streamedContent();

        self::assertStringContainsString(';-12,34;0,00;-0,62;', $csv);
        // Własna ujemna prowizja miesiąca to nie przeniesienie z wcześniejszych miesięcy: bez tej notki.
        $this->office('GET', '/biuro/rozliczenia?miesiac=2026-12')->assertDontSee('do faktury:');
        self::assertStringNotContainsString("'-", $csv);
    }

    #[Test]
    public function negative_commission_is_carried_into_the_next_invoice(): void
    {
        $partner = $this->closedDecember();
        $december = PartnerMonth::query()->where('partner_id', $partner->id)->where('month', '2026-12')->sole();
        $december->forceFill(['commission_minor' => -300])->save();
        PartnerMonth::query()->where('partner_id', $partner->id)->where('month', '2027-01')->update(['commission_minor' => 1000, 'cashback_minor' => 0, 'closed_at' => now()]);
        MonthClosing::query()->where('month', '2026-12')->sole()->replicate()->forceFill(['month' => '2027-01'])->save();

        self::assertSame(0, CommissionInvoices::amountDue($partner, '2026-12'));
        self::assertSame(700, CommissionInvoices::amountDue($partner, '2027-01'));
        $this->login($partner);
        $this->visit('POST', '/panel/faktura/2026-12', ['faktura' => UploadedFile::fake()->createWithContent('f.pdf', self::PDF)])->assertSessionHasErrors(['faktura'], null, 'faktura');
        $this->visit('POST', '/panel/faktura/2027-01', ['faktura' => UploadedFile::fake()->createWithContent('f.pdf', self::PDF)])->assertRedirect();
        self::assertSame(700, CommissionInvoice::query()->sole()->amount_minor);
        // Karta prowizji pokazuje zarobioną prowizję (10,00), a kwotę do faktury (7,00) sekcja faktury.
        $this->visit('GET', '/panel/zamowienia?miesiac=2027-01')->assertOk()->assertSee('Kwotę do faktury podajemy przy fakturze.')
            ->assertSee('Kwota do faktury: 7,00')->assertDontSee('to kwota do faktury');

        $this->loginOffice($this->makeOfficeUser());
        // Eksport nazywa miesiąc, który pobierze (wybór w liście działa dopiero po "Pokaż").
        $this->office('GET', '/biuro/rozliczenia?miesiac=2027-01')->assertOk()->assertSee('do faktury: 7,00', false)->assertSee('Pobierz CSV dla księgowości: styczeń 2027');
        $this->office('GET', '/biuro/rozliczenia?miesiac=2026-12')->assertOk()->assertSee('Pobierz CSV dla księgowości: grudzień 2026');
        $csv = $this->office('POST', '/biuro/rozliczenia/eksport', ['miesiac' => '2027-01'])->assertOk()->streamedContent();
        self::assertStringContainsString(';10,00;7,00;', $csv);
    }

    #[Test]
    public function office_decides_only_on_the_invoice_file_it_has_seen(): void
    {
        $partner = $this->closedDecember();
        $this->login($partner);
        $this->visit('POST', '/panel/faktura/2026-12', ['faktura' => UploadedFile::fake()->createWithContent('a.pdf', self::PDF)]);
        $seen = CommissionInvoice::query()->sole()->revision();
        // Partner podmienia plik, zanim Biuro zdecyduje.
        $this->visit('POST', '/panel/faktura/2026-12', ['faktura' => UploadedFile::fake()->createWithContent('b.pdf', self::PDF)]);
        $invoice = CommissionInvoice::query()->sole();
        self::assertNotSame($seen, $invoice->revision());

        $this->loginOffice($this->makeOfficeUser());
        $this->office('GET', '/biuro/rozliczenia')->assertSee('name="wersja" value="' . $invoice->revision() . '"', false);
        $this->office('POST', '/biuro/rozliczenia/faktura/' . $invoice->id . '/przyjmij', ['wersja' => $seen])->assertSessionHasErrors(['faktura'], null, 'faktura_' . $invoice->id);
        // Błąd widać w wierszu faktury, do którego przewija kotwica (nie tylko w banerze nad tabelą).
        $html = $this->office('GET', '/biuro/rozliczenia')->getContent();
        self::assertMatchesRegularExpression('~<tr\s+id="faktura-' . $invoice->id . '"\s*>(?:(?!</tr>).)*role="alert"(?:(?!</tr>).)*Partner wgrał w międzyczasie nowy plik~s', $html);
        $this->office('POST', '/biuro/rozliczenia/faktura/' . $invoice->id . '/popraw', ['wersja' => $seen, 'uwaga' => 'Zły NIP.'])->assertSessionHasErrors(['faktura'], null, 'faktura_' . $invoice->id);
        self::assertSame('wgrana', $invoice->fresh()->status);
        $this->office('POST', '/biuro/rozliczenia/faktura/' . $invoice->id . '/przyjmij', ['wersja' => $invoice->revision()])->assertSessionHas('biuro_status');
        self::assertSame('przyjeta', $invoice->fresh()->status);
    }

    #[Test]
    public function settlement_keeps_invoices_of_two_deleted_accounts_apart(): void
    {
        $first = $this->closedDecember();
        $second = $this->approvedPartner(2);
        $month = PartnerMonth::query()->where('partner_id', $first->id)->where('month', '2026-12')->sole();
        $other = $month->replicate()->forceFill(['partner_id' => $second->id, 'commission_minor' => 4321]);
        $other->save();
        $ids = [];
        foreach ([[$first, $month], [$second, $other]] as [$partner, $settled]) {
            $ids[] = CommissionInvoice::query()->create(['partner_id' => $partner->id, 'partner_month_id' => $settled->id, 'month' => '2026-12', 'amount_minor' => (int) $settled->commission_minor,
                'path' => $partner->id . '.pdf', 'original_name' => 'f.pdf', 'status' => 'wgrana', 'uploaded_at' => now()])->id;
        }
        // Po usunięciu obu kont wiersze rozliczenia i faktury nie mają już partner_id.
        PartnerMonth::query()->whereIn('id', [$month->id, $other->id])->update(['partner_id' => null]);
        CommissionInvoice::query()->update(['partner_id' => null]);

        $this->loginOffice($this->makeOfficeUser());
        $html = $this->office('GET', '/biuro/rozliczenia?miesiac=2026-12')->assertOk()->getContent();
        foreach ($ids as $id) {
            self::assertStringContainsString('id="faktura-' . $id . '"', $html);
        }
    }

    #[Test]
    public function erasing_a_partner_cancels_pending_packages_and_clears_their_history(): void
    {
        $partner = $this->closedDecember();
        PartnerMonth::query()->where('partner_id', $partner->id)->where('month', '2026-12')->update(['commission_minor' => 0, 'cashback_minor' => 5000]);
        $flexi = \App\Modules\Knowledge\Domain\CatalogProduct::query()->where('shop_slug', 'flexi-care-biotic')->sole();
        $cashback = $this->app->make(Cashback::class);
        $office = $this->makeOfficeUser();
        // Wpis Biura o paczce osoby (aktor: Biuro, przedmiot: paczka) należy do historii osoby.
        $cashback->reject($cashback->request($partner, [$flexi->id => 1]), 'Brak towaru.', $office);
        $request = $cashback->request($partner, [$flexi->id => 1]);
        $task = OfficeTask::query()->where('type', OfficeTaskType::PaczkaCashback)->whereNull('done_at')->sole();
        $history = $this->app->make(\App\Modules\Office\Application\PersonData::class)->history($partner)->get();
        self::assertContains('office.cashback_rejected', $history->pluck('action')->all());

        $this->loginOffice($office);
        $this->office('POST', '/biuro/partnerzy/' . $partner->id . '/usun', ['potwierdzenie' => 'PC_001'])->assertRedirect('/biuro/partnerzy');
        $request->refresh();
        self::assertSame(['odrzucona', null, null], [$request->status, $request->partner_id, $request->office_note]);
        self::assertTrue($task->fresh()->isCancelled());
        foreach (AuditLogEntry::query()->whereIn('id', $history->modelKeys())->get() as $entry) {
            self::assertNull($entry->changes, $entry->action);
        }
    }

    #[Test]
    public function invoice_form_is_guarded_against_double_submit(): void
    {
        $this->login($this->closedDecember());
        $this->visit('GET', '/panel/zamowienia?miesiac=2026-12')->assertSee('enctype="multipart/form-data" novalidate data-submit-once', false);
    }

    #[Test]
    public function catalog_rate_change_does_not_touch_booked_commission_or_its_refund(): void
    {
        $partner = $this->closedDecember();
        $before = $this->app->make(\App\Modules\Programme\Application\PartnerEarnings::class)->summary($partner, '2026-12');
        // Biuro zmienia stawki LIVER CARE po zamknięciu grudnia (zmiana działa od następnego zamówienia).
        \App\Modules\Knowledge\Domain\CatalogProduct::query()->where('shop_slug', 'liver-care-biotic')->update(['rate_bp_active' => 3000, 'rate_bp_registered' => 3000]);

        $after = $this->app->make(\App\Modules\Programme\Application\PartnerEarnings::class)->summary($partner, '2026-12');
        self::assertSame($before['commission_minor'], $after['commission_minor']);
        $orders = $this->app->make(\App\Modules\Programme\Application\PartnerEarnings::class)->orders($partner, '2026-12');
        self::assertSame(self::expectedCommission(), array_sum(array_column($orders, 'commission_minor')));

        // Zwrot grudniowego zamówienia w styczniu cofa dokładnie naliczoną prowizję (stawka Active Specialist z grudnia).
        $this->shop->add('00000000-0000-7000-8000-000000000802', 'ANNA', '2026-12-05T10:00:00+00:00', [
            [2, 'product', 'liver-care-biotic', 10, 168000, 900],
            [3, 'product', 'flexi-care-biotic', 30, 44970, 1170],
        ], null, '2027-01-03T10:00:00+00:00');
        $this->shop->asOf = '2027-01-03T12:00:00+00:00';
        $this->travelTo(CarbonImmutable::parse('2027-01-03 12:00:00'));
        $this->app->make(\App\Modules\Programme\Application\SyncShopOrders::class)->run(CarbonImmutable::parse('2027-01-03 12:00:00'));
        $january = $this->app->make(\App\Modules\Programme\Application\PartnerEarnings::class)->orders($partner, '2027-01');
        self::assertSame(-(Money::percentOf(154722, 1365) + Money::percentOf(41714, 1170)), array_sum(array_column($january, 'commission_minor')));
    }

    /** @return iterable<string, array{string, int}> poziom w miesiącu zwrotu i jego procent cashbacku */
    public static function refundMonthLevels(): iterable
    {
        yield 'spadek do Registered Partner (0%)' => ['registered_partner', 0];
        yield 'awans do Clinical Expert (20%)' => ['clinical_expert', 2000];
    }

    #[Test]
    #[\PHPUnit\Framework\Attributes\DataProvider('refundMonthLevels')]
    public function refund_in_a_later_month_takes_back_cashback_at_the_level_of_the_paid_month(string $januaryLevel, int $januaryCashbackBp): void
    {
        $partner = $this->closedDecember();
        $december = PartnerMonth::query()->where('partner_id', $partner->id)->where('month', '2026-12')->sole();
        self::assertGreaterThan(0, $december->cashback_minor);
        PartnerMonth::query()->updateOrCreate(['partner_id' => $partner->id, 'month' => '2027-01'], ['level' => $januaryLevel, 'protected' => false, 'level_source' => 'biuro']);

        // Pełny zwrot grudniowego zamówienia w styczniu, przy innym poziomie w styczniu.
        $this->shop->add('00000000-0000-7000-8000-000000000802', 'ANNA', '2026-12-05T10:00:00+00:00', [
            [2, 'product', 'liver-care-biotic', 10, 168000, 900],
            [3, 'product', 'flexi-care-biotic', 30, 44970, 1170],
        ], null, '2027-01-03T10:00:00+00:00');
        $this->shop->asOf = '2027-01-03T12:00:00+00:00';
        $this->travelTo(CarbonImmutable::parse('2027-01-03 12:00:00'));
        $this->app->make(\App\Modules\Programme\Application\SyncShopOrders::class)->run(CarbonImmutable::parse('2027-01-03 12:00:00'));
        $this->travelTo(CarbonImmutable::parse('2027-02-02 10:00:00', 'Europe/Warsaw'));
        $this->app->make(MonthClosings::class)->apply('2027-01');

        // Cashback cofa się po procencie poziomu z miesiąca opłacenia (Active Specialist, 5%), nie stycznia.
        $base = 0;
        foreach (\App\Modules\Programme\Domain\LedgerEntry::query()->where('partner_id', $partner->id)->where('month', '2027-01')->get() as $entry) {
            self::assertSame('2026-12', $entry->rateMonth());
            $base += Money::percentOf($entry->cashback_eligible_net_minor, $entry->rateBp('active_specialist', null));
        }
        self::assertLessThan(0, $base);
        $january = PartnerMonth::query()->where('partner_id', $partner->id)->where('month', '2027-01')->sole();
        self::assertSame($januaryLevel, $january->level);
        self::assertSame(Money::percentOf($base, 500), $january->cashback_minor);
        self::assertNotSame(Money::percentOf($base, $januaryCashbackBp), $january->cashback_minor);
    }
}
