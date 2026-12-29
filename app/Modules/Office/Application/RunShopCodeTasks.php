<?php

declare(strict_types=1);

namespace App\Modules\Office\Application;

use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\SharedKernel\Domain\ShopCodeResult;
use App\Modules\SharedKernel\Domain\ShopCodesClient;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

// Automat sklepu (docs/etap-c/PLAN_KODY_W_SKLEPIE.md, 5.2 i 5.3): załatwia otwarte zadania "załóż kod" i "wyłącz kod" tak,
// jak zrobiłoby to Biuro, i odhacza je przez CompleteOfficeTask. Zapytanie do sklepu idzie zawsze poza transakcją:
// przed nim zostaje ślad (shop_started_at), po nim wynik.
final class RunShopCodeTasks
{
    private const string LOCK = 'hcds-kody-sklepu';

    private const int RETRY_MINUTES = 5;

    // Po tylu sekundach przebieg nie zaczyna kolejnego zadania: gdy sklep nie odpowiada, resztę weźmie następny.
    private const int RUN_SECONDS = 240;

    public function __construct(
        private readonly ShopCodesClient $shop,
        private readonly CompleteOfficeTask $complete,
    ) {
    }

    /** @return int liczba zadań, o które zapytano sklep */
    public function run(int $seconds = self::RUN_SECONDS): int
    {
        if (! OfficeTask::shopAutomationEnabled()) {
            return 0;
        }
        try {
            // Jeden przebieg naraz: kolejka i harmonogram nie wchodzą sobie w drogę.
            return Cache::lock(self::LOCK, $seconds + 60)->block(5, fn (): int => $this->runAll($seconds));
        } catch (LockTimeoutException) {
            // Trwa inny przebieg: co zostanie, weźmie on albo harmonogram za kilka minut.
            return 0;
        }
    }

    private function runAll(int $seconds): int
    {
        $until = now()->addSeconds($seconds);
        $tried = [];
        while (now()->lessThan($until) && ($task = $this->next($tried)) !== null) {
            $tried[] = (int) $task->getKey();
            $this->attempt($task);
        }

        return count($tried);
    }

    /**
     * Najpierw wyłączenia po zamknięciu konta, potem nowe kody, na końcu stary kod przy zmianie i tylko wtedy, gdy nowy
     * już jest w sklepie: pacjent nie zostaje bez działającego kodu.
     *
     * @param list<int> $tried
     */
    private function next(array $tried): ?OfficeTask
    {
        $due = OfficeTask::query()
            ->where('shop_mode', OfficeTask::SHOP_AUTO)
            ->whereNull('done_at')
            ->whereKeyNot($tried)
            ->where(static fn ($query) => $query->whereNull('shop_next_attempt_at')->orWhere('shop_next_attempt_at', '<=', now()))
            ->orderBy('id')
            ->get()
            ->filter(static fn (OfficeTask $task): bool => ! $task->waitsForNewCode());

        return $due->sortBy(static fn (OfficeTask $task): array => [match (true) {
            $task->type === OfficeTaskType::ZalozKodWSklepie => 1,
            isset($task->payload['replacement_code_id']) => 2,
            default => 0,
        }, $task->getKey()])->first();
    }

    private function attempt(OfficeTask $task): void
    {
        $claim = DB::transaction(function () use ($task): ?array {
            $locked = OfficeTask::lockWithCodes($task);
            $code = $locked->subject;
            if ($locked->isDone() || $locked->shop_mode !== OfficeTask::SHOP_AUTO) {
                return null;
            }
            if (! $code instanceof DiscountCode || $this->complete->isStale($locked)) {
                $locked->forceFill(['shop_mode' => OfficeTask::SHOP_STOPPED, 'shop_error' => 'nieaktualne', 'shop_next_attempt_at' => null])->save();

                return null;
            }
            $startedBefore = $locked->shop_started_at !== null;
            $locked->forceFill([
                'shop_started_at' => $locked->shop_started_at ?? now(),
                // Gdyby proces padł w trakcie zapytania, zadanie wróci samo.
                'shop_next_attempt_at' => now()->addMinutes(self::RETRY_MINUTES),
            ])->save();

            return ['type' => $locked->type, 'code' => $code->code, 'reference' => (string) $code->shop_reference, 'started_before' => $startedBefore];
        });
        if ($claim === null) {
            return;
        }

        $result = $claim['type'] === OfficeTaskType::ZalozKodWSklepie
            ? $this->shop->create($claim['code'], $claim['reference'])
            : $this->shop->retire($claim['code'], $claim['reference']);

        if ($result->done) {
            // Konto zamknięte w trakcie zapytania: zadanie jest anulowane, a ShutDownPartnerCodes utworzyło już zadanie
            // "wyłącz", bo widziało shop_started_at. Tutaj nie ma wtedy nic do zrobienia.
            $this->complete->handle($task, null, null);

            return;
        }
        DB::transaction(static function () use ($task, $claim, $result): void {
            $locked = OfficeTask::lockWithCodes($task);
            if (! $locked->isDone()) {
                self::saveFailure($locked, $claim['type'], $claim['started_before'], $result);
            }
        });
    }

    private static function saveFailure(OfficeTask $task, OfficeTaskType $type, bool $startedBefore, ShopCodeResult $result): void
    {
        if ($result->refusal !== null) {
            $creating = $type === OfficeTaskType::ZalozKodWSklepie;
            $task->forceFill([
                'shop_error' => $result->refusal,
                'shop_next_attempt_at' => null,
                // Odmowa założenia: kodu Partnera na pewno nie ma w sklepie albo nie działa, więc można go odesłać do poprawy.
                'shop_started_at' => $creating ? null : $task->shop_started_at,
                // Odmowa wyłączenia: kod założono ręcznie i nie przekazano HCDS, więc wyłącza go człowiek.
                'shop_mode' => $task->shop_mode === OfficeTask::SHOP_AUTO ? ($creating ? OfficeTask::SHOP_STOPPED : OfficeTask::SHOP_MANUAL) : $task->shop_mode,
            ])->save();

            return;
        }
        // Biuro przejęło zadanie w trakcie zapytania: automat go nie ponowi, zostaje tylko ślad, że kod może być w sklepie.
        $retried = $task->shop_mode === OfficeTask::SHOP_AUTO;
        $task->forceFill([
            'shop_error' => $retried ? $result->retry : null,
            'shop_next_attempt_at' => $retried ? now()->addMinutes(self::RETRY_MINUTES) : null,
            // Sklep na pewno niczego nie zrobił: ślad wraca do stanu sprzed próby (wcześniejszy brak odpowiedzi zostaje).
            'shop_started_at' => $result->retry === ShopCodeResult::CONFIGURATION && ! $startedBefore ? null : $task->shop_started_at,
        ])->save();
    }
}
