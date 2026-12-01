<?php

declare(strict_types=1);

namespace App\Modules\Programme\Domain;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $shop_order_id
 * @property int $shop_line_id
 * @property string $kind
 * @property string $reference
 * @property int $quantity
 * @property int $gross_minor
 * @property int|null $discount_minor
 */
final class ShopOrderLine extends Model
{
    public $timestamps = false;

    protected $table = 'shop_order_lines';

    protected $fillable = ['shop_order_id', 'shop_line_id', 'kind', 'reference', 'quantity', 'gross_minor', 'discount_minor'];

    protected function casts(): array
    {
        return ['shop_line_id' => 'integer', 'quantity' => 'integer', 'gross_minor' => 'integer', 'discount_minor' => 'integer'];
    }

    /** @return \Illuminate\Database\Eloquent\Relations\HasMany<LedgerEntry, $this> */
    public function ledgerEntries(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(LedgerEntry::class, 'shop_order_line_id');
    }

    /** @return BelongsTo<ShopOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(ShopOrder::class, 'shop_order_id');
    }
}
