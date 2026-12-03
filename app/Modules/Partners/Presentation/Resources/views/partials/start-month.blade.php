{{-- Start: poziom, punkty, prowizja, prognoza i miejsce w jednym polu (plik 02, rozdział 8). Zmienne z dashboard.blade.php. --}}
<div class="hc-card hc-panel-month">
    <section class="hc-panel-stat" aria-labelledby="poziom-tytul">
        <h2 id="poziom-tytul" class="hc-h3">{{ $t['poziom']['tytul'] }}</h2>
        <p class="hc-panel-value is-text">{{ $t['poziom']['nazwy'][$earnings['level']] ?? $earnings['level'] }}</p>
        @if ($earnings['protected'])
            <p class="hc-small">{{ $t['poziom']['ochronny'] }}</p>
        @endif
        {{-- Drabinka czterech poziomów: ozdobna, bo obecny poziom podaje tekst powyżej. --}}
        <ol class="hc-panel-ladder" aria-hidden="true">
            @foreach ($t['poziom']['nazwy'] as $key => $name)
                <li @class(['is-current' => $key === $earnings['level']])>{{ $name }}</li>
            @endforeach
        </ol>
    </section>
    @include('partners::partials.earnings-cards', ['earnings' => $earnings, 'partner' => $partner])
    <section class="hc-panel-stat is-wide" aria-labelledby="prognoza-tytul">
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
    <section class="hc-panel-stat is-wide" aria-labelledby="miejsce-tytul">
        <h2 id="miejsce-tytul" class="hc-h3">{{ $t['miejsce']['tytul'] }}</h2>
        @if ($standing !== null)
            <p class="hc-panel-value">{{ $standing['place'] }}. <span class="hc-small">{{ strtr($t['miejsce']['tekst'], ['{liczba}' => $standing['count']]) }}</span></p>
        @else
            <p class="hc-small">{{ $t['miejsce']['brak'] }}</p>
        @endif
        <a class="hc-link" href="/panel/ranking">{{ $t['miejsce']['link'] }}</a>
    </section>
</div>
