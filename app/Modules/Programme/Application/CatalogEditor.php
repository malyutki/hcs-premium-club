<?php

declare(strict_types=1);

namespace App\Modules\Programme\Application;

use App\Modules\Knowledge\Domain\CatalogProduct;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Programme\Domain\CatalogBundle;
use App\Modules\Programme\Domain\CatalogBundleItem;
use App\Modules\SharedKernel\Application\AuditLog;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Katalog programu w Biurze (plik 02, rozdział 5: "Biuro HCDS musi móc ją zmieniać"): produkty (VAT, cena, punkty,
 * stawki) i skład zestawów. Zmiana działa od następnego księgowania; zaksięgowane fakty pozycji się nie zmieniają.
 * W dzienniku tylko nazwy zmienionych pól (tabela punktów nie jest publiczna).
 */
final class CatalogEditor
{
    public const array PRODUCT_FIELDS = ['name', 'is_shot', 'active', 'vat_rate_bp', 'price_minor', 'points_tenths', 'rate_bp_registered', 'rate_bp_active', 'rate_bp_clinical', 'rate_bp_elite'];

    public const string SLUG_PATTERN = '/^[a-z0-9]+(-[a-z0-9]+)*$/';

    public const string BUNDLE_PATTERN = '/^[a-z0-9]+(-[a-z0-9]+)*:(start|recommended|full)$/';

    public function __construct(private readonly AuditLog $auditLog, private readonly ProgrammeCatalog $catalog)
    {
    }

    /** @param array<string, mixed> $data pola z PRODUCT_FIELDS (liczby w jednostkach: setne procentu, grosze, dziesiąte punktu) */
    public function saveProduct(?CatalogProduct $product, ?string $slug, array $data, OfficeUser $by, ?string $ip = null): CatalogProduct
    {
        return DB::transaction(function () use ($product, $slug, $data, $by, $ip): CatalogProduct {
            if ($product === null) {
                $slug = (string) $slug;
                if (preg_match(self::SLUG_PATTERN, $slug) !== 1 || CatalogProduct::query()->where('shop_slug', $slug)->exists()) {
                    throw new InvalidArgumentException('Slug: małe litery, cyfry i łączniki, jak w adresie produktu w sklepie; nie może się powtarzać.');
                }
                $product = new CatalogProduct();
                $product->forceFill(['shop_slug' => $slug, 'position' => (int) CatalogProduct::query()->max('position') + 1]);
            }
            $product->forceFill(array_intersect_key($data, array_flip(self::PRODUCT_FIELDS)));
            $created = ! $product->exists;
            $changed = array_keys($product->getDirty());
            $product->save();
            if ($created || $changed !== []) {
                $this->auditLog->record($by, $created ? 'programme.catalog_product_added' : 'programme.catalog_product_saved', $product, ['produkt' => $product->shop_slug, 'pola' => $changed], $ip);
            }
            $this->catalog->forget();

            return $product;
        });
    }

    /** @param list<array{product_id: int, quantity: int, gift: bool}> $items */
    public function saveBundle(string $reference, array $items, OfficeUser $by, ?string $ip = null): CatalogBundle
    {
        if (preg_match(self::BUNDLE_PATTERN, $reference) !== 1) {
            throw new InvalidArgumentException('Zestaw: slug-zestawu:start, :recommended albo :full, jak w pozycji zamówienia sklepu.');
        }
        if ($items === []) {
            throw new InvalidArgumentException('Zestaw musi mieć co najmniej jeden składnik.');
        }
        $ids = array_column($items, 'product_id');
        if (count($ids) !== count(array_unique($ids))) {
            throw new InvalidArgumentException('Ten sam produkt dwa razy: wpisz go raz z łączną ilością.');
        }
        if (array_filter($items, static fn (array $item): bool => ! $item['gift']) === []) {
            throw new InvalidArgumentException('Zestaw musi mieć co najmniej jeden płatny składnik (dzieli się między nie cenę zestawu).');
        }

        return DB::transaction(function () use ($reference, $items, $by, $ip): CatalogBundle {
            $bundle = CatalogBundle::query()->where('shop_reference', $reference)->lockForUpdate()->first();
            $created = $bundle === null;
            $bundle ??= CatalogBundle::query()->create(['shop_reference' => $reference]);
            $bundle->items()->delete();
            foreach ($items as $position => $item) {
                CatalogBundleItem::query()->create(['bundle_id' => $bundle->getKey(), 'product_id' => $item['product_id'], 'quantity' => $item['quantity'], 'is_gift' => $item['gift'], 'position' => $position]);
            }
            $this->auditLog->record($by, $created ? 'programme.catalog_bundle_added' : 'programme.catalog_bundle_saved', $bundle, ['zestaw' => $reference, 'skladniki' => count($items)], $ip);
            $this->catalog->forget();

            return $bundle;
        });
    }
}
