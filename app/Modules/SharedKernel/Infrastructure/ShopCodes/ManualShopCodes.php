<?php

declare(strict_types=1);

namespace App\Modules\SharedKernel\Infrastructure\ShopCodes;

use App\Modules\SharedKernel\Application\Settings;
use App\Modules\SharedKernel\Domain\ShopCodes;

// Zastępcze T28 do czasu API sklepu: lista kodów wklejona przez Biuro w ustawieniach (shop_codes),
// z datą aktualizacji w shop_codes_updated_at.
final class ManualShopCodes implements ShopCodes
{
    public function __construct(private readonly Settings $settings)
    {
    }

    public function exists(string $code): bool
    {
        $needle = self::normalize($code);
        if ($needle === '') {
            return false;
        }

        foreach ($this->codes() as $shopCode) {
            if ($shopCode === $needle) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function codes(): array
    {
        $stored = $this->settings->get('shop_codes');
        // Lista zapisana jako tablica; tekst wklejony w całości dzielimy na znakach nowej linii, przecinkach, średnikach i spacjach.
        $items = is_string($stored) ? (preg_split('/[\s,;]+/u', $stored) ?: []) : (array) $stored;

        return array_values(array_filter(array_map(
            static fn (mixed $item): string => is_scalar($item) ? self::normalize((string) $item) : '',
            $items,
        ), static fn (string $item): bool => $item !== ''));
    }

    private static function normalize(string $code): string
    {
        return mb_strtoupper(trim($code));
    }
}
