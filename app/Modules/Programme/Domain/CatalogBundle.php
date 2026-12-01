<?php

declare(strict_types=1);

namespace App\Modules\Programme\Domain;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Wariant zestawu ze sklepu PNB ("slug:start|recommended|full") i jego skład.
 *
 * @property int $id
 * @property string $shop_reference
 */
final class CatalogBundle extends Model
{
    protected $table = 'catalog_bundles';

    protected $fillable = ['shop_reference'];

    /** @return HasMany<CatalogBundleItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(CatalogBundleItem::class, 'bundle_id')->orderBy('position');
    }
}
