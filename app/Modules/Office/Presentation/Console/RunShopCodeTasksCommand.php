<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Console;

use App\Modules\Office\Application\RunShopCodeTasks;
use App\Modules\Office\Domain\OfficeTask;
use Illuminate\Console\Command;

final class RunShopCodeTasksCommand extends Command
{
    protected $signature = 'hcds:kody-sklepu';

    protected $description = 'Zakłada i wyłącza kody Partnerów w sklepie PNB: otwarte zadania Biura prowadzone przez automat.';

    public function handle(RunShopCodeTasks $tasks): int
    {
        if (! OfficeTask::shopAutomationEnabled()) {
            $this->warn('Automat kodów jest wyłączony (HCDS_SHOP_CODES_AUTO).');

            return self::SUCCESS;
        }
        $this->info('Zadania wysłane do sklepu: ' . $tasks->run() . '.');

        return self::SUCCESS;
    }
}
