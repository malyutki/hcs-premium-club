<?php

declare(strict_types=1);

namespace App\Modules\Programme\Application;

use App\Modules\Knowledge\Domain\CatalogProduct;
use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Programme\Domain\CashbackRequest;
use App\Modules\Programme\Domain\CommissionInvoice;
use App\Modules\Programme\Domain\PartnerMonth;
use App\Modules\SharedKernel\Application\AuditLog;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Cashback (plik 02, rozdział 7; plan etapu C, sekcja 7, do potwierdzenia przez Piotra): cashback miesiąca przybywa
 * do salda po przyjęciu faktury prowizyjnej za ten miesiąc (miesiąc bez prowizji do wypłaty: od razu), nie wygasa,
 * a ujemny cashback miesiąca (zwroty) zmniejsza saldo od razu. Partner wybiera produkty po cenie katalogowej brutto; paczka trafia do Biura jako zadanie.
 */
final class Cashback
{
    public const int MAX_QUANTITY = 30;

    public function __construct(private readonly AuditLog $auditLog)
    {
    }

    public function balance(Partner $partner): int
    {
        $reserved = (int) CashbackRequest::query()->where('partner_id', $partner->getKey())
            ->whereIn('status', [CashbackRequest::SUBMITTED, CashbackRequest::SENT])->sum('value_minor');

        return array_sum(array_column(array_filter($this->months($partner), static fn (array $m): bool => $m['credited']), 'cashback_minor')) - $reserved;
    }

    /**
     * Zamknięte miesiące z cashbackiem: kwota i czy jest już w saldzie.
     *
     * @return list<array{month: string, cashback_minor: int, credited: bool, invoice: string|null}>
     */
    public function months(Partner $partner): array
    {
        $invoices = CommissionInvoice::query()->where('partner_id', $partner->getKey())->pluck('status', 'month');
        $payables = CommissionInvoices::payables((int) $partner->getKey());
        $rows = [];
        foreach (PartnerMonth::query()->where('partner_id', $partner->getKey())->whereNotNull('closed_at')->where('cashback_minor', '!=', 0)->orderByDesc('month')->get() as $month) {
            $status = $invoices->get($month->month);
            $rows[] = [
                'month' => $month->month,
                'cashback_minor' => (int) $month->cashback_minor,
                // Bez kwoty do faktury (prowizja 0, ujemna albo zjedzona przez ujemne saldo) nie ma faktury, więc cashback
                // takiego miesiąca trafia do salda od razu.
                'credited' => $month->cashback_minor < 0 || ($payables[$month->month]['payable'] ?? 0) <= 0
                    || in_array($status, [CommissionInvoice::ACCEPTED, CommissionInvoice::PAID], true),
                'invoice' => is_string($status) ? $status : null,
            ];
        }

        return $rows;
    }

    /** @return \Illuminate\Support\Collection<int, CatalogProduct> produkty do wyboru: aktywne, z ceną katalogową */
    public static function products(): \Illuminate\Support\Collection
    {
        return CatalogProduct::query()->listed()->whereNotNull('price_minor')->where('price_minor', '>', 0)->get();
    }

    /** @param array<int|string, int|string|null> $quantities id produktu => liczba sztuk */
    public function request(Partner $partner, array $quantities, ?string $ip = null, ?string $token = null): CashbackRequest
    {
        $token = is_string($token) && preg_match('/^[A-Za-z0-9-]{16,64}$/', $token) === 1 ? $token : null;
        $products = self::products()->keyBy('id');
        $items = [];
        $value = 0;
        foreach ($quantities as $id => $quantity) {
            $quantity = (int) $quantity;
            if ($quantity === 0) {
                continue;
            }
            $product = $products->get((int) $id);
            if ($product === null || $quantity < 0 || $quantity > self::MAX_QUANTITY) {
                throw new InvalidArgumentException('Wybierz produkty z listy (najwyżej ' . self::MAX_QUANTITY . ' sztuk każdego).');
            }
            $price = (int) $product->getAttribute('price_minor');
            $items[] = ['product_id' => (int) $product->getKey(), 'name' => $product->name, 'quantity' => $quantity, 'price_minor' => $price];
            $value += $quantity * $price;
        }
        if ($items === []) {
            throw new InvalidArgumentException('Wybierz co najmniej jeden produkt.');
        }

        return DB::transaction(function () use ($partner, $items, $value, $ip, $token): CashbackRequest {
            // Blokada konta: dwa jednoczesne wnioski nie wydadzą tego samego salda.
            $locked = Partner::query()->whereKey($partner->getKey())->lockForUpdate()->firstOrFail();
            // Ten sam formularz wysłany ponownie (np. po zerwanym połączeniu): bez drugiej paczki.
            if ($token !== null && ($done = CashbackRequest::query()->where('operation_token', $token)->where('partner_id', $locked->getKey())->first()) !== null) {
                return $done;
            }
            if ($value > $this->balance($locked)) {
                throw new InvalidArgumentException('Wybrane produkty przekraczają saldo cashbacku.');
            }
            $request = CashbackRequest::query()->create(['partner_id' => $locked->getKey(), 'value_minor' => $value, 'items' => $items, 'status' => CashbackRequest::SUBMITTED, 'operation_token' => $token]);
            $task = new OfficeTask(['type' => OfficeTaskType::PaczkaCashback, 'payload' => ['code' => (string) $locked->identifier, 'cashback_request_id' => (int) $request->getKey()]]);
            $task->subject()->associate($locked);
            $task->save();
            $this->auditLog->record($locked, 'partner.cashback_requested', $request, ['wartosc_grosze' => $value, 'pozycje' => count($items)], $ip);

            return $request;
        });
    }

    // Odhaczenie zadania "paczka cashback" (CompleteOfficeTask): paczka wysłana. False: paczka już odrzucona.
    public static function markSent(OfficeTask $task, OfficeUser $by): bool
    {
        $request = CashbackRequest::query()->whereKey($task->payload['cashback_request_id'] ?? 0)->lockForUpdate()->first();
        if ($request === null || $request->status !== CashbackRequest::SUBMITTED) {
            return false;
        }
        $request->forceFill(['status' => CashbackRequest::SENT, 'decided_at' => now(), 'decided_by' => $by->getKey()])->save();

        return true;
    }

    // Odrzucenie przez Biuro: wartość wraca do salda, zadanie zostaje anulowane.
    public function reject(CashbackRequest $request, string $note, OfficeUser $by, ?string $ip = null): void
    {
        $note = trim($note);
        if ($note === '' || mb_strlen($note) > 500) {
            throw new InvalidArgumentException('Wpisz powód odrzucenia (najwyżej 500 znaków).');
        }
        DB::transaction(function () use ($request, $note, $by, $ip): void {
            // Najpierw zadanie, potem wniosek: ta sama kolejność co przy odhaczeniu zadania (bez zakleszczenia).
            $tasks = self::openTasks((int) $request->getKey());
            $locked = CashbackRequest::query()->whereKey($request->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== CashbackRequest::SUBMITTED) {
                throw new InvalidArgumentException('Ta paczka jest już wysłana albo odrzucona.');
            }
            self::close($locked, $tasks, $note, $by);
            // Bez treści powodu (wolny tekst Biura): jest przy wniosku.
            $this->auditLog->record($by, 'office.cashback_rejected', $locked, ['wartosc_grosze' => (int) $locked->value_minor], $ip);
        });
    }

    /**
     * Usunięcie danych Partnera (PersonData): złożone paczki nie zostaną wysłane (adres znika), zadania są anulowane.
     * Wywoływane w transakcji usunięcia, przed odpięciem osoby od wniosków.
     */
    public static function cancelForErasure(int $partnerId, OfficeUser $by): int
    {
        $count = 0;
        foreach (CashbackRequest::query()->where('partner_id', $partnerId)->where('status', CashbackRequest::SUBMITTED)->pluck('id') as $id) {
            $tasks = self::openTasks((int) $id);
            $locked = CashbackRequest::query()->whereKey($id)->lockForUpdate()->first();
            if ($locked !== null && $locked->status === CashbackRequest::SUBMITTED) {
                self::close($locked, $tasks, 'Konto usunięte na prośbę osoby.', $by);
                $count++;
            }
        }

        return $count;
    }

    /** @return \Illuminate\Support\Collection<int, OfficeTask> */
    private static function openTasks(int $requestId): \Illuminate\Support\Collection
    {
        return OfficeTask::query()->where('type', OfficeTaskType::PaczkaCashback)->whereNull('done_at')
            ->where('payload->cashback_request_id', $requestId)->orderBy('id')->lockForUpdate()->get();
    }

    /** @param \Illuminate\Support\Collection<int, OfficeTask> $tasks */
    private static function close(CashbackRequest $request, \Illuminate\Support\Collection $tasks, string $note, OfficeUser $by): void
    {
        $request->forceFill(['status' => CashbackRequest::REJECTED, 'office_note' => $note, 'decided_at' => now(), 'decided_by' => $by->getKey()])->save();
        foreach ($tasks as $task) {
            $task->forceFill(['done_at' => now(), 'done_by' => $by->getKey(), 'payload' => array_merge((array) $task->payload, ['cancelled' => true])])->save();
        }
    }
}
