<?php

declare(strict_types=1);

namespace App\Modules\Programme\Application;

use App\Modules\Knowledge\Domain\CatalogProduct;
use App\Modules\Programme\Domain\CatalogBundle;
use App\Modules\Programme\Domain\CatalogBundleItem;
use App\Modules\SharedKernel\Application\AuditLog;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Import katalogu programu z pliku CSV spoza repozytorium (tabela punktów nie jest publiczna). Wiersze (separator ";"):
 *   produkt;slug;vat_bp;cena_minor;punkty_dziesiate;stawka_rp;stawka_as;stawka_ce;stawka_ea
 *   zestaw;slug-zestawu:wariant;slug-produktu;ilosc;gratis(0/1)
 * Wiersze zaczynające się od "#" są pomijane. Skład każdego zestawu z pliku zastępuje poprzedni.
 */
final class CatalogImport
{
    public function __construct(private readonly AuditLog $auditLog)
    {
    }

    /** @return array{products: int, bundles: int} */
    public function import(string $path): array
    {
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            throw new InvalidArgumentException("Nie można otworzyć pliku: {$path}");
        }
        $products = [];
        $bundles = [];
        $lineNumber = 0;
        while (($row = fgetcsv($handle, 0, ';', '"', '')) !== false) {
            $lineNumber++;
            if ($row === [null] || str_starts_with((string) ($row[0] ?? ''), '#')) {
                continue;
            }
            $row = array_map(static fn (?string $cell): string => trim((string) $cell), $row);
            match ($row[0]) {
                'produkt' => $products[] = self::product($row, $lineNumber),
                'zestaw' => $bundles[$row[1] ?? ''][] = self::bundleItem($row, $lineNumber),
                default => throw new InvalidArgumentException("Wiersz {$lineNumber}: nieznany rodzaj „{$row[0]}”."),
            };
        }
        fclose($handle);

        DB::transaction(function () use ($products, $bundles): void {
            $ids = CatalogProduct::query()->pluck('id', 'shop_slug');
            foreach ($products as $product) {
                if (! $ids->has($product['slug'])) {
                    throw new InvalidArgumentException("Produkt {$product['slug']} nie istnieje w katalogu HCDS.");
                }
                CatalogProduct::query()->whereKey($ids[$product['slug']])->update(array_diff_key($product, ['slug' => true]));
            }
            foreach ($bundles as $reference => $items) {
                $slugs = array_column($items, 'slug');
                if (count($slugs) !== count(array_unique($slugs))) {
                    throw new InvalidArgumentException("Zestaw {$reference}: ten sam produkt dwa razy; wpisz go raz z łączną ilością.");
                }
                $bundle = CatalogBundle::query()->firstOrCreate(['shop_reference' => $reference]);
                $bundle->items()->delete();
                foreach ($items as $position => $item) {
                    if (! $ids->has($item['slug'])) {
                        throw new InvalidArgumentException("Zestaw {$reference}: produkt {$item['slug']} nie istnieje w katalogu HCDS.");
                    }
                    CatalogBundleItem::query()->create([
                        'bundle_id' => $bundle->getKey(),
                        'product_id' => $ids[$item['slug']],
                        'quantity' => $item['quantity'],
                        'is_gift' => $item['gift'],
                        'position' => $position,
                    ]);
                }
            }
            // Bez wartości w dzienniku: tylko liczby wierszy (tabela punktów nie jest publiczna).
            $this->auditLog->record('system', 'programme.catalog_imported', null, ['produkty' => count($products), 'zestawy' => count($bundles)]);
        });

        return ['products' => count($products), 'bundles' => count($bundles)];
    }

    /**
     * @param list<string> $row
     * @return array{slug: string, vat_rate_bp: int, price_minor: int, points_tenths: int, rate_bp_registered: int, rate_bp_active: int, rate_bp_clinical: int, rate_bp_elite: int}
     */
    private static function product(array $row, int $line): array
    {
        if (count($row) < 9) {
            throw new InvalidArgumentException("Wiersz {$line}: produkt potrzebuje 9 pól.");
        }
        $numbers = array_map(static function (string $value) use ($line): int {
            if (preg_match('/^\d+$/', $value) !== 1) {
                throw new InvalidArgumentException("Wiersz {$line}: „{$value}” nie jest liczbą całkowitą.");
            }

            return (int) $value;
        }, array_slice($row, 2, 7));
        if ($numbers[0] > 10000 || max(array_slice($numbers, 3)) > 10000) {
            throw new InvalidArgumentException("Wiersz {$line}: stawka powyżej 100%.");
        }
        if ($numbers[1] === 0) {
            throw new InvalidArgumentException("Wiersz {$line}: cena katalogowa musi być większa od zera (dzieli cenę zestawu).");
        }

        return [
            'slug' => $row[1],
            'vat_rate_bp' => $numbers[0],
            'price_minor' => $numbers[1],
            'points_tenths' => $numbers[2],
            'rate_bp_registered' => $numbers[3],
            'rate_bp_active' => $numbers[4],
            'rate_bp_clinical' => $numbers[5],
            'rate_bp_elite' => $numbers[6],
        ];
    }

    /**
     * @param list<string> $row
     * @return array{slug: string, quantity: int, gift: bool}
     */
    private static function bundleItem(array $row, int $line): array
    {
        if (count($row) < 5 || preg_match('/^[a-z0-9-]+:(start|recommended|full)$/', $row[1]) !== 1 || preg_match('/^[1-9]\d*$/', $row[3]) !== 1 || ! in_array($row[4], ['0', '1'], true)) {
            throw new InvalidArgumentException("Wiersz {$line}: zestaw ma postać zestaw;slug:wariant;produkt;ilosc;0|1.");
        }

        return ['slug' => $row[2], 'quantity' => (int) $row[3], 'gift' => $row[4] === '1'];
    }
}
