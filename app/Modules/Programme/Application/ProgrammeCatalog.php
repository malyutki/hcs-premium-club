<?php

declare(strict_types=1);

namespace App\Modules\Programme\Application;

use App\Modules\Knowledge\Domain\CatalogProduct;
use App\Modules\Programme\Domain\BundleComponent;
use App\Modules\Programme\Domain\CatalogBundle;
use App\Modules\Programme\Domain\CatalogBundleItem;
use App\Modules\Programme\Domain\CatalogEntry;

// Katalog do naliczania: produkt albo zestaw jest "znany" dopiero, gdy ma wszystkie dane z importu (VAT, cenę, punkty).
final class ProgrammeCatalog
{
    /** @var array<string, CatalogEntry>|null */
    private ?array $products = null;

    /** @var array<string, list<BundleComponent>|null> */
    private array $bundles = [];

    public function product(string $slug): ?CatalogEntry
    {
        return $this->products()[$slug] ?? null;
    }

    /** @return list<BundleComponent>|null */
    public function bundle(string $reference): ?array
    {
        if (array_key_exists($reference, $this->bundles)) {
            return $this->bundles[$reference];
        }

        return $this->bundles[$reference] = $this->loadBundle($reference);
    }

    /** @return list<BundleComponent>|null */
    private function loadBundle(string $reference): ?array
    {
        $bundle = CatalogBundle::query()->where('shop_reference', $reference)->with('items.product')->first();
        if ($bundle === null || $bundle->items->isEmpty()) {
            return null;
        }
        $components = [];
        foreach ($bundle->items as $item) {
            assert($item instanceof CatalogBundleItem);
            $entry = $item->product === null ? null : $this->product($item->product->shop_slug);
            if ($entry === null) {
                return null;
            }
            $components[] = new BundleComponent($entry, $item->quantity, $item->is_gift);
        }

        return $components;
    }

    public function forget(): void
    {
        $this->products = null;
        $this->bundles = [];
    }

    /** @return array<string, CatalogEntry> */
    private function products(): array
    {
        if ($this->products !== null) {
            return $this->products;
        }
        $this->products = [];
        foreach (CatalogProduct::query()->whereNotNull('vat_rate_bp')->whereNotNull('price_minor')->whereNotNull('points_tenths')->get() as $product) {
            $this->products[$product->shop_slug] = new CatalogEntry(
                $product->id,
                $product->shop_slug,
                $product->is_shot,
                (int) $product->getAttribute('vat_rate_bp'),
                (int) $product->getAttribute('price_minor'),
                (int) $product->getAttribute('points_tenths'),
            );
        }

        return $this->products;
    }
}
