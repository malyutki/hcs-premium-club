<?php

declare(strict_types=1);

namespace App\Modules\Partners\Domain;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

final class DiscountCode extends Model
{
    protected $table = 'discount_codes';

    protected $fillable = [
        'code',
        'kind',
        'status',
    ];

    // Tajny identyfikator dla sklepu nie wychodzi przypadkiem w eksporcie ani w odpowiedzi JSON.
    protected $hidden = ['shop_reference'];

    protected static function booted(): void
    {
        self::creating(static function (self $code): void {
            $code->shop_reference ??= (string) Str::uuid();
        });
    }

    protected function casts(): array
    {
        return [
            'kind' => DiscountCodeKind::class,
            'status' => DiscountCodeStatus::class,
            'shop_confirmed_at' => 'immutable_datetime',
            'approved_at' => 'immutable_datetime',
            'deactivated_at' => 'immutable_datetime',
            'shop_managed_at' => 'immutable_datetime',
        ];
    }

    // Kody zapisujemy wielkimi literami, więc unikalny indeks działa bez względu na wpis.
    protected function code(): Attribute
    {
        return Attribute::make(set: static fn (?string $value): ?string => $value === null ? null : mb_strtoupper(trim($value)));
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }
}
