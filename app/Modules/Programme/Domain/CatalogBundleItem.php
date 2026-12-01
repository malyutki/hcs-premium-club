<?php

declare(strict_types=1);

namespace App\Modules\Programme\Domain;

use App\Modules\Knowledge\Domain\CatalogProduct;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $bundle_id
 * @property int $product_id
 * @property int $quantity
 * @property bool $is_gift
 * @property int $position
 */
final class CatalogBundleItem extends Model
{
    public $timestamps = false;

    protected $table = 'catalog_bundle_items';

    protected $fillable = ['bundle_id', 'product_id', 'quantity', 'is_gift', 'position'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'is_gift' => 'boolean', 'position' => 'integer', 'product_id' => 'integer'];
    }

    /** @return BelongsTo<CatalogProduct, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(CatalogProduct::class, 'product_id');
    }
}
