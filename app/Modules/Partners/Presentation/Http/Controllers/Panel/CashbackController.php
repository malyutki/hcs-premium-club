<?php

declare(strict_types=1);

namespace App\Modules\Partners\Presentation\Http\Controllers\Panel;

use App\Modules\Partners\Domain\Partner;
use App\Modules\Partners\Presentation\Support\PanelText;
use App\Modules\Programme\Application\Cashback;
use App\Modules\Programme\Application\MonthClosings;
use App\Modules\Programme\Domain\CashbackRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

// Cashback w Panelu (plik 02, rozdział 7): saldo do wykorzystania, wybór produktów i historia paczek.
final class CashbackController
{
    public function show(Request $request, Cashback $cashback): View
    {
        $partner = self::partner($request);

        return view('partners::cashback', [
            'partner' => $partner,
            'balance' => $cashback->balance($partner),
            'months' => $cashback->months($partner),
            'products' => Cashback::products(),
            'requests' => CashbackRequest::query()->where('partner_id', $partner->getKey())->orderByDesc('id')->limit(24)->get(),
            'level' => MonthClosings::levelIn((int) $partner->getKey(), MonthClosings::currentMonth())['level'],
            'billingMissing' => blank($partner->billing?->adres_wysylki),
        ]);
    }

    public function store(Request $request, Cashback $cashback): RedirectResponse
    {
        $partner = self::partner($request);
        if (blank($partner->billing?->adres_wysylki)) {
            return redirect('/panel/cashback')->with('panel_error', PanelText::get('cashback.brak_adresu'));
        }
        $quantities = $request->input('ilosc', []);
        try {
            $cashback->request($partner, is_array($quantities) ? $quantities : [], $request->ip(), is_string($request->input('token')) ? $request->input('token') : null);
        } catch (InvalidArgumentException $exception) {
            return redirect('/panel/cashback#wybor-tytul')->withErrors(['ilosc' => $exception->getMessage()], 'cashback')->withInput();
        }

        return redirect('/panel/cashback')->with('panel_status', PanelText::get('cashback.zamowiono'));
    }

    private static function partner(Request $request): Partner
    {
        $partner = $request->user('partner');
        assert($partner instanceof Partner);

        return $partner;
    }
}
