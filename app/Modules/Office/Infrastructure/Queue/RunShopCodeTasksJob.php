<?php

declare(strict_types=1);

namespace App\Modules\Office\Infrastructure\Queue;

use App\Modules\Office\Application\RunShopCodeTasks;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

// Zaraz po zatwierdzeniu kodu albo zamknięciu konta: załatw otwarte zadania sklepu. Bez danych osoby i bez ponawiania:
// czego teraz się nie uda, dokończy harmonogram (hcds:kody-sklepu).
final class RunShopCodeTasksJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    // Poniżej retry_after kolejki (90 s): zabity proces zostawiłby blokadę przebiegu.
    public int $timeout = 75;

    // Z ostatnim zapytaniem do sklepu przebieg mieści się w $timeout.
    private const int SECONDS = 40;

    public function handle(RunShopCodeTasks $tasks): void
    {
        $tasks->run(self::SECONDS);
    }
}
