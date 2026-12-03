<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Http\Controllers;

use App\Modules\Knowledge\Domain\CatalogProduct;
use App\Modules\Office\Domain\OfficeTask;
use App\Modules\Office\Domain\OfficeTaskType;
use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Office\Presentation\Support\OfficeNumber;
use App\Modules\Office\Presentation\Support\OfficeText;
use App\Modules\Partners\Domain\DiscountCode;
use App\Modules\Partners\Domain\DiscountCodeStatus;
use App\Modules\Programme\Application\LedgerCorrections;
use App\Modules\Programme\Application\MonthClosings;
use App\Modules\Programme\Application\SyncShopOrders;
use App\Modules\Programme\Domain\LedgerEntry;
use App\Modules\Programme\Domain\ShopOrder;
use App\Modules\SharedKernel\Application\AuditLog;
use App\Modules\SharedKernel\Application\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Throwable;

// Zamówienia ze sklepu (plik 02, rozdział 15): podgląd zamówień przypisanych do kodów, stan synchronizacji, korekty
// z powodem przy zamówieniu. Bez danych klientów (HCDS ich nie dostaje).
final class OrderController
{
    private const int PER_PAGE = 50;

    public function index(Request $request, Settings $settings): View
    {
        $month = self::month($request->query('miesiac'));
        $search = $request->query('szukaj');
        $search = is_string($search) && trim($search) !== '' ? mb_substr(trim($search), 0, 64) : null;
        $start = CarbonImmutable::createFromFormat('!Y-m', $month, MonthClosings::TIMEZONE);
        $orders = ShopOrder::query()
            ->with(['discountCode.partner', 'lines'])
            ->where('paid_at', '>=', $start->utc())
            ->where('paid_at', '<', $start->addMonth()->utc())
            ->when($search !== null, static function (Builder $query) use ($search): Builder {
                $upper = mb_strtoupper($search);
                $lower = mb_strtolower($search);

                return $query->where(static fn (Builder $inner): Builder => $inner
                    ->where('code', $upper)
                    // Numer zamówienia to uuid: na PostgreSQL LIKE wymaga tekstu, a fraza tylko ze znaków uuid (bez % i _).
                    ->when(preg_match('/^[0-9a-f-]{1,36}$/', $lower) === 1, static fn (Builder $id): Builder => $id->orWhereRaw('CAST(shop_order_id AS TEXT) LIKE ?', [$lower . '%']))
                    ->orWhereHas('discountCode.partner', static fn (Builder $partner): Builder => $partner->where('identifier', $upper)));
            })
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();
        $sums = LedgerEntry::query()
            ->join('shop_order_lines', 'shop_order_lines.id', '=', 'partner_ledger.shop_order_line_id')
            ->whereIn('shop_order_lines.shop_order_id', $orders->getCollection()->modelKeys())
            ->where('partner_ledger.reason', LedgerEntry::REASON_ORDER)
            ->groupBy('shop_order_lines.shop_order_id')
            ->selectRaw('shop_order_lines.shop_order_id AS order_id, SUM(partner_ledger.points_tenths) AS points, SUM(partner_ledger.net_minor) AS net')
            ->get()->keyBy('order_id');
        $cursor = $settings->get('zamowienia_kursor');

        return view('office::zamowienia.index', [
            'orders' => $orders,
            'sums' => $sums,
            'month' => $month,
            'search' => $search,
            'cursor' => is_string($cursor) && $cursor !== '' ? CarbonImmutable::parse($cursor)->setTimezone(MonthClosings::TIMEZONE) : null,
            'configured' => self::configured(),
            'unknown' => OfficeTask::query()->where('type', OfficeTaskType::NieznanaPozycja)->whereNull('done_at')->count(),
            'shopCodes' => DiscountCode::query()->where('status', DiscountCodeStatus::SklepBezKonta)->count(),
        ]);
    }

    public function show(ShopOrder $order): View
    {
        $order->load(['discountCode.partner', 'lines.ledgerEntries', 'corrections']);
        $productIds = $order->lines->flatMap->ledgerEntries->pluck('product_id')->merge($order->corrections->pluck('product_id'))->unique()->all();

        return view('office::zamowienia.show', [
            'order' => $order,
            'products' => CatalogProduct::query()->whereIn('id', $productIds)->get()->keyBy('id'),
            'catalog' => CatalogProduct::query()->orderBy('position')->orderBy('id')->get(),
            'authors' => OfficeUser::query()->whereIn('id', $order->corrections->pluck('created_by')->filter()->unique()->all())->pluck('name', 'id'),
        ]);
    }

    public function correct(Request $request, LedgerCorrections $corrections, ShopOrder $order): RedirectResponse
    {
        $back = '/biuro/zamowienia/' . $order->getKey() . '#korekta';
        $input = $request->only('produkt', 'punkty', 'netto', 'cashback', 'powod');
        $points = OfficeNumber::parse($input['punkty'] ?? '0', 1, true);
        $net = OfficeNumber::parse($input['netto'] ?? '0', 2, true);
        $validator = Validator::make($input, [
            'produkt' => ['required', 'integer', 'exists:catalog_products,id'],
            'punkty' => ['nullable', 'string', 'max:20'],
            'netto' => ['nullable', 'string', 'max:20'],
            'powod' => ['required', 'string', 'max:300'],
        ], ProfileController::messages());
        $validator->after(static function ($validator) use ($points, $net): void {
            if ($points === null) {
                $validator->errors()->add('punkty', OfficeText::get('zamowienia.blad_liczba'));
            }
            if ($net === null) {
                $validator->errors()->add('netto', OfficeText::get('zamowienia.blad_kwota'));
            }
            if ($points === 0 && $net === 0) {
                $validator->errors()->add('punkty', OfficeText::get('zamowienia.blad_zero'));
            }
        });
        if ($validator->fails()) {
            return redirect($back)->withErrors($validator, 'korekta')->withInput();
        }
        $user = $request->user('office');
        assert($user instanceof OfficeUser);
        try {
            $corrections->add($order, CatalogProduct::query()->findOrFail((int) $input['produkt']), (int) $points, (int) $net, $request->boolean('cashback'), (string) $input['powod'], $user, $request->ip(), is_string($request->input('token')) ? $request->input('token') : null);
        } catch (InvalidArgumentException $exception) {
            return redirect($back)->with('biuro_error', $exception->getMessage());
        }

        return redirect($back)->with('biuro_status', OfficeText::get('zamowienia.korekta_zapisana'));
    }

    // Synchronizacja na żądanie (np. przed zamknięciem albo po uzupełnieniu katalogu); harmonogram robi to co 15 minut.
    public function sync(Request $request, SyncShopOrders $sync, AuditLog $auditLog): RedirectResponse
    {
        if (! self::configured()) {
            return redirect('/biuro/zamowienia')->with('biuro_error', OfficeText::get('zamowienia.brak_api'));
        }
        $user = $request->user('office');
        assert($user instanceof OfficeUser);
        try {
            $result = $sync->run();
        } catch (Throwable $exception) {
            report($exception);

            return redirect('/biuro/zamowienia')->with('biuro_error', OfficeText::get('zamowienia.sync_blad'));
        }
        $auditLog->record($user, 'office.orders_synced', null, ['zamowienia' => $result['orders'], 'wpisy' => $result['entries']], $request->ip());

        return redirect('/biuro/zamowienia')->with('biuro_status', OfficeText::get('zamowienia.sync_ok', ['zamowienia' => $result['orders'], 'wpisy' => $result['entries']]));
    }

    private static function configured(): bool
    {
        return (string) config('hcds.shop_api_url') !== '' && (string) config('hcds.shop_api_token') !== '';
    }

    private static function month(mixed $value): string
    {
        return is_string($value) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) === 1 ? $value : MonthClosings::currentMonth();
    }
}
