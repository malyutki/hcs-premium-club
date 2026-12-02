@extends('partners::layout', ['title' => $t['start']['tytul']])

@php
    $k = $t['kod'];
    $verified = $partner->hasVerifiedEmail();
    $pendingReason = $pendingCode?->office_reason;
    // Kod zatwierdzony przez Biuro i zakładany w sklepie: bez formularza poprawy.
    $badge = $activeCode !== null
        ? $k['stan']['aktywny']
        : ($pendingCode !== null ? ($pendingInSetup ? $k['stan']['zakladany'] : $k['stan'][$pendingCode->status->value]) : null);
    $levelZero = $partner->level === \App\Modules\Partners\Domain\Partner::LEVEL_REGISTERED;
@endphp

@section('main')
    <div class="hc-panel-head">
        <h1 class="hc-h1">{{ $t['start']['tytul'] }}</h1>
        <p class="hc-lead">{{ strtr($t['start']['powitanie'], ['{imie}' => $partner->imie_nazwisko]) }}</p>
    </div>

    @unless ($verified)
        <div class="hc-panel-notice">
            <p>{{ strtr($t['weryfikacja']['baner'], ['{email}' => $partner->email]) }}</p>
            <form method="post" action="/panel/weryfikacja/wyslij">
                @csrf
                <button class="hc-btn secondary" type="submit">{{ $t['weryfikacja']['wyslij'] }}</button>
            </form>
        </div>
    @endunless

    @if ($kit !== null && ! ($kit->payload['cancelled'] ?? false))
        <div class="hc-panel-notice">
            <p>{{ $kit->done_at !== null ? strtr($t['komplet']['wyslany'], ['{data}' => $kit->done_at->timezone('Europe/Warsaw')->format('d.m.Y')]) : $t['komplet']['czeka'] }}</p>
        </div>
    @endif

    @if ($activeCode !== null && $billingMissing)
        <div class="hc-panel-notice">
            <p>{{ $t['start']['rozliczenia_brak'] }}</p>
            <a class="hc-btn secondary" href="/panel/rozliczenia">{{ $t['start']['rozliczenia_link'] }}</a>
        </div>
    @endif

    <div class="hc-panel-grid">
        <section class="hc-card hc-panel-code" id="moj-kod" aria-labelledby="kod-tytul">
            <div class="hc-panel-card-head">
                <h2 id="kod-tytul" class="hc-h3">{{ $k['tytul'] }}</h2>
                @if ($badge !== null)
                    <span class="hc-badge">{{ $badge }}</span>
                @endif
            </div>

            @if ($activeCode !== null)
                <p class="hc-panel-value">{{ $activeCode->code }}</p>
                <div class="hc-panel-copy">
                    <button class="hc-btn secondary" type="button" data-copy="{{ $activeCode->code }}" data-copied="{{ $k['skopiowano'] }}">{{ $k['kopiuj'] }}</button>
                    <p class="hc-small" aria-live="polite" data-copy-status></p>
                </div>
                <div class="hc-panel-instruction">
                    <h3 class="hc-panel-mini">{{ $k['instrukcja_tytul'] }}</h3>
                    <p>{{ $k['instrukcja'] }}</p>
                </div>

                @if ($pendingCode !== null && $pendingInSetup)
                    <div class="hc-panel-change">
                        <div class="hc-panel-card-head">
                            <h3 class="hc-panel-mini">{{ $k['zmiana_tytul'] }}</h3>
                            <span class="hc-badge">{{ $k['stan']['zakladany'] }}</span>
                        </div>
                        <p>{{ strtr($k['zmiana_zakladana'], ['{kod}' => $pendingCode->code]) }}</p>
                    </div>
                @elseif ($pendingCode !== null)
                    <div class="hc-panel-change">
                        <h3 class="hc-panel-mini">{{ $k['zmiana_tytul'] }}</h3>
                        @if ($pendingCode->status->value === 'do_poprawy')
                            <p>{{ strtr($k['zmiana_do_poprawy'], ['{kod}' => $pendingCode->code]) }}</p>
                            @if (filled($pendingReason))
                                <p><strong>{{ $k['powod_biura'] }}</strong> {{ $pendingReason }}</p>
                            @endif
                        @else
                            <p>{{ strtr($k['zmiana_czeka'], ['{kod}' => $pendingCode->code]) }}</p>
                        @endif
                        @if ($verified)
                            @include('partners::partials.code-form', ['label' => $k['zmiana_pole'], 'button' => $k['popraw_przycisk'], 'value' => $pendingCode->code])
                        @endif
                    </div>
                @elseif ($verified)
                    <details class="hc-panel-details" @if ($errors->kod->any()) open @endif>
                        <summary>{{ $k['zmiana_tytul'] }}</summary>
                        <p>{{ $k['zmiana_wstep'] }}</p>
                        @include('partners::partials.code-form', ['label' => $k['zmiana_pole'], 'button' => $k['zmiana_przycisk']])
                    </details>
                @endif
            @elseif ($pendingCode !== null && $pendingInSetup)
                <p class="hc-panel-value">{{ $pendingCode->code }}</p>
                <p>{{ $k['zakladany'] }}</p>
            @elseif ($pendingCode !== null)
                <p class="hc-panel-value">{{ $pendingCode->code }}</p>
                @if ($pendingCode->status->value === 'do_poprawy')
                    <p>{{ $k['do_poprawy'] }}</p>
                    @if (filled($pendingReason))
                        <p><strong>{{ $k['powod_biura'] }}</strong> {{ $pendingReason }}</p>
                    @endif
                @else
                    <p>{{ $k['czeka'] }}</p>
                @endif
                @if ($verified)
                    <div class="hc-panel-change">
                        <h3 class="hc-panel-mini">{{ $k['popraw'] }}</h3>
                        @include('partners::partials.code-form', ['label' => $k['pole'], 'button' => $k['popraw_przycisk'], 'value' => $pendingCode->code, 'primary' => $pendingCode->status->value === 'do_poprawy'])
                    </div>
                @else
                    <p class="hc-small">{{ $k['wymaga_weryfikacji'] }}</p>
                @endif
            @else
                <p>{{ $k['brak'] }}</p>
                @if ($verified)
                    <div class="hc-panel-change">
                        <h3 class="hc-panel-mini">{{ $k['formularz_tytul'] }}</h3>
                        <p>{{ $k['formularz_wstep'] }}</p>
                        @include('partners::partials.code-form', ['label' => $k['pole'], 'button' => $k['przycisk'], 'primary' => true])
                    </div>
                @else
                    <p class="hc-small">{{ $k['wymaga_weryfikacji'] }}</p>
                @endif
            @endif
        </section>

        <div class="hc-panel-side">
            <section class="hc-card" aria-labelledby="identyfikator-tytul">
                <h2 id="identyfikator-tytul" class="hc-h3">{{ $t['identyfikator']['tytul'] }}</h2>
                @if (filled($partner->identifier))
                    <p class="hc-panel-value">{{ $partner->identifier }}</p>
                    <p class="hc-small">{{ $t['identyfikator']['dopisek'] }}</p>
                @else
                    <p class="hc-small">{{ $t['identyfikator']['brak'] }}</p>
                @endif
            </section>

            <section class="hc-card" aria-labelledby="poziom-tytul">
                <h2 id="poziom-tytul" class="hc-h3">{{ $t['poziom']['tytul'] }}</h2>
                <p class="hc-panel-value is-text">{{ $t['poziom']['nazwy'][$earnings['level']] ?? $earnings['level'] }}</p>
                @if ($earnings['protected'])
                    <p class="hc-small">{{ $t['poziom']['ochronny'] }}</p>
                @endif
            </section>

            <section class="hc-card" aria-labelledby="dokumenty-tytul">
                <h2 id="dokumenty-tytul" class="hc-h3">{{ $t['dokumenty']['tytul'] }}</h2>
                <p class="hc-small">{{ $t['dokumenty']['karta_opis'] }}</p>
                <a class="hc-link" href="/panel/dokumenty">{{ $t['dokumenty']['karta_link'] }}</a>
            </section>
        </div>
    </div>

    <div class="hc-earnings-grid">
        @include('partners::partials.earnings-cards', ['earnings' => $earnings, 'partner' => $partner])
        <section class="hc-card hc-panel-card hc-earnings-card" aria-labelledby="prognoza-tytul">
            <h2 id="prognoza-tytul" class="hc-h3">{{ $t['prognoza']['tytul'] }}</h2>
            @if ($standing !== null)
                <p class="hc-small">{{ $t['prognoza']['tekst'] }}</p>
                <p class="hc-panel-value is-text">{{ $t['poziom']['nazwy'][$standing['forecast_level']] ?? $standing['forecast_level'] }}</p>
                @if ($standing['forecast_protected'])
                    <p class="hc-small">{{ $t['prognoza']['ochronny'] }}</p>
                @endif
                <p class="hc-small">{{ $t['prognoza']['uwaga'] }}</p>
            @else
                <p class="hc-small">{{ $t['prognoza']['brak'] }}</p>
            @endif
        </section>
        <section class="hc-card hc-panel-card hc-earnings-card" aria-labelledby="miejsce-tytul">
            <h2 id="miejsce-tytul" class="hc-h3">{{ $t['miejsce']['tytul'] }}</h2>
            @if ($standing !== null)
                <p class="hc-panel-value">{{ $standing['place'] }}. <span class="hc-small">{{ strtr($t['miejsce']['tekst'], ['{liczba}' => $standing['count']]) }}</span></p>
            @else
                <p class="hc-small">{{ $t['miejsce']['brak'] }}</p>
            @endif
            <a class="hc-link" href="/panel/ranking">{{ $t['miejsce']['link'] }}</a>
        </section>
    </div>

    <h2 class="hc-subhead">{{ $t['start']['wkrotce'] }}</h2>
    <ul class="hc-panel-soon">
        @foreach ($t['karty'] as $key => $card)
            <li class="hc-card hc-soon" data-card="{{ $key }}">
                <h3 class="hc-h3">{{ $card['tytul'] }}</h3>
                <p class="hc-small">{{ $card['opis'] }}</p>
                @isset($card['href'])
                    <a class="hc-link" href="{{ $card['href'] }}">{{ $card['link'] }}</a>
                @else
                    <span class="hc-badge">{{ $t['start']['w_przygotowaniu'] }}</span>
                @endisset
                @if (($card['od_poziomu_1'] ?? false) && $levelZero)
                    <p class="hc-small">{{ $t['start']['od_poziomu_1'] }}</p>
                @endif
            </li>
        @endforeach
    </ul>
@endsection
