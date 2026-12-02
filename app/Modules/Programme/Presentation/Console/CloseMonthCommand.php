<?php

declare(strict_types=1);

namespace App\Modules\Programme\Presentation\Console;

use App\Modules\Programme\Application\MonthClosings;
use App\Modules\Programme\Application\SyncShopOrders;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Throwable;

final class CloseMonthCommand extends Command
{
    protected $signature = 'hcds:zamkniecie-miesiaca {miesiac? : Miesiąc RRRR-MM, domyślnie poprzedni} {--bez-synchronizacji : Bez uzgodnienia zamówień ze sklepem}';

    protected $description = 'Zamyka miesiąc: uzgodnienie zamówień ze sklepem, podgląd poziomów, a bez remisów na granicy zastosowanie (plan etapu C, 5a).';

    public function handle(MonthClosings $closings, SyncShopOrders $sync): int
    {
        $month = (string) ($this->argument('miesiac') ?? MonthClosings::previousMonth());
        // Przed pierwszym zamknięciem (w grudniu 2026 poprzedni miesiąc jest sprzed startu programu) nie ma czego zamykać
        // ani uzgadniać ze sklepem.
        $first = CarbonImmutable::parse((string) config('hcds.program_start'))->setTimezone(MonthClosings::TIMEZONE)->format('Y-m');
        if ($month < $first) {
            $this->info("Miesiąc {$month} jest sprzed startu programu ({$first}).");

            return self::SUCCESS;
        }
        if (\App\Modules\Programme\Domain\MonthClosing::isClosed($month)) {
            $this->info("Miesiąc {$month} jest już zamknięty.");

            return self::SUCCESS;
        }
        try {
            if (! $this->option('bez-synchronizacji') && (string) config('hcds.shop_api_url') !== '' && (string) config('hcds.shop_api_token') !== '') {
                // Pełne uzgodnienie miesiąca ze sklepem przed zamknięciem.
                $sync->run(null, CarbonImmutable::createFromFormat('!Y-m', $month, MonthClosings::TIMEZONE));
            }
            $closing = $closings->preview($month);
            if ($closing->isApplied()) {
                $this->info("Miesiąc {$month} jest już zamknięty.");

                return self::SUCCESS;
            }
            if ($closing->hasOpenTies()) {
                $this->warn("Miesiąc {$month}: remisy na granicy limitu czekają na decyzję w Biurze.");

                return self::SUCCESS;
            }
            $closings->apply($month);
            $this->info("Zamknięto miesiąc {$month}: uczestnicy " . count($closing->result) . '.');
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Zamknięcie nieudane: ' . $exception->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
