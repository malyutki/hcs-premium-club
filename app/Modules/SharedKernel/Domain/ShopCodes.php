<?php

declare(strict_types=1);

namespace App\Modules\SharedKernel\Domain;

// Kody założone w sklepie PRO-NOO-BIOTICS. Dziś lista wklejana przez Biuro (ManualShopCodes),
// później adapter API sklepu z repozytorium pronoobiotics.
interface ShopCodes
{
    // Bez względu na wielkość liter.
    public function exists(string $code): bool;
}
