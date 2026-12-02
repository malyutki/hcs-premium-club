<?php

declare(strict_types=1);

namespace App\Modules\Programme\Application;

use Illuminate\Support\Facades\Cache;

// Jedna blokada dla zapisów księgi i zamykania miesiąca (przegląd iteracji 3): zamknięcie nie miesza się
// z księgowaniem zamówień z synchronizacji ani z przypisaniem kodu do Partnera.
final class LedgerLock
{
    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public static function run(callable $callback): mixed
    {
        return Cache::lock('hcds-programme-ledger', 600)->block(120, $callback);
    }
}
