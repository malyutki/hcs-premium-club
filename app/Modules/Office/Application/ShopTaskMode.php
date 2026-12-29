<?php

declare(strict_types=1);

namespace App\Modules\Office\Application;

use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\SharedKernel\Application\AuditLog;
use Illuminate\Support\Facades\DB;

// Wyjścia Biura, żeby żadne zadanie sklepu nie utknęło: "Załatwiam ręcznie" i "Spróbuj ponownie".
// Przy zmianie kodu przełączają oba zadania: starego kodu nie da się wyłączyć ręcznie, gdy nowy dalej zakłada automat.
final class ShopTaskMode
{
    public function __construct(private readonly AuditLog $auditLog)
    {
    }

    public function manual(OfficeTask $task, OfficeUser $by, ?string $ip): bool
    {
        return $this->change($task, OfficeTask::SHOP_MANUAL, 'office.shop_task_manual', $by, $ip);
    }

    public function retry(OfficeTask $task, OfficeUser $by, ?string $ip): bool
    {
        return OfficeTask::shopAutomationEnabled() && $this->change($task, OfficeTask::SHOP_AUTO, 'office.shop_task_retried', $by, $ip);
    }

    private function change(OfficeTask $task, string $mode, string $action, OfficeUser $by, ?string $ip): bool
    {
        return DB::transaction(function () use ($task, $mode, $action, $by, $ip): bool {
            $locked = OfficeTask::lockWithCodes($task);
            if ($locked->isDone() || ! $locked->type->isShopCode()) {
                return false;
            }
            $pairId = $locked->payload['pair_task_id'] ?? null;
            $pair = is_int($pairId) ? OfficeTask::query()->whereKey($pairId)->whereNull('done_at')->lockForUpdate()->first() : null;
            foreach (array_filter([$locked, $pair]) as $changed) {
                $changed->forceFill([
                    'shop_mode' => $mode,
                    'shop_next_attempt_at' => null,
                    // Powód odmowy zostaje przy pracy ręcznej, żeby Biuro wiedziało, co sprawdzić.
                    'shop_error' => $mode === OfficeTask::SHOP_AUTO || $changed->willRetry() ? null : $changed->shop_error,
                ])->save();
            }
            $this->auditLog->record($by, $action, $locked, array_filter(['kod' => $locked->payload['code'] ?? null]), $ip);
            if ($mode === OfficeTask::SHOP_AUTO) {
                OfficeTask::runShopTasksAfterCommit();
            }

            return true;
        });
    }
}
