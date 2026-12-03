@extends('office::layout', ['title' => $t['zamkniecie']['tytul']])

@php
    use App\Modules\Partners\Presentation\Support\PanelFormat;
    $zk = $t['zamkniecie'];
    $applied = $closing?->isApplied() ?? false;
    $openTies = $closing?->hasOpenTies() ?? false;
@endphp

@section('main')
    <div class="hc-panel-head">
        <h1 class="hc-h1">{{ $zk['tytul'] }}</h1>
        <p class="hc-body">{{ $zk['wstep'] }}</p>
    </div>

    <form class="hc-earnings-month" method="get" action="/biuro/zamkniecie">
        <label for="miesiac">{{ $zk['miesiac_pole'] }}</label>
        <input id="miesiac" name="miesiac" type="month" value="{{ $month }}">
        <button class="hc-btn secondary" type="submit">{{ $zk['pokaz'] }}</button>
    </form>

    @if ($error !== null)
        <p class="hc-panel-notice">{{ $error }}</p>
    @elseif ($closing !== null)
        <section class="hc-card hc-panel-card" aria-labelledby="zamkniecie-tytul">
            <div class="hc-panel-card-head">
                <h2 id="zamkniecie-tytul" class="hc-h3">{{ strtr($zk['miesiac'], ['{miesiac}' => $month]) }}</h2>
                <span class="hc-badge">{{ $applied ? strtr($zk['stan_zastosowane'], ['{data}' => $closing->applied_at?->timezone('Europe/Warsaw')->format('d.m.Y H:i')]) : $zk['stan_podglad'] }}</span>
            </div>

            @if ($closing->result === [])
                <p>{{ $zk['brak_uczestnikow'] }}</p>
            @else
                <div class="hc-office-scroll">
                    <table class="hc-office-table">
                        <thead>
                            <tr>
                                @foreach (['miejsce', 'partner', 'punkty', 'netto', 'd3', 'przed', 'po', 'powod'] as $column)
                                    <th scope="col">{{ $zk['kolumny'][$column] }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($closing->result as $row)
                                <tr>
                                    <td>{{ $row['place'] }}</td>
                                    <th scope="row"><a class="hc-link" href="/biuro/partnerzy/{{ $row['partner_id'] }}">{{ $row['identifier'] }}</a><br><span class="hc-small">{{ $names[$row['partner_id']] ?? '' }}</span></th>
                                    <td>{{ PanelFormat::points((int) $row['points_tenths']) }}</td>
                                    <td>{{ PanelFormat::money((int) $row['net_minor']) }}</td>
                                    <td>{{ $row['d3_packages'] }}</td>
                                    <td>{{ $zk['nazwy'][$row['level_before']] ?? $row['level_before'] }}@if ($row['protected_before'])<br><span class="hc-small">{{ $zk['ochronny'] }}</span>@endif</td>
                                    <td>
                                        @if (($row['office_level'] ?? null) !== null)
                                            {{-- Decyzja Biura na kolejny miesiąc wygrywa z wynikiem zamknięcia. --}}
                                            <strong>{{ $zk['nazwy'][$row['office_level']] ?? $row['office_level'] }}</strong><br><span class="hc-small">{{ strtr($zk['decyzja_biura'], ['{wynik}' => $zk['nazwy'][$row['level']] ?? $row['level']]) }}</span>
                                        @else
                                            <strong>{{ $zk['nazwy'][$row['level']] ?? $row['level'] }}</strong>@if ($row['protected'])<br><span class="hc-small">{{ $zk['ochronny'] }}</span>@endif
                                        @endif
                                    </td>
                                    <td class="hc-small">{{ $zk['powody'][$row['reason']] ?? $row['reason'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        @if ($closing->ties !== [])
            <section class="hc-card hc-panel-card" id="remisy" aria-labelledby="remisy-tytul">
                <h2 id="remisy-tytul" class="hc-h3">{{ $zk['remisy_tytul'] }}</h2>
                @foreach ($closing->ties as $index => $tie)
                    @php
                        $byId = collect($closing->result)->keyBy('partner_id');
                        $order = $closing->resolutions[$tie['key']] ?? null;
                    @endphp
                    <p>{{ strtr($zk['remis_opis'], ['{poziom}' => $zk['nazwy'][$tie['level']] ?? $tie['level'], '{miejsca}' => $tie['seats']]) }}</p>
                    @if ($tie['resolved'] && $order !== null)
                        <p class="hc-small">{{ strtr($zk['remis_rozstrzygniety'], ['{kolejnosc}' => implode(', ', array_map(static fn ($id) => $byId[$id]['identifier'] ?? $id, $order))]) }}</p>
                    @endif
                    @unless ($applied)
                        @php($tieFailed = $errors->getBag('remis')->any() && old('remis') === $tie['key'])
                        <form class="hc-form" method="post" action="/biuro/zamkniecie/{{ $month }}/remis" novalidate>
                            @csrf
                            <input type="hidden" name="remis" value="{{ $tie['key'] }}">
                            <fieldset>
                                <legend class="hc-small">{{ $zk['remis_legenda'] }}</legend>
                                @if ($tieFailed && $errors->getBag('remis')->has('remis'))
                                    <p class="hc-error" role="alert">@icon('circle-alert')<span>{{ $errors->getBag('remis')->first('remis') }}</span></p>
                                @endif
                                @foreach ($tie['partner_ids'] as $position => $partnerId)
                                    @include('office::partials.field', ['bag' => 'remis', 'errorKey' => 'kolejnosc.' . $partnerId, 'id' => 'remis-' . $index . '-' . $partnerId, 'name' => 'kolejnosc[' . $partnerId . ']', 'type' => 'number', 'label' => strtr($zk['remis_pozycja'], ['{partner}' => ($byId[$partnerId]['identifier'] ?? $partnerId) . ' ' . ($names[$partnerId] ?? '')]), 'value' => $tieFailed ? old('kolejnosc.' . $partnerId) : ($order !== null ? array_search($partnerId, $order, true) + 1 : $position + 1), 'attrs' => 'min="1" max="' . count($tie['partner_ids']) . '" inputmode="numeric"'])
                                @endforeach
                            </fieldset>
                            <button class="hc-btn secondary" type="submit">{{ $zk['remis_zapisz'] }}</button>
                        </form>
                    @endunless
                @endforeach
            </section>
        @endif

        @unless ($applied)
            <section class="hc-card hc-panel-card" id="zastosuj" aria-labelledby="zastosuj-tytul">
                <h2 id="zastosuj-tytul" class="hc-h3">{{ $zk['zastosuj_tytul'] }}</h2>
                <p class="hc-small">{{ $zk['zastosuj_opis'] }}</p>
                @if ($openTies)
                    <p class="hc-panel-notice">{{ $zk['czeka_na_remisy'] }}</p>
                @else
                    <form class="hc-form" method="post" action="/biuro/zamkniecie/{{ $month }}/zastosuj" novalidate>
                        @csrf
                        {{-- Wersja podglądu: jeśli wynik zmieni się przed kliknięciem, zastosowanie zostanie odrzucone. --}}
                        <input type="hidden" name="wersja" value="{{ \App\Modules\Programme\Application\MonthClosings::version($closing) }}">
                        @include('office::partials.check', ['bag' => 'zastosuj', 'id' => 'zastosuj-potwierdzenie', 'name' => 'potwierdzenie', 'label' => $zk['zastosuj_potwierdzenie']])
                        <button class="hc-btn primary" type="submit">{{ $zk['zastosuj'] }}</button>
                    </form>
                @endif
            </section>
        @endunless
    @endif

    @if ($history->isNotEmpty())
        <h2 class="hc-subhead">{{ $zk['historia'] }}</h2>
        <ul class="hc-office-list">
            @foreach ($history as $item)
                <li><a class="hc-link" href="/biuro/zamkniecie?miesiac={{ $item->month }}">{{ $item->month }}</a> <span class="hc-small">{{ $item->isApplied() ? strtr($zk['stan_zastosowane'], ['{data}' => $item->applied_at?->timezone('Europe/Warsaw')->format('d.m.Y H:i')]) : $zk['stan_podglad'] }}</span></li>
            @endforeach
        </ul>
    @endif
@endsection
