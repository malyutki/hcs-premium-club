<?php

declare(strict_types=1);

namespace Tests\Feature\Office;

use App\Modules\Office\Application\CompareShopCodes;
use App\Modules\Office\Application\RunShopCodeTasks;
use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Office\Infrastructure\Queue\RunShopCodeTasksJob;
use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeKind;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Domain\ProfileStatus;
use App\Modules\SharedKernel\Infrastructure\Mail\TemplateMail;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Office\Concerns\BrowsesOffice;
use Tests\TestCase;

// Automat kodów w sklepie PNB (docs/etap-c/PLAN_KODY_W_SKLEPIE.md, 5): sklep jest zawsze udawany, a kolejka zatrzymana,
// żeby przebieg automatu wołać świadomie (shop()).
final class ShopCodeAutomationTest extends TestCase
{
    use BrowsesOffice;
    use RefreshDatabase;

    private const string API = 'https://sklep.example/api/hcds/codes';

    private OfficeUser $user;

    /** @var list<string> zapytania do sklepu: "PUT KOD", "RETIRE KOD" */
    private array $calls = [];

    /** @var array<string, string> kod => identyfikator z ostatniego zapytania */
    private array $references = [];

    /** @var array<string, Closure> "PUT KOD" => odpowiedź zamiast udanej */
    private array $answers = [];

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Queue::fake([RunShopCodeTasksJob::class]);
        config(['hcds.shop_api_url' => 'https://sklep.example', 'hcds.shop_codes_api_token' => str_repeat('t', 40), 'hcds.shop_codes_auto' => true]);
        Http::preventStrayRequests();
        Http::fake(function (Request $request) {
            self::assertSame('Bearer ' . str_repeat('t', 40), $request->header('Authorization')[0]);
            $path = explode('/', substr($request->url(), strlen(self::API) + 1));
            if ($request->method() === 'GET') {
                return Http::response(['exists' => false, 'managed' => false]);
            }
            $call = ($request->method() === 'PUT' ? 'PUT ' : 'RETIRE ') . $path[0];
            $this->calls[] = $call;
            $this->references[$path[0]] = $request['reference'];

            return isset($this->answers[$call]) ? ($this->answers[$call])() : Http::response(['code' => $path[0]]);
        });
        $this->user = $this->makeOfficeUser(['name' => 'Ewa Biuro']);
        $this->loginOffice($this->user);
    }

    public function test_an_approved_code_starts_working_without_any_click_in_the_shop(): void
    {
        [$anna, $code] = $this->approvedFirst('ANNA5');
        Queue::assertPushed(RunShopCodeTasksJob::class, 1);
        self::assertSame([], $this->calls);
        $this->office('GET', '/biuro/zadania')->assertSee('Zakładamy kod w sklepie. Zwykle trwa to kilka sekund.')->assertDontSee('Ustawienie kodu w sklepie:')->assertDontSee('Odhacz zadanie');

        $this->shop();
        $this->shop();

        self::assertSame(['PUT ANNA5'], $this->calls);
        $fresh = $code->fresh();
        self::assertSame($fresh->shop_reference, $this->references['ANNA5']);
        self::assertSame(DiscountCodeStatus::Aktywny, $fresh->status);
        self::assertNotNull($fresh->shop_managed_at);
        $task = OfficeTask::query()->sole();
        self::assertTrue($task->done_by_system);
        self::assertNull($task->done_by);
        Mail::assertQueued(TemplateMail::class, 1);
        Mail::assertQueued(TemplateMail::class, static fn (TemplateMail $m): bool => $m->templateKey === 'kod_dziala' && $m->hasTo($anna->email));
        $this->office('GET', '/biuro/zadania')->assertSee('automat, ');
        $this->office('GET', '/biuro/partnerzy/' . $anna->id)->assertSee('automat, ');
    }

    public function test_a_code_change_creates_the_new_code_before_retiring_the_old_one(): void
    {
        [$anna, $old, $new] = $this->approvedChange();
        $this->office('GET', '/biuro/zadania')->assertSee('Stary kod wyłączy się sam, gdy nowy będzie już w sklepie.');

        $this->answers['PUT NOWY22'] = static fn () => Http::response(null, 500);
        $this->shop();
        self::assertSame(['PUT NOWY22'], $this->calls);
        self::assertSame(DiscountCodeStatus::Aktywny, $old->fresh()->status);

        unset($this->answers['PUT NOWY22']);
        $this->travel(6)->minutes();
        $this->shop();

        self::assertSame(['PUT NOWY22', 'PUT NOWY22', 'RETIRE STARY1'], $this->calls);
        self::assertSame(DiscountCodeStatus::Wylaczony, $old->fresh()->status);
        self::assertSame('NOWY22', $anna->fresh()->activeCode()?->code);
        self::assertSame(0, OfficeTask::query()->whereNull('done_at')->count());
        Mail::assertQueued(TemplateMail::class, 1);
    }

    /** @return array<string, array{0: string, 1: int, 2: string}> */
    public static function refusals(): array
    {
        return [
            'zajęty' => ['taken', 409, 'Ten kod już jest w sklepie.'],
            'wycofany' => ['retired', 409, 'wyłączony na stałe'],
            'wyłączony w adminie' => ['inactive', 409, 'Ten kod jest w sklepie wyłączony.'],
            'inny identyfikator' => ['reference_mismatch', 409, 'z innym identyfikatorem PNB Premium Club'],
            'zły wzorzec' => ['template_invalid', 503, 'nie zna jednego z produktów'],
        ];
    }

    // Każda odmowa zatrzymuje automat, mówi dlaczego i zostawia wyjście: kod można odesłać, a następny dostaje nowy identyfikator.
    #[DataProvider('refusals')]
    public function test_a_refusal_stops_the_automation_and_the_code_can_be_sent_back(string $reason, int $status, string $text): void
    {
        [$anna, , $new] = $this->approvedChange();
        $reference = $new->shop_reference;
        $this->answers['PUT NOWY22'] = static fn () => Http::response(['reason' => $reason], $status);

        $this->shop();
        $this->travel(20)->minutes();
        $this->shop();

        self::assertSame(['PUT NOWY22'], $this->calls);
        $this->office('GET', '/biuro/zadania')->assertSee($text)->assertSee('Załatwiam ręcznie')->assertSee('Spróbuj ponownie');
        $this->office('POST', '/biuro/kody/' . $new->id . '/popraw', ['powod' => 'Wybierz inny kod.'])->assertSessionHas('biuro_status');
        self::assertSame(DiscountCodeStatus::DoPoprawy, $new->fresh()->status);
        self::assertNotSame($reference, $new->fresh()->shop_reference);
        self::assertSame(0, OfficeTask::query()->whereNull('done_at')->count());
        self::assertSame('STARY1', $anna->fresh()->activeCode()?->code);
    }

    public function test_no_answer_blocks_sending_back_until_the_shop_says_clearly_no(): void
    {
        [, $code] = $this->approvedFirst('ANNA5');
        $this->answers['PUT ANNA5'] = static fn () => throw new ConnectionException('timeout');
        $this->shop();
        $this->office('GET', '/biuro/zadania')->assertSee('Sklep nie odpowiedział. Następna próba: ' . now('Europe/Warsaw')->addMinutes(5)->format('H:i') . '.');
        $this->office('POST', '/biuro/kody/' . $code->id . '/popraw', ['powod' => 'x'])
            ->assertSessionHas('biuro_error', 'Sklep dostał już prośbę o założenie kodu ANNA5, więc nie można go odesłać do poprawy. Sprawdź Zadania.');

        // Błąd tokenu po braku odpowiedzi niczego nie wyjaśnia: kod dalej może być w sklepie.
        $this->answers['PUT ANNA5'] = static fn () => Http::response(null, 401);
        $this->travel(6)->minutes();
        $this->shop();
        self::assertNotNull(OfficeTask::query()->sole()->shop_started_at);
        $this->office('GET', '/biuro/zadania')->assertSee('Sklep nie przyjął zapytania');

        $this->answers['PUT ANNA5'] = static fn () => Http::response(['reason' => 'taken'], 409);
        $this->travel(6)->minutes();
        $this->shop();
        $this->office('POST', '/biuro/kody/' . $code->id . '/popraw', ['powod' => 'x'])->assertSessionHas('biuro_status');
    }

    public function test_a_rejected_token_leaves_no_trace_and_is_retried(): void
    {
        $this->approvedFirst('ANNA5');
        $this->answers['PUT ANNA5'] = static fn () => Http::response(null, 429);
        $this->shop();

        $task = OfficeTask::query()->sole();
        self::assertNull($task->shop_started_at);
        self::assertSame('konfiguracja', $task->shop_error);
        $this->shop();
        self::assertCount(1, $this->calls);
    }

    /** @return array<string, array{0: string}> */
    public static function closings(): array
    {
        return ['przed zapytaniem' => ['przed'], 'w trakcie zapytania' => ['w trakcie'], 'po zapytaniu' => ['po']];
    }

    // Konto zamknięte w dowolnej chwili: w sklepie nie zostaje działający kod bez właściciela.
    #[DataProvider('closings')]
    public function test_closing_the_account_never_leaves_a_working_code_in_the_shop(string $when): void
    {
        [$anna, $code] = $this->approvedFirst('ANNA5');
        if ($when === 'przed') {
            $this->close($anna);
        } elseif ($when === 'w trakcie') {
            $this->answers['PUT ANNA5'] = function () use ($anna) {
                $this->close($anna);

                return Http::response(['code' => 'ANNA5']);
            };
        }
        $this->shop();
        if ($when === 'po') {
            $this->close($anna);
        }
        $this->shop();

        self::assertSame($when === 'przed' ? [] : ['PUT ANNA5', 'RETIRE ANNA5'], $this->calls);
        self::assertContains($code->fresh()->status, [DiscountCodeStatus::Wylaczony, DiscountCodeStatus::Odrzucony]);
        self::assertSame(0, OfficeTask::query()->whereNull('done_at')->count());
        Mail::assertQueued(TemplateMail::class, $when === 'po' ? 1 : 0);
    }

    public function test_closing_the_account_mid_change_retires_the_old_code_without_waiting_for_the_new_one(): void
    {
        [$anna] = $this->approvedChange();
        $this->close($anna);
        $this->shop();

        self::assertSame(['RETIRE STARY1'], $this->calls);
        self::assertSame(0, OfficeTask::query()->whereNull('done_at')->count());
    }

    public function test_a_code_the_shop_does_not_manage_is_left_to_a_human(): void
    {
        $anna = $this->approvedPartner();
        $this->giveCode($anna, 'ANNA5');
        $this->close($anna);
        $this->answers['RETIRE ANNA5'] = static fn () => Http::response(['reason' => 'not_managed'], 409);
        $this->shop();

        $task = OfficeTask::query()->sole();
        self::assertSame(OfficeTask::SHOP_MANUAL, $task->shop_mode);
        $this->office('GET', '/biuro/zadania')->assertSee('Sprawdź w panelu sklepu, czy to na pewno kod tej osoby')->assertSee('Odhacz zadanie');
        $this->tick($task)->assertSessionHas('biuro_status');
        self::assertFalse($task->fresh()->done_by_system);
    }

    public function test_the_office_can_take_over_both_tasks_of_a_change_and_give_them_back(): void
    {
        [$anna, , $new] = $this->approvedChange();
        $setup = OfficeTask::query()->where('type', OfficeTaskType::ZalozKodWSklepie)->sole();
        $shutdown = OfficeTask::query()->where('type', OfficeTaskType::WylaczKodWSklepie)->sole();
        $this->tick($setup)->assertSessionHas('biuro_error', 'To zadanie prowadzi automat. Żeby je odhaczyć, wybierz najpierw „Załatwiam ręcznie”.');

        $this->office('POST', '/biuro/zadania/' . $shutdown->id . '/recznie')->assertSessionHas('biuro_status');
        $this->shop();
        self::assertSame([], $this->calls);
        self::assertSame(OfficeTask::SHOP_MANUAL, $setup->fresh()->shop_mode);
        $this->office('GET', '/biuro/zadania')->assertSee('Ustawienie kodu w sklepie:')->assertSee('Odhacz zadanie');

        $this->office('POST', '/biuro/zadania/' . $setup->id . '/ponow')->assertSessionHas('biuro_status', 'Zadanie wróciło do automatu.');
        $this->shop();
        self::assertSame(['PUT NOWY22', 'RETIRE STARY1'], $this->calls);
        self::assertSame('NOWY22', $anna->fresh()->activeCode()?->code);
        $this->office('POST', '/biuro/zadania/' . $setup->id . '/recznie')->assertSessionHas('biuro_error', 'Tego zadania nie da się już przełączyć.');
        self::assertSame(DiscountCodeStatus::Aktywny, $new->fresh()->status);
    }

    // Biuro przejmuje zadanie w trakcie zapytania, a sklep zdążył założyć kod: liczy się odpowiedź sklepu.
    public function test_taking_over_during_the_request_still_records_the_created_code(): void
    {
        [, $code] = $this->approvedFirst('ANNA5');
        $this->answers['PUT ANNA5'] = function () {
            $this->office('POST', '/biuro/zadania/' . OfficeTask::query()->sole()->id . '/recznie')->assertSessionHas('biuro_status');

            return Http::response(['code' => 'ANNA5']);
        };
        $this->shop();

        self::assertSame(DiscountCodeStatus::Aktywny, $code->fresh()->status);
    }

    // Przejęte zadanie nie obiecuje kolejnej próby: ani po kliknięciu, ani gdy brak odpowiedzi przyszedł już po przejęciu.
    public function test_a_task_taken_over_does_not_promise_another_attempt(): void
    {
        [, $code] = $this->approvedFirst('ANNA5');
        $task = OfficeTask::query()->sole();
        $this->answers['PUT ANNA5'] = function () use ($task) {
            $this->office('POST', '/biuro/zadania/' . $task->id . '/recznie');

            return Http::response(null, 500);
        };
        $this->shop();
        self::assertNull($task->fresh()->shop_next_attempt_at);
        self::assertNotNull($task->fresh()->shop_started_at);
        $this->office('GET', '/biuro/zadania')->assertDontSee('Następna próba')->assertSee('Odhacz zadanie');
        $this->office('GET', '/biuro/kody')->assertDontSee('PNB Premium Club zakłada go w sklepie')->assertDontSee('Sklep dostał już prośbę');
        $this->office('POST', '/biuro/kody/' . $code->id . '/popraw', ['powod' => 'x'])->assertSessionHas('biuro_error');

        $task->fresh()->forceFill(['shop_mode' => OfficeTask::SHOP_AUTO, 'shop_error' => 'brak_odpowiedzi', 'shop_next_attempt_at' => now()])->save();
        $this->office('GET', '/biuro/zadania')->assertSee('Następna próba');
        $this->office('POST', '/biuro/zadania/' . $task->id . '/recznie')->assertSessionHas('biuro_status');
        self::assertNull($task->fresh()->shop_error);

        $task->fresh()->forceFill(['shop_mode' => OfficeTask::SHOP_AUTO, 'shop_error' => 'brak_odpowiedzi', 'shop_next_attempt_at' => now()])->save();
        config(['hcds.shop_codes_auto' => false]);
        $this->office('GET', '/biuro/zadania')->assertDontSee('Następna próba')->assertSee('Odhacz zadanie');
    }

    // Kod przekazany HCDS i wyłączony przed nocnym porównaniem: jego zamówienia i tak pobierają się od początku programu.
    public function test_retiring_a_code_handed_over_the_same_day_fetches_its_orders_again(): void
    {
        $anna = $this->approvedPartner();
        $code = $this->giveCode($anna, 'ANNA5');
        $code->forceFill(['orders_synced_at' => now()])->save();
        $this->close($anna);
        $this->shop();

        self::assertNotNull($code->fresh()->shop_managed_at);
        self::assertNull($code->fresh()->getAttribute('orders_synced_at'));
    }

    // Kod wyłączony w panelu sklepu może tam wrócić do życia, więc zamknięcie konta i tak go wycofuje.
    public function test_closing_the_account_retires_a_code_the_shop_reported_as_inactive(): void
    {
        [$anna] = $this->approvedFirst('ANNA5');
        $this->answers['PUT ANNA5'] = static fn () => Http::response(['reason' => 'inactive'], 409);
        $this->shop();
        $this->close($anna);
        $this->shop();

        self::assertSame(['PUT ANNA5', 'RETIRE ANNA5'], $this->calls);
    }

    public function test_a_run_stops_before_the_queue_worker_would_be_killed(): void
    {
        $this->approvedFirst('ANNA5');
        $this->approvedFirst('EWA55');
        $this->answers['PUT ANNA5'] = function () {
            $this->travel(41)->seconds();

            return Http::response(null, 500);
        };
        (new RunShopCodeTasksJob())->handle($this->app->make(RunShopCodeTasks::class));
        self::assertSame(['PUT ANNA5'], $this->calls);
        self::assertLessThan((int) config('queue.connections.database.retry_after'), (new RunShopCodeTasksJob())->timeout);

        $this->shop();
        self::assertSame(['PUT ANNA5', 'PUT EWA55'], $this->calls);
    }

    public function test_the_comparison_skips_a_code_finished_after_the_shop_list_was_read(): void
    {
        [, $code] = $this->approvedFirst('ANNA5');
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([self::API => function () use ($code) {
            $code->forceFill(['status' => DiscountCodeStatus::Aktywny])->save();
            OfficeTask::query()->update(['done_at' => now()]);

            return Http::response(['codes' => [], 'next_after' => null]);
        }]);

        self::assertSame([], $this->app->make(CompareShopCodes::class)->run());
    }

    public function test_requests_to_the_shop_never_run_inside_a_transaction(): void
    {
        $level = \Illuminate\Support\Facades\DB::transactionLevel();
        $during = null;
        $this->approvedFirst('ANNA5');
        $this->answers['PUT ANNA5'] = static function () use (&$during) {
            $during = \Illuminate\Support\Facades\DB::transactionLevel();

            return Http::response(['code' => 'ANNA5']);
        };
        $this->shop();
        self::assertSame($level, $during);
    }

    public function test_with_the_automation_off_nothing_is_sent_and_the_office_works_as_before(): void
    {
        config(['hcds.shop_codes_auto' => false]);
        [, $code] = $this->approvedFirst('ANNA5');
        Queue::assertNotPushed(RunShopCodeTasksJob::class);
        $this->artisan('hcds:kody-sklepu')->assertSuccessful();
        $this->office('GET', '/biuro/zadania')->assertSee('Ustawienie kodu w sklepie:')->assertDontSee('Załatwiam ręcznie');

        // Zadanie sprzed włączenia automatu zostaje ręczne: ktoś mógł już założyć ten kod w sklepie.
        config(['hcds.shop_codes_auto' => true]);
        $this->shop();
        self::assertSame([], $this->calls);
        $this->tick(OfficeTask::query()->sole())->assertSessionHas('biuro_status');
        self::assertSame(DiscountCodeStatus::Aktywny, $code->fresh()->status);
        self::assertNull($code->fresh()->shop_managed_at);
    }

    public function test_turning_the_automation_off_hands_started_tasks_back_to_the_office(): void
    {
        [, $code] = $this->approvedFirst('ANNA5');
        $this->answers['PUT ANNA5'] = static fn () => Http::response(null, 500);
        $this->shop();
        config(['hcds.shop_codes_auto' => false]);

        $this->office('POST', '/biuro/kody/' . $code->id . '/popraw', ['powod' => 'x'])->assertSessionHas('biuro_error');
        $this->tick(OfficeTask::query()->sole())->assertSessionHas('biuro_status');
        self::assertSame(DiscountCodeStatus::Aktywny, $code->fresh()->status);
    }

    // Od 01.01.2027 instrukcja ręczna mówi o 5% i o przekazaniu kodu HCDS.
    public function test_the_manual_instruction_follows_the_price_policy_date(): void
    {
        config(['hcds.shop_codes_auto' => false]);
        $this->travelTo('2026-12-31 22:59:00');
        $this->loginOffice($this->user);
        $this->approvedFirst('ANNA5');
        $this->office('GET', '/biuro/zadania')->assertSee('0,39 zł na każdym shocie')->assertDontSee('Procent na produkt');
        $this->travelTo('2026-12-31 23:01:00');
        $this->office('GET', '/biuro/zadania')->assertSee('Procent na produkt: 5% na każdym z 22 produktów')->assertDontSee('0,39 zł')->assertSee('przekazanie go PNB Premium Club');
    }

    public function test_the_comparison_reports_each_difference_once_and_closes_it_when_it_is_gone(): void
    {
        config(['hcds.shop_codes_auto' => false]);
        $anna = $this->approvedPartner();
        $missing = $this->giveCode($anna, 'BRAK1');
        $good = $this->giveCode($this->approvedPartner(), 'DOBRY1');
        $good->forceFill(['orders_synced_at' => now()])->save();
        $this->giveCode($this->approvedPartner(), 'WYLACZONY1');
        $this->giveCode($this->approvedPartner(), 'DAWNY1', DiscountCodeStatus::Wylaczony);
        $this->giveCode($this->approvedPartner(), 'INNA1');
        $this->giveCode($this->approvedPartner(), 'INNA2');
        $list = [
            'DAWNY1' => [true, true], 'DOBRY1' => [true, true], 'INNA1' => [true, false], 'INNA2' => [true, false],
            'OBCY1' => [true, true], 'WYLACZONY1' => [false, true],
        ];
        $expected = ['BRAK1' => 'brak', 'DAWNY1' => 'nadal_dziala', 'INNA1, INNA2' => 'stawka', 'OBCY1' => 'nieznany', 'WYLACZONY1' => 'nie_dziala'];

        foreach ([1, 2] as $night) {
            $problems = $this->compare($list);
            ksort($problems);
            self::assertSame($expected, $problems);
            self::assertSame(5, OfficeTask::query()->where('type', OfficeTaskType::KodNiezgodny)->count());
        }
        // Kod widziany w sklepie pierwszy raz jako kod HCDS: zamówienia pobierają się jeszcze raz od początku programu.
        self::assertNotNull($good->fresh()->shop_managed_at);
        self::assertNull($good->fresh()->getAttribute('orders_synced_at'));
        self::assertNull($missing->fresh()->shop_managed_at);
        $good->forceFill(['orders_synced_at' => now()])->save();
        $this->office('GET', '/biuro/zadania')->assertOk()->assertSee('Sklep ma działający kod PNB Premium Club, którego nie ma w PNB Premium Club.')->assertSee('INNA1, INNA2');

        $this->compare(['BRAK1' => [true, true]] + array_diff_key($list, ['OBCY1' => 1]));
        self::assertSame(['DAWNY1', 'INNA1, INNA2', 'WYLACZONY1'], OfficeTask::query()->whereNull('done_at')->get()->map(static fn (OfficeTask $t): string => $t->payload['code'])->sort()->values()->all());
        self::assertNotNull($good->fresh()->getAttribute('orders_synced_at'));
    }

    public function test_a_failed_comparison_changes_nothing(): void
    {
        $this->giveCode($this->approvedPartner(), 'ANNA5');
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([self::API . '?after=A' => Http::response(null, 500), self::API => Http::response(['codes' => [], 'next_after' => 'A'])]);

        $this->artisan('hcds:kody-sklepu-porownaj')->assertFailed();
        self::assertSame(0, OfficeTask::query()->count());
    }

    public function test_the_handover_command_lists_only_codes_the_shop_does_not_manage_yet(): void
    {
        $code = $this->giveCode($this->approvedPartner(), 'ANNA5');
        $this->giveCode($this->approvedPartner(), 'EWA55')->forceFill(['shop_managed_at' => now()])->save();
        $this->giveCode($this->approvedPartner(), 'DAWNY1', DiscountCodeStatus::Wylaczony);

        $this->artisan('hcds:kody-sklepu-przekaz')->expectsOutput('php artisan orders:partner-codes-adopt ANNA5=' . $code->shop_reference)->assertSuccessful();
    }

    public function test_the_panel_asks_the_shop_about_the_name_and_works_when_it_does_not_answer(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake([self::API . '/ZAJETY5' => Http::response(['exists' => true, 'managed' => false]), self::API . '/WOLNY55' => Http::response(null, 500)]);
        $anna = $this->makePartner();
        $this->login($anna, 'p');

        self::assertFalse($this->visit('GET', '/panel/kod/sprawdz?kod=zajety5', [], 'p')->json('wolny'));
        $this->visit('POST', '/panel/kod', ['kod' => 'ZAJETY5'], 'p')->assertSessionHasErrors('kod', null, 'kod');
        self::assertSame(0, $anna->discountCodes()->count());
        $this->visit('POST', '/panel/kod', ['kod' => 'WOLNY55'], 'p')->assertSessionHasNoErrors();
        self::assertSame('WOLNY55', $anna->discountCodes()->sole()->code);
    }

    public function test_the_shop_reference_never_leaves_in_an_export(): void
    {
        $code = $this->giveCode($this->approvedPartner(), 'ANNA5');

        self::assertArrayNotHasKey('shop_reference', $code->fresh()->toArray());
    }

    /**
     * @param array<string, array{0: bool, 1: bool}> $codes
     * @return array<string, string>
     */
    private function compare(array $codes): array
    {
        Http::swap(new \Illuminate\Http\Client\Factory());
        ksort($codes);
        $rows = [];
        foreach ($codes as $code => [$active, $matches]) {
            $rows[] = ['code' => $code, 'active' => $active, 'matches_template' => $matches];
        }
        [$first, $second] = [array_slice($rows, 0, 2), array_slice($rows, 2)];
        Http::fake([
            self::API . '?after=' . $first[1]['code'] => Http::response(['codes' => $second, 'next_after' => null]),
            self::API => Http::response(['codes' => $first, 'next_after' => $first[1]['code']]),
        ]);

        return $this->app->make(CompareShopCodes::class)->run();
    }

    private function shop(): void
    {
        $this->app->make(RunShopCodeTasks::class)->run();
    }

    private function close(Partner $partner): void
    {
        $this->office('POST', '/biuro/partnerzy/' . $partner->id . '/zamknij', ['potwierdzenie' => '1'])->assertSessionHas('biuro_status');
    }

    private function tick(OfficeTask $task): \Illuminate\Testing\TestResponse
    {
        return $this->office('POST', '/biuro/zadania/' . $task->id . '/wykonane', ['potwierdzenie' => '1']);
    }

    /** @return array{0: Partner, 1: DiscountCode} */
    private function approvedFirst(string $name): array
    {
        $anna = $this->approvedPartner();
        $code = $this->giveCode($anna, $name, DiscountCodeStatus::Proponowany);
        $this->office('POST', '/biuro/kody/' . $code->id . '/zatwierdz')->assertSessionHas('biuro_status');

        return [$anna, $code];
    }

    /** @return array{0: Partner, 1: DiscountCode, 2: DiscountCode} */
    private function approvedChange(): array
    {
        $anna = $this->approvedPartner();
        $old = $this->giveCode($anna, 'STARY1');
        $new = $this->giveCode($anna, 'NOWY22', DiscountCodeStatus::Proponowany, DiscountCodeKind::Zmiana);
        $this->office('POST', '/biuro/kody/' . $new->id . '/zatwierdz')->assertSessionHas('biuro_status');

        return [$anna, $old, $new];
    }

    private function approvedPartner(): Partner
    {
        static $number = 700;
        $number++;

        return $this->makePartner(['profile_status' => ProfileStatus::Zatwierdzony, 'identifier' => Partner::identifierFor('PC_', $number), 'identifier_number' => $number]);
    }
}
