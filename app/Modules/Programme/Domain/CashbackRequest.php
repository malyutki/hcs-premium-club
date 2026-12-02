<?php

declare(strict_types=1);

namespace App\Modules\Programme\Domain;

use App\Modules\Partners\Domain\Partner;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Paczka cashback (plik 02, rozdział 7): produkty wybrane przez Partnera za saldo cashbacku. Biuro wysyła albo odrzuca
 * (odrzucona paczka oddaje wartość do salda).
 *
 * @property int $id
 * @property int|null $partner_id
 * @property int $value_minor
 * @property list<array{product_id: int, name: string, quantity: int, price_minor: int}> $items
 * @property string $status
 * @property string|null $office_note
 * @property \Carbon\CarbonImmutable|null $decided_at
 * @property \Carbon\CarbonImmutable $created_at
 */
final class CashbackRequest extends Model
{
    public const string SUBMITTED = 'zlozona';
    public const string SENT = 'wyslana';
    public const string REJECTED = 'odrzucona';

    protected $table = 'cashback_requests';

    protected $fillable = ['partner_id', 'value_minor', 'items', 'status', 'operation_token'];

    protected function casts(): array
    {
        return [
            'partner_id' => 'integer',
            'value_minor' => 'integer',
            'items' => 'array',
            'decided_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Partner, $this> */
    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }
}
