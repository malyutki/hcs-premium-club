<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Console;

use App\Modules\Office\Application\CompareShopCodes;
use Illuminate\Console\Command;
use Throwable;

final class CompareShopCodesCommand extends Command
{
    protected $signature = 'hcds:kody-sklepu-porownaj';

    protected $description = 'Porównuje kody HCDS z kodami w sklepie PNB i zakłada zadania Biura dla różnic. W sklepie niczego nie zmienia.';

    public function handle(CompareShopCodes $compare): int
    {
        try {
            $problems = $compare->run();
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Porównanie nieudane: ' . $exception->getMessage());

            return self::FAILURE;
        }
        foreach ($problems as $code => $reason) {
            $this->warn("{$code}: {$reason}");
        }
        $this->info('Różnice: ' . count($problems) . '.');

        return self::SUCCESS;
    }
}
