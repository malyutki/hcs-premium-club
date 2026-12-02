<?php

declare(strict_types=1);

namespace App\Modules\Programme\Presentation\Console;

use App\Modules\Programme\Application\ProgrammeMails;
use Illuminate\Console\Command;

final class WeeklyRankingCommand extends Command
{
    protected $signature = 'hcds:ranking-tygodniowy';

    protected $description = 'Wysyła e-mail z miejscem w rankingu (raz w tygodniu, w dniu z ustawień, gdy e-maile programu są włączone).';

    public function handle(ProgrammeMails $mails): int
    {
        if (! $mails->enabled()) {
            $this->info('E-maile programu są wyłączone w ustawieniach Biura.');

            return self::SUCCESS;
        }
        $this->info('Wysłano e-maile: ' . $mails->weeklyRanking() . '.');

        return self::SUCCESS;
    }
}
