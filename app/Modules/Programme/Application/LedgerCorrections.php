<?php

declare(strict_types=1);

namespace App\Modules\Programme\Application;

use App\Modules\Knowledge\Domain\CatalogProduct;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Programme\Domain\LedgerEntry;
use App\Modules\Programme\Domain\ShopOrder;
use App\Modules\SharedKernel\Application\AuditLog;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Korekta Biura przy zamówieniu (plik 02, rozdział 15: "korekty po zwrotach"): osobny wpis księgi z powodem, w bieżącym
 * miesiącu, ze stawką miesiąca opłacenia zamówienia. Wpisów się nie zmienia: błędną korektę cofa korekta przeciwna.
 */
final class LedgerCorrections
{
    public const int MAX_POINTS_TENTHS = 1000000;

    public const int MAX_NET_MINOR = 100000000;

    public function __construct(private readonly AuditLog $auditLog)
    {
    }

    /** @param string|null $token jednorazowy token formularza: ten sam token drugi raz zwraca zapisaną już korektę */
    public function add(ShopOrder $order, CatalogProduct $product, int $pointsTenths, int $netMinor, bool $cashbackEligible, string $reason, OfficeUser $by, ?string $ip = null, ?string $token = null): LedgerEntry
    {
        $token = is_string($token) && preg_match('/^[A-Za-z0-9-]{16,64}$/', $token) === 1 ? $token : null;
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 300) {
            throw new InvalidArgumentException('Wpisz powód korekty (najwyżej 300 znaków).');
        }
        if (($pointsTenths === 0 && $netMinor === 0) || abs($pointsTenths) > self::MAX_POINTS_TENTHS || abs($netMinor) > self::MAX_NET_MINOR) {
            throw new InvalidArgumentException('Korekta musi zmieniać punkty albo netto, w rozsądnym zakresie.');
        }

        return LedgerLock::run(fn (): LedgerEntry => DB::transaction(function () use ($order, $product, $pointsTenths, $netMinor, $cashbackEligible, $reason, $by, $ip, $token): LedgerEntry {
            if ($token !== null && ($done = LedgerEntry::query()->where('operation_token', $token)->first()) !== null) {
                return $done;
            }
            // Stan zamówienia pod blokadą księgi: synchronizacja mogła je w międzyczasie oznaczyć jako bez naliczeń.
            $order = ShopOrder::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            if ($order->getAttribute('accrual_skipped') !== null) {
                throw new InvalidArgumentException('To zamówienie jest zapisane bez naliczeń (konto zamknięte albo wykluczone).');
            }
            // Bieżący miesiąc jest zawsze otwarty (zamyka się tylko miesiąc, który się skończył).
            $entry = LedgerEntry::query()->create(LedgerEntry::ratesOf($product) + [
                'operation_token' => $token,
                'partner_id' => $order->partnerId(),
                'discount_code_id' => $order->discount_code_id,
                'shop_order_id' => $order->getKey(),
                'product_id' => $product->getKey(),
                'month' => MonthClosings::currentMonth(),
                'points_tenths' => $pointsTenths,
                'net_minor' => $netMinor,
                'cashback_eligible_net_minor' => $cashbackEligible ? $netMinor : 0,
                'd3_packages' => 0,
                'reason' => LedgerEntry::REASON_CORRECTION,
                'note' => $reason,
                'rate_month' => LedgerEntry::monthOf($order->paid_at),
                'created_by' => $by->getKey(),
            ]);
            // W dzienniku tylko odnośnik do wpisu: liczby i powód są w księdze (powód to wolny tekst Biura).
            $this->auditLog->record($by, 'programme.ledger_corrected', $order, [
                'zamowienie' => $order->shop_order_id,
                'wpis' => (int) $entry->getKey(),
            ], $ip);

            return $entry;
        }));
    }
}
