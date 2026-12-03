@extends('office::layout', ['title' => $t['rozliczenia']['tytul']])

@php
    use App\Modules\Partners\Presentation\Support\PanelFormat;
    $r = $t['rozliczenia'];
    $date = static fn ($value): string => $value?->timezone('Europe/Warsaw')->format('d.m.Y') ?? '';
@endphp

@section('main')
    <div class="hc-panel-head">
        <h1 class="hc-h1">{{ $r['tytul'] }}</h1>
        <p class="hc-body">{{ $r['wstep'] }}</p>
    </div>

    @if ($month === null)
        <div class="hc-panel-notice"><p>{{ $r['brak'] }}</p></div>
    @else
        <div class="hc-card hc-panel-card">
            <form class="hc-office-filters" method="get" action="/biuro/rozliczenia">
                <div class="hc-field">
                    <label for="rozl-miesiac">{{ $r['miesiac'] }}</label>
                    <select id="rozl-miesiac" name="miesiac">
                        @foreach ($months as $option)
                            <option value="{{ $option }}" @selected($option === $month)>{{ \App\Modules\Programme\Application\ProgrammeMails::monthName($option) }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="hc-btn secondary" type="submit">{{ $r['pokaz'] }}</button>
            </form>
            <form class="hc-office-inline" method="post" action="/biuro/rozliczenia/eksport">
                @csrf
                <input type="hidden" name="miesiac" value="{{ $month }}">
                <button class="hc-btn secondary" type="submit">{{ strtr($r['eksport'], ['{miesiac}' => \App\Modules\Programme\Application\ProgrammeMails::monthName($month)]) }}</button>
                <p class="hc-small">{{ $r['eksport_podpowiedz'] }}</p>
            </form>
        </div>

        <p class="hc-small">{{ strtr($r['suma'], ['{prowizja}' => PanelFormat::money((int) $rows->sum('commission_minor')), '{cashback}' => PanelFormat::money((int) $rows->sum('cashback_minor'))]) }}</p>

        <div class="hc-office-scroll" role="region" aria-labelledby="rozliczenia-tabela" tabindex="0">
            <table class="hc-office-table">
                <caption class="sr-only" id="rozliczenia-tabela">{{ $r['tabela'] }}</caption>
                <thead><tr>@foreach ($r['kolumny'] as $column)<th scope="col">{{ $column }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($rows as $row)
                        @php
                            $partner = $row->partner;
                            $invoice = $row->getRelationValue('invoice');
                            $bag = 'faktura_' . ($invoice?->getKey() ?? 0);
                            $rowError = $errors->getBag($bag)->first('faktura');
                        @endphp
                        <tr @if ($invoice !== null) id="faktura-{{ $invoice->getKey() }}" @endif>
                            <th scope="row">
                                @if ($partner !== null)
                                    <a class="hc-link" href="/biuro/partnerzy/{{ $partner->getKey() }}">{{ $partner->identifier }}</a><br><span class="hc-small">{{ $partner->imie_nazwisko }}</span>
                                @else
                                    <span class="hc-small">{{ $t['zadania']['partner_usuniety'] }}</span>
                                @endif
                            </th>
                            <td>{{ $t['poziomy'][$row->level] ?? $row->level }}</td>
                            <td>{{ PanelFormat::points((int) $row->points_tenths) }}</td>
                            <td>{{ PanelFormat::money((int) $row->commission_minor) }}@if ((int) $row->carried_minor < 0)<br><span class="hc-small">{{ strtr($r['do_faktury'], ['{kwota}' => PanelFormat::money((int) $row->payable_minor)]) }}</span>@endif</td>
                            <td>{{ PanelFormat::money((int) $row->cashback_minor) }}</td>
                            <td>
                                @if ($invoice === null)
                                    <span class="hc-small">{{ (int) $row->payable_minor > 0 ? $r['bez_faktury'] : $r['nie_dotyczy'] }}</span>
                                @else
                                    <span class="hc-badge">{{ $r['stany'][$invoice->status] ?? $invoice->status }}</span>
                                    <p class="hc-small"><a class="hc-link" href="/biuro/rozliczenia/faktura/{{ $invoice->getKey() }}">{{ $r['faktura_pobierz'] }}</a> ({{ $date($invoice->uploaded_at) }})</p>
                                    @if ($invoice->amount_minor !== (int) $row->payable_minor)
                                        <p class="hc-small">{{ strtr($r['faktura_kwota'], ['{kwota}' => PanelFormat::money($invoice->amount_minor)]) }}</p>
                                    @endif
                                    @if ($rowError)
                                        <p class="hc-error" role="alert">@icon('circle-alert')<span>{{ $rowError }}</span></p>
                                    @endif
                                    @if ($invoice->status === 'wgrana')
                                        <form class="hc-office-inline" method="post" action="/biuro/rozliczenia/faktura/{{ $invoice->getKey() }}/przyjmij">
                                            @csrf
                                            <input type="hidden" name="wersja" value="{{ $invoice->revision() }}">
                                            <button class="hc-btn secondary" type="submit">{{ $r['przyjmij'] }}</button>
                                        </form>
                                        <details class="hc-panel-details" @if ($errors->getBag($bag)->has('uwaga')) open @endif>
                                            <summary>{{ $r['odeslij'] }}</summary>
                                            <form class="hc-form" method="post" action="/biuro/rozliczenia/faktura/{{ $invoice->getKey() }}/popraw" novalidate>
                                                @csrf
                                                <input type="hidden" name="wersja" value="{{ $invoice->revision() }}">
                                                @include('office::partials.field', ['bag' => $bag, 'id' => 'uwaga-' . $invoice->getKey(), 'name' => 'uwaga', 'label' => $r['odeslij_pole'], 'multiline' => true, 'attrs' => 'maxlength="500"'])
                                                <button class="hc-btn secondary" type="submit">{{ $r['odeslij'] }}</button>
                                            </form>
                                        </details>
                                    @elseif ($invoice->status === 'przyjeta')
                                        <form class="hc-office-inline" method="post" action="/biuro/rozliczenia/faktura/{{ $invoice->getKey() }}/oplacona">
                                            @csrf
                                            <button class="hc-btn secondary" type="submit">{{ $r['oznacz_oplacona'] }}</button>
                                        </form>
                                    @elseif ($invoice->status === 'do_poprawy' && filled($invoice->office_note))
                                        <p class="hc-small">{{ $invoice->office_note }}</p>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <h2 class="hc-subhead" id="cashback">{{ $r['cashback_tytul'] }}</h2>
    @forelse ($requests as $request)
        @php($cashbackBag = 'cashback_' . $request->getKey())
        <article class="hc-card hc-panel-card" id="cashback-{{ $request->getKey() }}">
            <div class="hc-panel-card-head">
                <h3 class="hc-h3">
                    @if ($request->partner !== null)
                        <a class="hc-link" href="/biuro/partnerzy/{{ $request->partner->getKey() }}">{{ $request->partner->identifier }}</a> {{ $request->partner->imie_nazwisko }}
                    @else
                        {{ $t['zadania']['partner_usuniety'] }}
                    @endif
                </h3>
                <span class="hc-badge">{{ $r['cashback_stany'][$request->status] ?? $request->status }}</span>
            </div>
            <p class="hc-small">{{ $date($request->created_at) }}. {{ strtr($r['cashback_wartosc'], ['{kwota}' => PanelFormat::money($request->value_minor)]) }}</p>
            <ul class="hc-office-list">
                @foreach ($request->items as $item)
                    <li>{{ $item['quantity'] }} × {{ $item['name'] }} ({{ PanelFormat::money((int) $item['price_minor']) }})</li>
                @endforeach
            </ul>
            @if ($request->status === 'odrzucona' && filled($request->office_note))
                <p class="hc-small">{{ $request->office_note }}</p>
            @endif
            @if ($errors->getBag($cashbackBag)->has('paczka'))
                <p class="hc-error" role="alert">@icon('circle-alert')<span>{{ $errors->getBag($cashbackBag)->first('paczka') }}</span></p>
            @endif
            @if ($request->status === 'zlozona')
                <details class="hc-panel-details" @if ($errors->getBag($cashbackBag)->has('powod')) open @endif>
                    <summary>{{ $r['cashback_odrzuc'] }}</summary>
                    <form class="hc-form" method="post" action="/biuro/rozliczenia/cashback/{{ $request->getKey() }}/odrzuc" novalidate>
                        @csrf
                        @include('office::partials.field', ['bag' => $cashbackBag, 'id' => 'cashback-powod-' . $request->getKey(), 'name' => 'powod', 'label' => $r['cashback_powod'], 'multiline' => true, 'attrs' => 'maxlength="500"'])
                        <button class="hc-btn secondary" type="submit">{{ $r['cashback_odrzuc'] }}</button>
                    </form>
                </details>
            @endif
        </article>
    @empty
        <p class="hc-small">{{ $r['cashback_pusto'] }}</p>
    @endforelse
@endsection
