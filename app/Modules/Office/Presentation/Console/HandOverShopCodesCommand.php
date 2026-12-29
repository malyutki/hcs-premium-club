<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Console;

use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use Illuminate\Console\Command;

final class HandOverShopCodesCommand extends Command
{
    protected $signature = 'hcds:kody-sklepu-przekaz';

    protected $description = 'Wypisuje polecenie dla sklepu PNB, które przekazuje HCDS działające kody założone tam ręcznie.';

    public function handle(): int
    {
        $pairs = DiscountCode::query()
            ->whereIn('status', [DiscountCodeStatus::Aktywny, DiscountCodeStatus::SklepBezKonta])
            ->whereNull('shop_managed_at')
            ->orderBy('code')
            ->get()
            ->map(static fn (DiscountCode $code): string => $code->code . '=' . $code->shop_reference);
        if ($pairs->isEmpty()) {
            $this->info('Wszystkie działające kody są już przekazane.');

            return self::SUCCESS;
        }
        $this->info('W sklepie, najpierw na sucho, potem z --apply:');
        $this->line('php artisan orders:partner-codes-adopt ' . $pairs->implode(' '));

        return self::SUCCESS;
    }
}
