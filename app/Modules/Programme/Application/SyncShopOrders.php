<?php

declare(strict_types=1);

namespace App\Modules\Programme\Application;

use App\Modules\Knowledge\Domain\CatalogProduct;
use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Programme\Domain\LedgerEntry;
use App\Modules\Programme\Domain\LineFact;
use App\Modules\Programme\Domain\LineFacts;
use App\Modules\Programme\Domain\ShopOrder;
use App\Modules\Programme\Domain\ShopOrderLine;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Application\Settings;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

// Synchronizacja zamówień ze sklepu PNB (plan etapu C, sekcja 4) i księga faktów (sekcja 5).
// - Idempotentna: zamówienia i pozycje po identyfikatorach sklepu, wpisy księgi z unikalnym kluczem (pozycja, produkt, powód).
// - Fakty pozycji liczą się raz, przy pierwszym zaksięgowaniu, i zostają zamrożone; cofnięcie to dokładna odwrotność zapisanych wpisów.
// - Kod nowy w synchronizacji pobiera się od początku programu, pozostałe od kursora (czas sklepu) minus zakładka.
final class SyncShopOrders
{
    // Zakładka okna: zdarzenia z ostatniej doby czytamy ponownie, na wypadek opóźnionych zapisów w sklepie.
    private const int OVERLAP_HOURS = 24;

    // Sklep przyjmuje najwyżej 500 kodów w zapytaniu; mniejsze paczki trzymają też adres w rozsądnej długości.
    private const int CODES_PER_REQUEST = 200;

    public function __construct(
        private readonly ShopOrdersClient $client,
        private readonly ProgrammeCatalog $catalog,
        private readonly Settings $settings,
        private readonly AuditLog $auditLog,
    ) {
    }

    /**
     * @param DateTimeImmutable|null $reconcileFrom pełne uzgodnienie przed zamknięciem miesiąca: kody znane pobierane
     *                                             co najmniej od tej chwili (np. od początku zamykanego miesiąca)
     * @return array{orders: int, entries: int}
     */
    public function run(?CarbonImmutable $now = null, ?DateTimeImmutable $reconcileFrom = null): array
    {
        $startedAt = $now ?? CarbonImmutable::now();
        $codes = DiscountCode::query()
            ->whereIn('status', [DiscountCodeStatus::Aktywny, DiscountCodeStatus::Wylaczony, DiscountCodeStatus::SklepBezKonta])
            ->get()->keyBy('code');
        $touched = [];
        $asOf = null;
        $start = new DateTimeImmutable((string) config('hcds.program_start'));
        $new = $codes->filter(static fn (DiscountCode $code): bool => $code->getAttribute('orders_synced_at') === null);
        $known = $codes->diffKeys($new);

        // Najpierw kody nowe w synchronizacji, od początku programu; ich as_of wyznacza górną granicę całej synchronizacji.
        $knownSince = $this->since($start);
        if ($reconcileFrom !== null && $reconcileFrom < $knownSince) {
            $knownSince = $reconcileFrom < $start ? $start : $reconcileFrom;
        }
        foreach ([[$new, $start], [$known, $knownSince]] as [$group, $since]) {
            foreach ($group->keys()->map(static fn ($code): string => (string) $code)->chunk(self::CODES_PER_REQUEST) as $chunk) {
                $asOf = $this->fetch($since, $chunk->values()->all(), $asOf, $codes, $startedAt, $touched);
            }
        }
        if ($asOf !== null) {
            DiscountCode::query()->whereKey($new->modelKeys())->update(['orders_synced_at' => CarbonImmutable::parse($asOf)]);
        }
        $entries = $this->postLedger(array_keys($touched));
        // Bez zapytania do sklepu nie ma czasu sklepu: kursor zostaje bez zmian.
        if ($asOf !== null) {
            $this->settings->set('zamowienia_kursor', $asOf);
        }

        return ['orders' => count($touched), 'entries' => $entries];
    }

    /**
     * Księguje zaległe fakty: zamówienia z tej synchronizacji, pozycje bez wpisu (np. po uzupełnieniu katalogu)
     * i cofnięcia bez wpisu odwrotnego. Błąd jednego zamówienia nie blokuje pozostałych.
     *
     * @param list<int> $touchedIds
     */
    public function postLedger(array $touchedIds = []): int
    {
        return LedgerLock::run(fn (): int => $this->postLedgerLocked($touchedIds));
    }

    /** @param list<int> $touchedIds */
    private function postLedgerLocked(array $touchedIds): int
    {
        $this->catalog->forget();
        $created = 0;
        ShopOrder::query()
            ->where(static function (Builder $pending) use ($touchedIds): void {
                $pending->whereKey($touchedIds)
                    ->orWhere(static fn (Builder $unbooked): Builder => $unbooked->whereNull('accrual_skipped')->whereHas('lines', static fn (Builder $line): Builder => $line->whereDoesntHave(
                        'ledgerEntries',
                        static fn (Builder $entry): Builder => $entry->where('reason', LedgerEntry::REASON_ORDER),
                    )))
                    ->orWhere(static fn (Builder $reversed): Builder => $reversed
                        ->where(static fn (Builder $event): Builder => $event->whereNotNull('cancelled_at')->orWhereNotNull('refunded_at'))
                        ->whereHas('lines', static fn (Builder $line): Builder => $line
                            ->whereHas('ledgerEntries', static fn (Builder $entry): Builder => $entry->where('reason', LedgerEntry::REASON_ORDER))
                            ->whereDoesntHave('ledgerEntries', static fn (Builder $entry): Builder => $entry->where('reason', LedgerEntry::REASON_REVERSAL))));
            })
            ->with(['lines.ledgerEntries'])
            ->orderBy('id')
            ->chunkById(100, function (Collection $orders) use (&$created): void {
                foreach ($orders as $order) {
                    assert($order instanceof ShopOrder);
                    try {
                        $created += $this->postOrder($order);
                    } catch (Throwable $exception) {
                        // Zamówienie zostaje do następnej synchronizacji; reszta księguje się normalnie.
                        report($exception);
                    }
                }
            });
        $this->assignLinkedPartners();

        return $created;
    }

    private function since(DateTimeImmutable $start): DateTimeImmutable
    {
        $cursor = $this->settings->get('zamowienia_kursor');
        if (! is_string($cursor) || $cursor === '') {
            return $start;
        }
        $since = (new DateTimeImmutable($cursor))->modify('-' . self::OVERLAP_HOURS . ' hours');

        return $since < $start ? $start : $since;
    }

    /**
     * Wszystkie strony jednego zapytania; zwraca as_of (pierwszy z całej synchronizacji obowiązuje dla kolejnych).
     *
     * @param list<string> $codeList
     * @param \Illuminate\Support\Collection<array-key, DiscountCode> $codes
     * @param array<int, true> $touched
     */
    private function fetch(DateTimeImmutable $since, array $codeList, ?string $until, \Illuminate\Support\Collection $codes, CarbonImmutable $now, array &$touched): ?string
    {
        if ($codeList === []) {
            return $until;
        }
        $after = null;
        do {
            $result = $this->client->page($since, $codeList, $until, $after);
            $until ??= $result['as_of'];
            foreach ($result['orders'] as $order) {
                $code = $codes->get(mb_strtoupper($order['code']));
                if ($code instanceof DiscountCode) {
                    $touched[$this->store($order, $code, $now)] = true;
                }
            }
            $after = $result['next_after'];
        } while (is_string($after));

        return $until;
    }

    /** @param array{id: string, code: string, code_id?: string, discount_minor?: int, placed_at: string, paid_at: string, cancelled_at: string|null, refunded_at: string|null, lines: list<array{id: int, reference: string, type: string, quantity: int, line_total_minor: int, discount_minor: int|null}>} $data */
    private function store(array $data, DiscountCode $code, CarbonImmutable $now): int
    {
        return DB::transaction(function () use ($data, $code, $now): int {
            $order = ShopOrder::query()->where('shop_order_id', $data['id'])->lockForUpdate()->first() ?? new ShopOrder(['shop_order_id' => $data['id']]);
            $order->fill([
                'code' => mb_strtoupper($data['code']),
                'discount_code_id' => $code->getKey(),
                'placed_at' => self::utc($data['placed_at']),
                'paid_at' => self::utc($data['paid_at']),
                // Pierwsze zapisane anulowanie i zwrot zostają: późniejsza odpowiedź ich nie zmienia.
                'cancelled_at' => $order->cancelled_at ?? ($data['cancelled_at'] !== null ? self::utc($data['cancelled_at']) : null),
                'refunded_at' => $order->refunded_at ?? ($data['refunded_at'] !== null ? self::utc($data['refunded_at']) : null),
                'synced_at' => $now,
            ])->save();
            foreach ($data['lines'] as $line) {
                ShopOrderLine::query()->updateOrCreate(['shop_line_id' => $line['id']], [
                    'shop_order_id' => $order->getKey(),
                    'kind' => $line['type'],
                    'reference' => $line['reference'],
                    'quantity' => $line['quantity'],
                    'gross_minor' => $line['line_total_minor'],
                    'discount_minor' => $line['discount_minor'],
                ]);
            }

            return (int) $order->getKey();
        });
    }

    private function postOrder(ShopOrder $order): int
    {
        $created = 0;
        if ($order->getAttribute('accrual_skipped') === null && $this->closedAccountAtPlacement($order) && $order->lines->every(
            static fn (ShopOrderLine $line): bool => $line->ledgerEntries->isEmpty(),
        )) {
            // Plan etapu C, sekcja 4: konto zamknięte albo wykluczone, zamówienie zapisane bez naliczeń.
            $order->forceFill(['accrual_skipped' => ShopOrder::SKIPPED_ACCOUNT_CLOSED])->save();
        }
        if ($order->getAttribute('accrual_skipped') !== null) {
            return 0;
        }
        $reversedAt = $order->reversedAt();
        foreach ($order->lines as $line) {
            $entries = $line->ledgerEntries;
            $booked = $entries->where('reason', LedgerEntry::REASON_ORDER);
            if ($booked->isEmpty()) {
                $facts = $this->facts($line);
                if ($facts === null) {
                    $this->reportUnknown($line);

                    continue;
                }
                $booked = $this->book($line, $order, $facts);
                $created += $booked->count();
            }
            if ($reversedAt !== null && $entries->where('reason', LedgerEntry::REASON_REVERSAL)->isEmpty()) {
                $created += $this->reverse($booked, LedgerEntry::monthOf($reversedAt));
            }
        }

        return $created;
    }

    /** @return list<LineFact>|null */
    private function facts(ShopOrderLine $line): ?array
    {
        $discount = $line->discount_minor ?? 0;
        if ($line->kind === 'product') {
            $product = $this->catalog->product($line->reference);

            return $product === null ? null : [LineFacts::forProduct($product, $line->quantity, $line->gross_minor, $discount)];
        }
        if ($line->kind === 'bundle') {
            $components = $this->catalog->bundle($line->reference);

            return $components === null ? null : LineFacts::forBundle($components, $line->quantity, $line->gross_minor, $discount);
        }

        return null;
    }

    /**
     * Wszystkie fakty pozycji w jednej transakcji: od tej chwili są zamrożone (późniejsza zmiana katalogu ich nie rusza).
     *
     * @param list<LineFact> $facts
     * @return \Illuminate\Support\Collection<int, LedgerEntry>
     */
    private function book(ShopOrderLine $line, ShopOrder $order, array $facts): \Illuminate\Support\Collection
    {
        return DB::transaction(function () use ($line, $order, $facts): \Illuminate\Support\Collection {
            // Partner w chwili zapisu (nie z początku synchronizacji): kod mógł zostać powiązany w międzyczasie.
            $partnerId = DiscountCode::query()->whereKey($order->discount_code_id)->value('partner_id');
            $paidMonth = LedgerEntry::monthOf($order->paid_at);
            [$month, $note] = self::openMonth($paidMonth);
            $products = CatalogProduct::query()->whereIn('id', array_map(static fn (LineFact $fact): int => $fact->productId, $facts))->get()->keyBy('id');

            return collect($facts)->map(static fn (LineFact $fact): LedgerEntry => LedgerEntry::query()->create(LedgerEntry::ratesOf($products->get($fact->productId)) + [
                'partner_id' => $partnerId,
                'discount_code_id' => $order->discount_code_id,
                'shop_order_line_id' => $line->getKey(),
                'product_id' => $fact->productId,
                'month' => $month,
                'points_tenths' => $fact->pointsTenths,
                'net_minor' => $fact->netMinor,
                'cashback_eligible_net_minor' => $fact->cashbackEligibleNetMinor,
                'd3_packages' => $fact->d3Packages,
                'reason' => LedgerEntry::REASON_ORDER,
                'note' => $note,
                'rate_month' => $paidMonth,
            ]));
        });
    }

    /** @param \Illuminate\Support\Collection<array-key, LedgerEntry> $booked */
    private function reverse(\Illuminate\Support\Collection $booked, string $month): int
    {
        [$month, $note] = self::openMonth($month);

        return DB::transaction(static function () use ($booked, $month, $note): int {
            foreach ($booked as $entry) {
                // Zwrot cofa po stawkach z naliczenia (także gdy katalog zmienił się w międzyczasie).
                LedgerEntry::query()->create($entry->rates() + [
                    'partner_id' => $entry->partner_id,
                    'discount_code_id' => $entry->discount_code_id,
                    'shop_order_line_id' => $entry->shop_order_line_id,
                    'product_id' => $entry->product_id,
                    'month' => $month,
                    'points_tenths' => -$entry->points_tenths,
                    'net_minor' => -$entry->net_minor,
                    'cashback_eligible_net_minor' => -$entry->cashback_eligible_net_minor,
                    'd3_packages' => -$entry->d3_packages,
                    'reason' => LedgerEntry::REASON_REVERSAL,
                    'note' => $note,
                    // Zwrot cofa po stawce, z którą zamówienie zostało naliczone.
                    'rate_month' => $entry->rateMonth(),
                ]);
            }

            return $booked->count();
        });
    }

    // Kod wyłączony przed złożeniem zamówienia, a jego konto zamknięte, wykluczone albo usunięte. Wyłączenie przy zmianie
    // kodu przez działające konto nie odbiera naliczeń: Partner dalej uczestniczy w programie.
    private function closedAccountAtPlacement(ShopOrder $order): bool
    {
        $code = DiscountCode::query()->with('partner')->find($order->discount_code_id);
        $deactivatedAt = $code?->deactivated_at;
        if ($code === null || $code->status !== DiscountCodeStatus::Wylaczony || $deactivatedAt === null || $order->placed_at->lessThan($deactivatedAt)) {
            return false;
        }
        $partner = $code->partner;

        return $partner === null || $partner->excluded || $partner->profile_status === \App\Modules\Partners\Domain\ProfileStatus::Zamkniety;
    }

    // Wpisy kodów powiązanych z Partnerem, które powstały bez Partnera (także w trakcie powiązania), dostają go teraz.
    private function assignLinkedPartners(): void
    {
        $linked = DiscountCode::query()->whereNotNull('partner_id')
            ->whereIn('id', LedgerEntry::query()->whereNull('partner_id')->whereNotNull('discount_code_id')->select('discount_code_id'))
            ->pluck('partner_id', 'id');
        foreach ($linked as $codeId => $partnerId) {
            self::assignToPartner((int) $codeId, (int) $partnerId);
        }
    }

    /**
     * Przypisuje Partnerowi wpisy kodu, które powstały bez Partnera. Wpisy z miesiąca już zamkniętego (nierozliczone, bo
     * kod nie miał wtedy konta) przechodzą do bieżącego miesiąca z dopiskiem; stawka zostaje z miesiąca opłacenia.
     */
    public static function assignToPartner(int $codeId, int $partnerId): int
    {
        $moved = 0;
        $entries = LedgerEntry::query()->where('discount_code_id', $codeId)->whereNull('partner_id')->get();
        foreach ($entries as $entry) {
            $update = ['partner_id' => $partnerId];
            if (\App\Modules\Programme\Domain\MonthClosing::isClosed($entry->month)) {
                // Korekta Biura zachowuje powód (widzi go Partner); dopisek o zamkniętym miesiącu idzie na koniec.
                $marker = "po zamknięciu {$entry->month}";
                $note = $entry->reason === LedgerEntry::REASON_CORRECTION && filled($entry->note)
                    ? mb_substr((string) $entry->note, 0, 500 - mb_strlen($marker) - 3) . " ({$marker})"
                    : $marker;
                $update += ['rate_month' => $entry->rateMonth(), 'month' => MonthClosings::currentMonth(), 'note' => $note];
            }
            $entry->forceFill($update)->save();
            $moved++;
        }

        return $moved;
    }

    private function reportUnknown(ShopOrderLine $line): void
    {
        $open = OfficeTask::query()->where('type', OfficeTaskType::NieznanaPozycja)->whereNull('done_at')
            ->where('payload->code', $line->reference)->exists();
        if ($open) {
            return;
        }
        $task = new OfficeTask(['type' => OfficeTaskType::NieznanaPozycja, 'payload' => ['code' => $line->reference]]);
        $task->save();
        $this->auditLog->record('system', 'programme.unknown_shop_item', $task, ['pozycja' => $line->reference]);
    }

    /**
     * Miesiąc już zamknięty nie przyjmuje wpisów: trafiają do bieżącego miesiąca z dopiskiem (plan etapu C, sekcja 4).
     *
     * @return array{0: string, 1: string|null}
     */
    private static function openMonth(string $month): array
    {
        if (! \App\Modules\Programme\Domain\MonthClosing::isClosed($month)) {
            return [$month, null];
        }
        $current = MonthClosings::currentMonth();

        return [$current, "po zamknięciu {$month}"];
    }

    private static function utc(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value)->utc();
    }
}
