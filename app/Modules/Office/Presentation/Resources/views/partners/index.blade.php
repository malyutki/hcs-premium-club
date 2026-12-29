@extends('office::layout', ['title' => $t['partnerzy']['tytul']])

@php
    $l = $t['partnerzy'];
    $statuses = array_merge(['' => $l['filtr_wszyscy']], $t['stany'], [\App\Modules\Office\Presentation\Http\Controllers\PartnerController::FILTER_EXCLUDED => $l['filtr_wykluczeni']]);
@endphp

@section('main')
    <h1 class="hc-h1">{{ $l['tytul'] }}</h1>
    <p><a class="hc-btn primary" href="/biuro/partnerzy/nowy">{{ $t['nowy_partner']['dodaj'] }}</a></p>

    <div class="hc-card hc-panel-card">
        <form class="hc-office-filters" method="get" action="/biuro/partnerzy">
            <div class="hc-field">
                <label for="filtr-stan">{{ $l['filtr'] }}</label>
                <select id="filtr-stan" name="status">
                    @foreach ($statuses as $value => $label)
                        <option value="{{ $value }}" @selected(($status ?? '') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="hc-field">
                <label for="filtr-szukaj">{{ $l['szukaj'] }}</label>
                <input id="filtr-szukaj" name="szukaj" type="search" value="{{ $search }}" maxlength="100">
            </div>
            <button class="hc-btn secondary" type="submit">{{ $l['filtruj'] }}</button>
        </form>
        <form class="hc-office-inline" method="post" action="/biuro/partnerzy/eksport">
            @csrf
            <input type="hidden" name="status" value="{{ $status }}">
            <input type="hidden" name="szukaj" value="{{ $search }}">
            <button class="hc-btn secondary" type="submit">{{ $l['eksport'] }}</button>
            <p class="hc-small">{{ $l['eksport_podpowiedz'] }}</p>
        </form>
    </div>

    <p class="hc-small">{{ strtr($l['liczba'], ['{liczba}' => $partners->total()]) }}</p>

    @if ($partners->isEmpty())
        <div class="hc-panel-notice"><p>{{ $l['pusto'] }}</p></div>
    @else
        <div class="hc-office-scroll">
            <table class="hc-office-table">
                <thead>
                    <tr>
                        @foreach ($l['kolumny'] as $column)
                            <th scope="col">{{ $column }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($partners as $partner)
                        @php
                            $code = \App\Modules\Office\Presentation\Http\Controllers\PartnerController::currentCode($partner);
                            $utm = implode(' / ', array_filter([$partner->utm_source, $partner->utm_medium, $partner->utm_campaign, $partner->utm_content]));
                        @endphp
                        <tr>
                            <td><a class="hc-link" href="/biuro/partnerzy/{{ $partner->getKey() }}">{{ $partner->imie_nazwisko }}</a></td>
                            <td>{{ $partner->email }}</td>
                            <td>{{ $partner->identifier }}</td>
                            <td>
                                @if ($code !== null)
                                    <span class="hc-office-code">{{ $code->code }}</span> <span class="hc-small">({{ $t['stany_kodu'][$code->status->value] }})</span>
                                @endif
                            </td>
                            <td>
                                {{ $t['stany'][$partner->profile_status->value] }}
                                @if ($partner->excluded)
                                    <span class="hc-badge is-warning">{{ $t['profil']['wykluczony'] }}</span>
                                @endif
                            </td>
                            <td>{{ $t['poziomy'][$partner->level] ?? $partner->level }}</td>
                            <td>{{ \App\Modules\Partners\Presentation\Support\PanelFormat::points((int) ($points[$partner->getKey()] ?? 0)) }}</td>
                            <td>{{ $partner->created_at?->timezone('Europe/Warsaw')->format('d.m.Y') }}</td>
                            <td>{{ $utm }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @include('office::partials.pager', ['paginator' => $partners])
    @endif
@endsection
