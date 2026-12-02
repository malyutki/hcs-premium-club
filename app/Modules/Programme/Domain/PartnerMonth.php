<?php

declare(strict_types=1);

namespace App\Modules\Programme\Domain;

use Illuminate\Database\Eloquent\Model;

/**
 * Partner w danym miesiącu: obowiązujący poziom (z Miesiącem Ochronnym) i, po zamknięciu, wyniki oraz rozliczenie.
 *
 * @property int $id
 * @property int|null $partner_id
 * @property string $month
 * @property string $level
 * @property bool $protected
 * @property string $level_source
 * @property int|null $points_tenths
 * @property int|null $net_minor
 * @property int|null $d3_packages
 * @property int|null $place
 * @property int|null $commission_minor
 * @property int|null $cashback_minor
 */
final class PartnerMonth extends Model
{
    public const string SOURCE_CLOSING = 'zamkniecie';
    public const string SOURCE_OFFICE = 'biuro';

    protected $table = 'partner_months';

    protected $fillable = ['partner_id', 'month', 'level', 'protected', 'level_source', 'points_tenths', 'net_minor', 'd3_packages', 'place', 'commission_minor', 'cashback_minor', 'closed_at'];

    protected function casts(): array
    {
        return [
            'partner_id' => 'integer',
            'protected' => 'boolean',
            'points_tenths' => 'integer',
            'net_minor' => 'integer',
            'd3_packages' => 'integer',
            'place' => 'integer',
            'commission_minor' => 'integer',
            'cashback_minor' => 'integer',
            'closed_at' => 'immutable_datetime',
        ];
    }

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<\App\Modules\Partners\Domain\Partner, $this> */
    public function partner(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Modules\Partners\Domain\Partner::class);
    }

    public static function next(string $month): string
    {
        return \Carbon\CarbonImmutable::createFromFormat('!Y-m', $month)->addMonth()->format('Y-m');
    }

    public static function previous(string $month): string
    {
        return \Carbon\CarbonImmutable::createFromFormat('!Y-m', $month)->subMonth()->format('Y-m');
    }
}
