<?php

declare(strict_types=1);

namespace App\Modules\Office\Application;

use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Partners\Domain\Partner;
use App\Modules\SharedKernel\Application\AuditLog;

// Wykluczenie, zamknięcie albo usunięcie konta (plan etapu B, 5.4; plik 02, wiersz 70): działający kod dostaje stan
// "wylaczony", a czekające propozycje stan "odrzucony" (otwarte zadania "załóż" są anulowane). Zadanie "wyłącz kod w sklepie"
// dostaje każdy kod, który jest albo może być w sklepie: działający (chyba że odhaczone już "wyłącz" z pary zmiany kodu)
// i propozycja z odhaczonym "załóż" (zmiana kodu w połowie). Żaden kod nie zostaje "aktywny".
// Wywoływać wewnątrz transakcji, z zablokowanym wierszem Partnera.
final class ShutDownPartnerCodes
{
    public function __construct(private readonly AuditLog $auditLog)
    {
    }

    /** @return list<string> kody, które przestały działać */
    public function handle(Partner $partner, OfficeUser $by, string $reason, ?string $ip): array
    {
        $now = now();
        $deactivated = [];

        $codes = DiscountCode::query()->where('partner_id', $partner->getKey())->orderBy('id')->lockForUpdate()->get();
        foreach ($codes as $code) {
            if ($code->status === DiscountCodeStatus::Aktywny) {
                $code->forceFill(['status' => DiscountCodeStatus::Wylaczony, 'deactivated_at' => $now])->save();
                $deactivated[] = $code->code;
                // Przy zmianie kodu stary kod mógł już zniknąć ze sklepu (odhaczone "wyłącz"): drugie zadanie nie jest potrzebne.
                if (! OfficeTask::removedFromShop($code)) {
                    $this->shopShutdownTask($code);
                }
                $this->auditLog->record($by, 'office.code_deactivated', $code, ['kod' => $code->code, 'powod' => $reason], $ip);

                continue;
            }

            if (in_array($code->status, [DiscountCodeStatus::Proponowany, DiscountCodeStatus::DoPoprawy], true)) {
                $inShop = OfficeTask::createdInShop($code);
                $code->forceFill(['status' => DiscountCodeStatus::Odrzucony])->save();
                $this->cancelSetup($code, $by);
                // Biuro założyło już nowy kod w sklepie, a zmiana nie skończyła się: kod trzeba z niego usunąć.
                if ($inShop) {
                    $deactivated[] = $code->code;
                    $this->shopShutdownTask($code);
                }
                $this->auditLog->record($by, 'office.code_withdrawn', $code, array_filter(['kod' => $code->code, 'powod' => $reason, 'w_sklepie' => $inShop]), $ip);
            }
        }

        return $deactivated;
    }

    // Jedno zadanie "wyłącz w sklepie" na kod: otwarte zadanie z prośby o zmianę kodu zostaje, tylko bez nowego kodu.
    private function shopShutdownTask(DiscountCode $code): void
    {
        $open = OfficeTask::openFor(OfficeTaskType::WylaczKodWSklepie, $code)->lockForUpdate()->first();
        if ($open !== null) {
            $open->forceFill(['payload' => ['code' => $code->code]])->save();
            // Automat czekał z nim na nowy kod: teraz już nie ma na co.
            if ($open->isAutomatic()) {
                $open->forceFill(['shop_mode' => OfficeTask::SHOP_AUTO, 'shop_error' => null, 'shop_next_attempt_at' => null])->save();
                OfficeTask::runShopTasksAfterCommit();
            }

            return;
        }

        OfficeTask::createForShop(OfficeTaskType::WylaczKodWSklepie, $code);
    }

    // Anuluje otwarte zadanie "załóż w sklepie" dla kodu (i powiązane "wyłącz stary kod" z prośby o zmianę).
    public static function cancelSetup(DiscountCode $code, OfficeUser $by): void
    {
        $open = OfficeTask::openFor(OfficeTaskType::ZalozKodWSklepie, $code)->lockForUpdate()->get();
        foreach ($open as $task) {
            $pairId = $task->payload['pair_task_id'] ?? null;
            self::cancel($task, $by);
            if (is_int($pairId)) {
                $pair = OfficeTask::query()->whereKey($pairId)->whereNull('done_at')->lockForUpdate()->first();
                // Zadanie "wyłącz stary kod" przejęte przez wyłączenie całego konta już nie czeka na nowy kod i zostaje.
                if ($pair !== null && ($pair->payload['replacement_code_id'] ?? null) === $code->getKey()) {
                    self::cancel($pair, $by);
                }
            }
        }
    }

    private static function cancel(OfficeTask $task, OfficeUser $by): void
    {
        $task->forceFill([
            'payload' => array_merge((array) $task->payload, ['cancelled' => true]),
            'done_at' => now(),
            'done_by' => $by->getKey(),
        ])->save();
    }
}
