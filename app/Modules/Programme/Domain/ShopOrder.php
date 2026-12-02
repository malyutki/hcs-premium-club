<?php

declare(strict_types=1);

namespace App\Modules\Programme\Domain;

use App\Modules\Partners\Domain\DiscountCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Zamówienie ze sklepu PNB z kodem Partnera, bez danych klienta.
 *
 * @property int $id
 * @property string $shop_order_id
 * @property string $code
 * @property int|null $discount_code_id
 * @property \Carbon\CarbonImmutable $placed_at
 * @property \Carbon\CarbonImmutable $paid_at
 * @property \Carbon\CarbonImmutable|null $cancelled_at
 * @property \Carbon\CarbonImmutable|null $refunded_at
 */
final class ShopOrder extends Model
{
    protected $table = 'shop_orders';

    // Powód zapisu bez naliczeń: kod wyłączony przy zamknięciu albo wykluczeniu konta przed złożeniem zamówienia.
    public const string SKIPPED_ACCOUNT_CLOSED = 'konto_zamkniete';

    protected $fillable = ['shop_order_id', 'code', 'discount_code_id', 'placed_at', 'paid_at', 'cancelled_at', 'refunded_at', 'synced_at'];

    protected function casts(): array
    {
        return [
            'discount_code_id' => 'integer',
            'placed_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
            'refunded_at' => 'immutable_datetime',
            'synced_at' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<ShopOrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(ShopOrderLine::class)->orderBy('id');
    }

    /** @return BelongsTo<DiscountCode, $this> */
    public function discountCode(): BelongsTo
    {
        return $this->belongsTo(DiscountCode::class);
    }

    /** @return HasMany<LedgerEntry, $this> korekty Biura przy tym zamówieniu */
    public function corrections(): HasMany
    {
        return $this->hasMany(LedgerEntry::class, 'shop_order_id')->where('reason', LedgerEntry::REASON_CORRECTION)->orderBy('id');
    }

    // Partner kodu (null: kod sklepu bez konta albo konto usunięte).
    public function partnerId(): ?int
    {
        $id = DiscountCode::query()->whereKey($this->discount_code_id)->value('partner_id');

        return $id === null ? null : (int) $id;
    }

    // Pierwsze zdarzenie, które cofa zamówienie (anulowanie albo zwrot płatności).
    public function reversedAt(): ?\Carbon\CarbonImmutable
    {
        $events = array_filter([$this->cancelled_at, $this->refunded_at]);

        return $events === [] ? null : min($events);
    }
}
