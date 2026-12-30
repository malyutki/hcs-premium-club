<?php

declare(strict_types=1);

namespace App\Modules\Programme\Presentation\Console;

use App\Modules\Partners\Domain\Partner;
use App\Modules\Programme\Application\ShopCodesWithoutAccount;
use Illuminate\Console\Command;
use InvalidArgumentException;

final class ShopCodeCommand extends Command
{
    protected $signature = 'hcds:kod-sklepu {kod : Kod założony w sklepie PNB} {--partner= : Identyfikator Partnera (np. PC_003), żeby powiązać kod z kontem}';

    protected $description = 'Rejestruje kod założony w sklepie przed kontem HCDS albo wiąże go z kontem Partnera.';

    public function handle(ShopCodesWithoutAccount $codes): int
    {
        $code = (string) $this->argument('kod');
        $identifier = $this->option('partner');
        try {
            if (is_string($identifier) && $identifier !== '') {
                $partner = Partner::query()->where('identifier', mb_strtoupper($identifier))->first();
                if ($partner === null) {
                    throw new InvalidArgumentException("Nie ma Partnera {$identifier}.");
                }
                $codes->link($code, $partner, 'system');
                $this->info("Kod {$code} działa teraz na koncie {$partner->identifier}.");
            } else {
                $codes->register($code, 'system');
                $this->info("Zarejestrowano kod sklepu {$code} (bez konta). Zamówienia z tym kodem będą się synchronizować.");
            }
        } catch (InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
