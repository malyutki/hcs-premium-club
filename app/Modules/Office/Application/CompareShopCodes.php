<?php

declare(strict_types=1);

namespace App\Modules\Office\Application;

use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\SharedKernel\Domain\ShopCodesClient;
use Illuminate\Support\Facades\DB;

// Nocne porównanie kodów HCDS ze sklepem PNB (docs/etap-c/PLAN_KODY_W_SKLEPIE.md, 5.5). W sklepie niczego nie zmienia:
// zakłada zadanie "Kod niezgodny ze sklepem" i samo je zamyka, gdy różnica zniknie. Działa także przy wyłączonym automacie.
final class CompareShopCodes
{
    public const string MISSING = 'brak';

    public const string INACTIVE = 'nie_dziala';

    public const string STILL_ACTIVE = 'nadal_dziala';

    public const string UNKNOWN = 'nieznany';

    public const string RATES = 'stawka';

    public function __construct(private readonly ShopCodesClient $shop)
    {
    }

    /** @return array<string, string> kod => powód; przy innej zniżce jeden wpis z listą kodów */
    public function run(): array
    {
        // Lista ze sklepu przed odczytem z HCDS: kod założony w międzyczasie ma tu zadanie albo świeży stan.
        $started = now();
        $shop = $this->shop->all();
        $codes = DiscountCode::query()->orderBy('code')->get()->keyBy('code');
        $busy = OfficeTask::query()->whereIn('type', OfficeTaskType::shopCodes())
            // Także odhaczone po pobraniu listy: lista ze sklepu jeszcze ich nie zna.
            ->where(static fn ($query) => $query->whereNull('done_at')->orWhere('done_at', '>=', $started->startOfSecond()))->get()
            ->map(static fn (OfficeTask $task): string => (string) ($task->payload['code'] ?? ''))->all();

        $problems = [];
        $rates = [];
        foreach ($codes as $name => $code) {
            $name = (string) $name;
            $inShop = $shop[$name] ?? null;
            if ($inShop !== null && $code->shop_managed_at === null) {
                $this->nowManaged($code);
            }
            if (in_array($name, $busy, true)) {
                continue;
            }
            $shouldWork = in_array($code->status, [DiscountCodeStatus::Aktywny, DiscountCodeStatus::SklepBezKonta], true);
            if ($shouldWork && $inShop === null) {
                $problems[$name] = self::MISSING;
            } elseif ($shouldWork && ! $inShop['active']) {
                $problems[$name] = self::INACTIVE;
            } elseif (! $shouldWork && ($inShop['active'] ?? false)) {
                $problems[$name] = self::STILL_ACTIVE;
            } elseif ($shouldWork && ! $inShop['matches_template']) {
                $rates[] = $name;
            }
        }
        foreach ($shop as $name => $state) {
            $name = (string) $name;
            if ($state['active'] && ! $codes->has($name) && ! in_array($name, $busy, true)) {
                $problems[$name] = self::UNKNOWN;
            }
        }
        if ($rates !== []) {
            $problems[implode(', ', $rates)] = self::RATES;
        }
        $this->saveTasks($problems, $codes);

        return $problems;
    }

    // Kod przekazany HCDS dopiero teraz: jego wcześniejsze zamówienia mogły nie przychodzić (sklep oddaje zamówienia na 5%
    // tylko dla kodów HCDS), więc następna synchronizacja pobiera go od początku programu. Zamówienia już zapisane zostają.
    private function nowManaged(DiscountCode $code): void
    {
        DiscountCode::query()->whereKey($code->getKey())->update(['shop_managed_at' => now(), 'orders_synced_at' => null]);
    }

    /**
     * @param array<string, string> $problems
     * @param \Illuminate\Support\Collection<array-key, DiscountCode> $codes
     */
    private function saveTasks(array $problems, \Illuminate\Support\Collection $codes): void
    {
        DB::transaction(static function () use ($problems, $codes): void {
            $open = OfficeTask::query()->where('type', OfficeTaskType::KodNiezgodny)->whereNull('done_at')->lockForUpdate()->get();
            $known = [];
            foreach ($open as $task) {
                $name = (string) ($task->payload['code'] ?? '');
                if (($problems[$name] ?? null) === ($task->payload['niezgodnosc'] ?? null) && ! isset($known[$name])) {
                    $known[$name] = true;

                    continue;
                }
                $task->forceFill(['done_at' => now(), 'done_by_system' => true])->save();
            }
            foreach ($problems as $name => $reason) {
                if (isset($known[$name])) {
                    continue;
                }
                $task = new OfficeTask(['type' => OfficeTaskType::KodNiezgodny, 'payload' => ['code' => (string) $name, 'niezgodnosc' => $reason]]);
                $code = $codes->get($name);
                if ($code instanceof DiscountCode) {
                    $task->subject()->associate($code);
                }
                $task->save();
            }
        });
    }
}
