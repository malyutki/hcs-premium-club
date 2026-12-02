<?php

declare(strict_types=1);

namespace App\Modules\Programme\Domain;

use Illuminate\Database\Eloquent\Model;

/**
 * Zamknięcie jednego miesiąca: podgląd wyniku (poziomy na kolejny miesiąc), remisy do decyzji i zastosowanie.
 *
 * @property int $id
 * @property string $month
 * @property string $status
 * @property array<int|string, mixed> $result
 * @property list<array{level: string, partner_ids: list<int>, seats: int, key: string, resolved: bool}> $ties
 * @property array<string, list<int>>|null $resolutions
 */
final class MonthClosing extends Model
{
    public const string STATUS_PREVIEW = 'podglad';
    public const string STATUS_APPLIED = 'zastosowane';

    protected $table = 'month_closings';

    protected $fillable = ['month', 'status', 'result', 'ties', 'resolutions', 'computed_at'];

    protected function casts(): array
    {
        return [
            'result' => 'array',
            'ties' => 'array',
            'resolutions' => 'array',
            'computed_at' => 'immutable_datetime',
            'applied_at' => 'immutable_datetime',
        ];
    }

    public function isApplied(): bool
    {
        return $this->status === self::STATUS_APPLIED;
    }

    public function hasOpenTies(): bool
    {
        foreach ($this->ties as $tie) {
            if (! ($tie['resolved'] ?? false)) {
                return true;
            }
        }

        return false;
    }

    public static function isClosed(string $month): bool
    {
        return self::query()->where('month', $month)->where('status', self::STATUS_APPLIED)->exists();
    }
}
