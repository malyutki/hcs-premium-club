<?php

declare(strict_types=1);

namespace App\Modules\SharedKernel\Domain;

// Kody założone w sklepie PRO-NOO-BIOTICS: lista wklejana przez Biuro (ManualShopCodes). Zapas na czas, gdy sklep
// nie jest podłączony albo nie odpowiada; na żywo pyta go ShopCodesClient.
interface ShopCodes
{
    // Bez względu na wielkość liter.
    public function exists(string $code): bool;
}
