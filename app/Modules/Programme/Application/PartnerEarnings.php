<?php

declare(strict_types=1);

namespace App\Modules\Programme\Application;

use App\Modules\Knowledge\Domain\CatalogProduct;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Programme\Domain\LedgerEntry;
use App\Modules\Programme\Domain\Money;
use Carbon\CarbonImmutable;

/**
 * Zarobki Partnera w Panelu (plik 02, rozdziały 7-8; mail z 01.12): punkty, netto i prowizja z księgi.
 * Prowizja jest wstępna: stawka produktu dla bieżącego poziomu Partnera. Ostateczną ustala zamknięcie miesiąca
 * (plan etapu C, sekcja 5a), które może zmienić poziom miesiąca.
 */
final class PartnerEarnings
{
    public const string TIMEZONE = 'Europe/Warsaw';

    // Progi poziomów z pliku 02, rozdział 6 (wyniki z jednego miesiąca): punkty w dziesiątych, netto w groszach.
    public const array THRESHOLDS = [
        'active_specialist' => ['points' => 1000, 'net' => 0],
        'clinical_expert' => ['points' => 4000, 'net' => 350000],
        'elite_authority' => ['points' => 10000, 'net' => 1000000],
    ];

    public const array LEVELS = ['registered_partner', 'active_specialist', 'clinical_expert', 'elite_authority'];

    private const array RATE_COLUMNS = [
        'registered_partner' => 'rate_bp_registered',
        'active_specialist' => 'rate_bp_active',
        'clinical_expert' => 'rate_bp_clinical',
        'elite_authority' => 'rate_bp_elite',
    ];

    public static function currentMonth(?CarbonImmutable $now = null): string
    {
        return ($now ?? CarbonImmutable::now())->setTimezone(self::TIMEZONE)->format('Y-m');
    }

    /** @return array{points_tenths: int, net_minor: int, commission_minor: int, cashback_minor: int|null, year_points_tenths: int, next: array{level: string, points_tenths: int, net_minor: int}|null, level: string, protected: bool, closed: bool} */
    public function summary(Partner $partner, string $month): array
    {
        $rows = $this->rows($partner, $month);
        $year = substr($month, 0, 4);
        $yearPoints = (int) LedgerEntry::query()->where('partner_id', $partner->getKey())
            ->where('month', '>=', $year . '-01')->where('month', '<=', $month)->sum('points_tenths');
        $points = array_sum(array_column($rows, 'points_tenths'));
        $net = array_sum(array_column($rows, 'net_minor'));
        $level = MonthClosings::levelIn((int) $partner->getKey(), $month);
        // Zamknięty miesiąc z rozliczeniem Partnera: kwoty zapisane przy zamknięciu (do faktury), nie liczone na nowo.
        $settled = \App\Modules\Programme\Domain\PartnerMonth::query()->where('partner_id', $partner->getKey())
            ->where('month', $month)->whereNotNull('closed_at')->first();

        return [
            'points_tenths' => $points,
            'net_minor' => $net,
            'commission_minor' => $settled !== null ? (int) $settled->commission_minor : array_sum(array_column($rows, 'commission_minor')),
            'cashback_minor' => $settled?->cashback_minor,
            'year_points_tenths' => $yearPoints,
            'next' => self::nextLevel($level['level'], $points, $net),
            // Poziom obowiązujący w tym miesiącu (stawki prowizji) i czy miesiąc jest już zamknięty (prowizja ostateczna).
            'level' => $level['level'],
            'protected' => $level['protected'],
            'closed' => $settled !== null,
        ];
    }

    /**
     * Zamówienia miesiąca: każde zamówienie z pozycjami (produkty i składniki zestawów), zwroty osobno.
     *
     * @return list<array{date: CarbonImmutable, reversal: bool, correction: bool, note: string|null, lines: list<array{product: string, quantity: int|null, bundle: string|null, points_tenths: int, net_minor: int, commission_minor: int}>, points_tenths: int, net_minor: int, commission_minor: int}>
     */
    public function orders(Partner $partner, string $month): array
    {
        $groups = [];
        foreach ($this->rows($partner, $month) as $row) {
            // Każda korekta Biura osobno (z powodem); zamówienie i jego zwrot jako dwie grupy.
            $key = $row['reason'] === LedgerEntry::REASON_CORRECTION ? 'k' . $row['entry_id'] : $row['order_id'] . '|' . $row['reason'];
            $groups[$key] ??= [
                'date' => $row['date'],
                'reversal' => $row['reason'] === LedgerEntry::REASON_REVERSAL,
                'correction' => $row['reason'] === LedgerEntry::REASON_CORRECTION,
                'note' => $row['note'],
                'lines' => [],
                'points_tenths' => 0,
                'net_minor' => 0,
                'commission_minor' => 0,
            ];
            $groups[$key]['lines'][] = ['product' => $row['product'], 'quantity' => $row['quantity'], 'bundle' => $row['bundle'], 'points_tenths' => $row['points_tenths'], 'net_minor' => $row['net_minor'], 'commission_minor' => $row['commission_minor']];
            $groups[$key]['points_tenths'] += $row['points_tenths'];
            $groups[$key]['net_minor'] += $row['net_minor'];
            $groups[$key]['commission_minor'] += $row['commission_minor'];
        }
        $orders = array_values($groups);
        usort($orders, static fn (array $a, array $b): int => [$b['date'], $b['reversal']] <=> [$a['date'], $a['reversal']]);

        return $orders;
    }

    /**
     * Brakujące punkty i netto do najbliższego wyższego poziomu, którego próg w tym miesiącu nie jest jeszcze spełniony;
     * null, gdy wszystkie wyższe progi są spełnione (o miejscach w limitach 25 i 5 decyduje zamknięcie miesiąca).
     *
     * @return array{level: string, points_tenths: int, net_minor: int}|null
     */
    public static function nextLevel(string $level, int $points, int $net): ?array
    {
        $index = array_search($level, self::LEVELS, true);
        foreach (array_slice(self::LEVELS, ($index === false ? 0 : $index) + 1) as $next) {
            $threshold = self::THRESHOLDS[$next];
            $missingPoints = max(0, $threshold['points'] - $points);
            // Poziom bez progu netto (Active Specialist) nie wymaga netto, także przy ujemnym netto miesiąca po zwrotach.
            $missingNet = $threshold['net'] > 0 ? max(0, $threshold['net'] - $net) : 0;
            if ($missingPoints > 0 || $missingNet > 0) {
                return ['level' => $next, 'points_tenths' => $missingPoints, 'net_minor' => $missingNet];
            }
        }

        return null;
    }

    /** @return list<array{entry_id: int, order_id: int|null, reason: string, note: string|null, date: CarbonImmutable, bundle: string|null, quantity: int|null, product: string, points_tenths: int, net_minor: int, commission_minor: int}> */
    private function rows(Partner $partner, string $month): array
    {
        // Stawka według poziomu w miesiącu opłacenia zamówienia (rate_month wpisu) i stawek zapisanych na wpisie
        // w chwili naliczenia, jak w zamknięciu miesiąca.
        // Korekty Biura nie mają pozycji zamówienia: zamówienie (jeśli jest) z partner_ledger.shop_order_id.
        $levels = [];
        $entries = LedgerEntry::query()
            ->where('partner_id', $partner->getKey())
            ->where('month', $month)
            ->where(static fn ($query) => $query->whereNotNull('shop_order_line_id')->orWhere('reason', LedgerEntry::REASON_CORRECTION))
            ->leftJoin('shop_order_lines', 'shop_order_lines.id', '=', 'partner_ledger.shop_order_line_id')
            ->leftJoin('shop_orders', static fn ($join) => $join->on('shop_orders.id', '=', 'shop_order_lines.shop_order_id')->orOn('shop_orders.id', '=', 'partner_ledger.shop_order_id'))
            ->orderBy('partner_ledger.id')
            ->get([
                'partner_ledger.*',
                'shop_order_lines.kind as line_kind',
                'shop_order_lines.reference as line_reference',
                'shop_order_lines.quantity as line_quantity',
                'shop_orders.id as order_id',
                'shop_orders.paid_at as order_paid_at',
                'shop_orders.cancelled_at as order_cancelled_at',
                'shop_orders.refunded_at as order_refunded_at',
            ]);
        $products = CatalogProduct::query()->whereIn('id', $entries->pluck('product_id')->unique()->all())->get()->keyBy('id');

        $rows = [];
        foreach ($entries as $entry) {
            $product = $products->get($entry->product_id);
            $rateMonth = $entry->rateMonth();
            $levels[$rateMonth] ??= MonthClosings::levelIn((int) $partner->getKey(), $rateMonth)['level'];
            $rate = $entry->rateBp($levels[$rateMonth], $product);
            $correction = $entry->reason === LedgerEntry::REASON_CORRECTION;
            $reversal = $entry->reason === LedgerEntry::REASON_REVERSAL;
            $events = array_filter([$entry->getAttribute('order_cancelled_at'), $entry->getAttribute('order_refunded_at')]);
            $date = $correction
                ? CarbonImmutable::instance($entry->created_at)
                : CarbonImmutable::parse($reversal && $events !== [] ? min($events) : $entry->getAttribute('order_paid_at'));
            $orderId = $entry->getAttribute('order_id');
            $rows[] = [
                'entry_id' => (int) $entry->id,
                'order_id' => $orderId === null ? null : (int) $orderId,
                'reason' => $entry->reason,
                'note' => $correction ? (string) $entry->getAttribute('note') : null,
                'date' => $date->setTimezone(self::TIMEZONE),
                'bundle' => $entry->getAttribute('line_kind') === 'bundle' ? (string) $entry->getAttribute('line_reference') : null,
                // Sztuki pozycji: produktu albo zestawów (składnika zestawu nie liczymy osobno); korekta bez sztuk.
                'quantity' => $correction ? null : (int) $entry->getAttribute('line_quantity'),
                'product' => $product?->name ?? '?',
                'points_tenths' => $entry->points_tenths,
                'net_minor' => $entry->net_minor,
                'commission_minor' => Money::percentOf($entry->net_minor, $rate),
            ];
        }

        return $rows;
    }
}
