<?php

declare(strict_types=1);

namespace App\Modules\Programme\Presentation\Console;

use App\Modules\Programme\Application\SyncShopOrders;
use Illuminate\Console\Command;
use Throwable;

final class SyncShopOrdersCommand extends Command
{
    protected $signature = 'hcds:zamowienia-synchronizuj';

    protected $description = 'Pobiera ze sklepu PNB zamówienia z kodami Partnerów i księguje punkty (plan etapu C, C5-C6).';

    public function handle(SyncShopOrders $sync): int
    {
        try {
            $result = $sync->run();
        } catch (Throwable $exception) {
            // Bez szczegółów odpowiedzi (nie zawiera danych klienta, ale nie ma po co ich logować); kursor zostaje bez zmian.
            report($exception);
            $this->error('Synchronizacja nieudana: ' . $exception->getMessage());

            return self::FAILURE;
        }
        $this->info("Zamówienia: {$result['orders']}, nowe wpisy księgi: {$result['entries']}.");

        return self::SUCCESS;
    }
}
