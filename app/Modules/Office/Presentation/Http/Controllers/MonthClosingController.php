<?php

declare(strict_types=1);

namespace App\Modules\Office\Presentation\Http\Controllers;

use App\Modules\Office\Domain\OfficeUser;
use App\Modules\Office\Presentation\Support\OfficeText;
use App\Modules\Partners\Domain\Partner;
use App\Modules\Programme\Application\MonthClosings;
use App\Modules\Programme\Domain\Level;
use App\Modules\Programme\Domain\LevelChange;
use App\Modules\Programme\Domain\MonthClosing;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

// Zamknięcie miesiąca w Biurze (plik 02, rozdział 15): podgląd wyniku, remisy do decyzji, zastosowanie
// i ręczna zmiana poziomu z obowiązkowym powodem. Każde działanie w dzienniku.
final class MonthClosingController
{
    public function index(Request $request, MonthClosings $closings): View
    {
        $first = \Carbon\CarbonImmutable::parse((string) config('hcds.program_start'))->setTimezone(MonthClosings::TIMEZONE)->format('Y-m');
        $query = $request->query('miesiac');
        $month = is_string($query) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $query) === 1 ? $query : max(MonthClosings::previousMonth(), $first);
        $closing = MonthClosing::query()->where('month', $month)->first();
        $error = null;
        if ($month >= MonthClosings::currentMonth()) {
            // Miesiąc, który trwa (np. pierwszy miesiąc programu): bez podglądu, tylko informacja.
            $closing = null;
            $error = OfficeText::get('zamkniecie.trwa', ['miesiac' => $month]);
        } elseif ($closing === null || ! $closing->isApplied()) {
            try {
                $closing = $closings->preview($month);
            } catch (InvalidArgumentException $exception) {
                $error = $exception->getMessage();
            }
        }
        $names = Partner::query()->whereIn('id', array_column($closing?->result ?? [], 'partner_id'))->pluck('imie_nazwisko', 'id');

        return view('office::zamkniecie', [
            'month' => $month,
            'closing' => $closing,
            'error' => $error,
            'names' => $names,
            'history' => MonthClosing::query()->orderByDesc('month')->limit(24)->get(),
        ]);
    }

    public function resolve(Request $request, MonthClosings $closings, string $month): RedirectResponse
    {
        $validator = Validator::make($request->only('remis', 'kolejnosc'), [
            'remis' => ['required', 'string', 'max:2000'],
            'kolejnosc' => ['required', 'array', 'min:2'],
            'kolejnosc.*' => ['required', 'integer', 'min:1', 'max:999'],
        ], array_merge(ProfileController::messages(), ['integer' => OfficeText::get('bledy.liczba'), 'min' => OfficeText::get('bledy.liczba')]));
        if ($validator->fails()) {
            return redirect('/biuro/zamkniecie?miesiac=' . $month . '#remisy')->withErrors($validator, 'remis')->withInput();
        }
        $data = $validator->validated();
        // Formularz podaje pozycję (1 = najwyżej) dla każdej osoby w remisie.
        $positions = array_map('intval', (array) $data['kolejnosc']);
        if (count(array_unique($positions)) !== count($positions)) {
            return redirect('/biuro/zamkniecie?miesiac=' . $month . '#remisy')->withErrors(['remis' => OfficeText::get('zamkniecie.remis_blad')], 'remis')->withInput();
        }
        asort($positions);
        try {
            $closings->resolveTie($month, (string) $data['remis'], array_map('intval', array_keys($positions)), self::user($request), $request->ip());
        } catch (InvalidArgumentException $exception) {
            return redirect('/biuro/zamkniecie?miesiac=' . $month)->with('biuro_error', $exception->getMessage());
        }

        return redirect('/biuro/zamkniecie?miesiac=' . $month)->with('biuro_status', OfficeText::get('zamkniecie.remis_zapisany'));
    }

    public function apply(Request $request, MonthClosings $closings, string $month): RedirectResponse
    {
        if ($request->input('potwierdzenie') !== '1') {
            return redirect('/biuro/zamkniecie?miesiac=' . $month . '#zastosuj')->withErrors(['potwierdzenie' => OfficeText::get('bledy.potwierdzenie')], 'zastosuj');
        }
        try {
            // Zastosowany zostaje tylko ten wynik, który Biuro widziało (wersja podglądu z formularza).
            $closings->apply($month, self::user($request), $request->ip(), null, (string) $request->input('wersja', ''));
        } catch (InvalidArgumentException $exception) {
            return redirect('/biuro/zamkniecie?miesiac=' . $month)->with('biuro_error', $exception->getMessage());
        }

        return redirect('/biuro/zamkniecie?miesiac=' . $month)->with('biuro_status', OfficeText::get('zamkniecie.zastosowano', ['miesiac' => $month]));
    }

    public function changeLevel(Request $request, MonthClosings $closings, Partner $partner): RedirectResponse
    {
        $back = '/biuro/partnerzy/' . $partner->getKey() . '#poziom';
        $validator = Validator::make($request->only('miesiac', 'poziom', 'powod'), [
            'miesiac' => ['required', 'in:' . MonthClosings::currentMonth() . ',' . \App\Modules\Programme\Domain\PartnerMonth::next(MonthClosings::currentMonth())],
            'poziom' => ['required', 'in:' . implode(',', Level::ORDER)],
            'powod' => ['required', 'string', 'max:500'],
        ], ProfileController::messages());
        if ($validator->fails()) {
            return redirect($back)->withErrors($validator, 'poziom')->withInput();
        }
        $data = $validator->validated();
        $closings->changeLevel($partner, (string) $data['miesiac'], (string) $data['poziom'], (string) $data['powod'], self::user($request), $request->ip());

        return redirect($back)->with('biuro_status', OfficeText::get('zamkniecie.poziom_zmieniony'));
    }

    /** @return \Illuminate\Support\Collection<int, LevelChange> */
    public static function historyOf(Partner $partner): \Illuminate\Support\Collection
    {
        return LevelChange::query()->where('partner_id', $partner->getKey())->orderByDesc('id')->limit(36)->get();
    }

    private static function user(Request $request): OfficeUser
    {
        $user = $request->user('office');
        assert($user instanceof OfficeUser);

        return $user;
    }
}
