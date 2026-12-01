<?php

declare(strict_types=1);

namespace App\Modules\Programme\Domain;

final readonly class BundleComponent
{
    public function __construct(public CatalogEntry $product, public int $quantity, public bool $isGift)
    {
    }
}
