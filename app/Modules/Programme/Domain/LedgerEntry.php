<?php

declare(strict_types=1);

namespace App\Modules\Programme\Domain;

use Illuminate\Database\Eloquent\Model;

/**
 * Wpis księgi programu: fakty z jednej pozycji (albo korekta Biura) w jednym miesiącu. Wpisów się nie zmienia;
 * zwrot to osobny wpis ujemny. Wyjątek: przypisanie Partnera, gdy Biuro powiąże kod założony przed kontem.
 *
 * @property int $id
 * @property int|null $partner_id
 * @property int|null $discount_code_id
 * @property int|null $shop_order_line_id
 * @property int $product_id
 * @property string $month
 * @property int $points_tenths
 * @property int $net_minor
 * @property int $cashback_eligible_net_minor
 * @property int $d3_packages
 * @property string $reason
 */
final class LedgerEntry extends Model
{
    public const string REASON_ORDER = 'order';
    public const string REASON_REVERSAL = 'reversal';

    public const ?string UPDATED_AT = null;

    protected $table = 'partner_ledger';

    protected $fillable = [
        'partner_id', 'discount_code_id', 'shop_order_line_id', 'product_id', 'month', 'points_tenths', 'net_minor',
        'cashback_eligible_net_minor', 'd3_packages', 'reason', 'note', 'rate_month',
    ];

    protected function casts(): array
    {
        return [
            'partner_id' => 'integer',
            'points_tenths' => 'integer',
            'net_minor' => 'integer',
            'cashback_eligible_net_minor' => 'integer',
            'd3_packages' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    // Miesiąc, którego poziom wyznacza stawkę prowizji tego wpisu.
    public function rateMonth(): string
    {
        $rateMonth = $this->getAttribute('rate_month');

        return is_string($rateMonth) && $rateMonth !== '' ? $rateMonth : $this->month;
    }

    public static function monthOf(\DateTimeInterface $moment): string
    {
        return \Carbon\CarbonImmutable::instance($moment)->setTimezone('Europe/Warsaw')->format('Y-m');
    }
}
