{{-- Start: kod zniżkowy, identyfikator i dokumenty programu (plik 02, rozdział 8). Zmienne z dashboard.blade.php. --}}
@php
    $k = $t['kod'];
    $verified = $partner->hasVerifiedEmail();
    $pendingReason = $pendingCode?->office_reason;
    $badge = $activeCode !== null
        ? $k['stan']['aktywny']
        : ($pendingCode !== null ? ($pendingInSetup ? $k['stan']['zakladany'] : $k['stan'][$pendingCode->status->value]) : null);
@endphp
<div class="hc-panel-grid">
    <section class="hc-card hc-panel-code" id="moj-kod" aria-labelledby="kod-tytul">
        <div class="hc-panel-card-head">
            <h2 id="kod-tytul" class="hc-h3">{{ $k['tytul'] }}</h2>
            @if ($badge !== null)
                <span class="hc-badge">{{ $badge }}</span>
            @endif
        </div>

        @if ($activeCode !== null)
            <div class="hc-panel-code-row">
                <p class="hc-panel-value">{{ $activeCode->code }}</p>
                <div class="hc-panel-copy">
                    <button class="hc-btn secondary" type="button" data-copy="{{ $activeCode->code }}" data-copied="{{ $k['skopiowano'] }}">{{ $k['kopiuj'] }}</button>
                    <p class="hc-small" aria-live="polite" data-copy-status></p>
                </div>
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

        <section class="hc-card" aria-labelledby="dokumenty-tytul">
            <h2 id="dokumenty-tytul" class="hc-h3">{{ $t['dokumenty']['tytul'] }}</h2>
            <p class="hc-small">{{ $t['dokumenty']['karta_opis'] }}</p>
            <a class="hc-link" href="/panel/dokumenty">{{ $t['dokumenty']['karta_link'] }}</a>
        </section>
    </div>
</div>
