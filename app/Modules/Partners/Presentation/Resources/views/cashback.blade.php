@extends('partners::layout', ['title' => $t['cashback']['tytul']])

@php
    use App\Modules\Partners\Presentation\Support\PanelFormat;
    $c = $t['cashback'];
    $monthName = static fn (string $m): string => $t['zarobki']['miesiace'][substr($m, 5, 2)] . ' ' . substr($m, 0, 4);
    $error = $errors->getBag('cashback')->first('ilosc');
@endphp

@section('main')
    <div class="hc-panel-head">
        <h1 class="hc-h1">{{ $c['tytul'] }}</h1>
        <p class="hc-lead">{{ $c['wstep'] }}</p>
    </div>

    <div class="hc-card hc-panel-month is-two">
        <section class="hc-panel-stat" aria-labelledby="saldo-tytul">
            <h2 id="saldo-tytul" class="hc-h3">{{ $c['saldo_tytul'] }}</h2>
            <p class="hc-panel-value">{{ PanelFormat::money($balance) }}</p>
            <p class="hc-small">{{ $c['stawki'] }}</p>
            <p class="hc-small">{{ $c['wysylka'] }}</p>
        </section>
        <section class="hc-panel-stat" aria-labelledby="miesiace-tytul">
            <h2 id="miesiace-tytul" class="hc-h3">{{ $c['miesiace_tytul'] }}</h2>
            @if ($months === [])
                <p class="hc-small">{{ $c['brak_salda'] }}</p>
            @else
                <ul class="hc-panel-rows">
                    @foreach ($months as $item)
                        <li><span>{{ $monthName($item['month']) }}:</span> <strong>{{ PanelFormat::money($item['cashback_minor']) }}</strong> <span class="hc-badge">{{ $item['credited'] ? $c['miesiac_w_saldzie'] : $c['miesiac_czeka'] }}</span></li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>

    @if ($balance > 0)
        <section class="hc-card hc-panel-card" aria-labelledby="wybor-tytul">
            <h2 id="wybor-tytul" class="hc-h3">{{ $c['wybor_tytul'] }}</h2>
            <p class="hc-small">{{ $c['wybor_opis'] }}</p>
            @if ($billingMissing)
                <p class="hc-panel-notice">{{ $c['brak_adresu'] }} <a class="hc-link" href="/panel/rozliczenia">{{ $c['brak_adresu_link'] }}</a></p>
            @else
                <form class="hc-form hc-cashback-form" method="post" action="/panel/cashback" novalidate data-submit-once data-cashback="{{ $balance }}">
                    @csrf
                    <input type="hidden" name="token" value="{{ old('token', (string) \Illuminate\Support\Str::uuid()) }}">
                    @if ($error)
                        <p class="hc-error" id="cashback-blad" role="alert">@icon('circle-alert')<span>{{ $error }}</span></p>
                    @endif
                    <div class="hc-cashback-list">
                        @foreach ($products as $product)
                            <div class="hc-field hc-cashback-row">
                                <label for="ilosc-{{ $product->getKey() }}">{{ strtr($c['ilosc'], ['{produkt}' => $product->name, '{cena}' => PanelFormat::money((int) $product->getAttribute('price_minor'))]) }}</label>
                                <input id="ilosc-{{ $product->getKey() }}" name="ilosc[{{ $product->getKey() }}]" type="number" min="0" max="30" inputmode="numeric" data-price="{{ (int) $product->getAttribute('price_minor') }}" value="{{ old('ilosc.' . $product->getKey(), 0) }}" @if ($error) aria-invalid="true" aria-describedby="cashback-blad" @if ($loop->first) autofocus @endif @endif>
                            </div>
                        @endforeach
                    </div>
                    {{-- Suma wybranych produktów liczona w przeglądarce; bez skryptu ukryta, a saldo i tak sprawdza serwer. --}}
                    <div class="hc-cashback-submit">
                        <p class="hc-cashback-sum" data-cashback-sum data-template="{{ $c['wybrane'] }}" data-over="{{ $c['za_duzo'] }}" data-balance="{{ PanelFormat::money($balance) }}" aria-live="polite" hidden></p>
                        <button class="hc-btn primary" type="submit">{{ $c['zamow'] }}</button>
                    </div>
                </form>
            @endif
        </section>
    @endif

    @if ($requests->isNotEmpty())
        <h2 class="hc-subhead">{{ $c['paczki_tytul'] }}</h2>
        <ul class="hc-card hc-panel-list">
            @foreach ($requests as $request)
                <li>
                    <p class="hc-panel-list-title">{{ strtr($c['paczka'], ['{data}' => $request->created_at->timezone('Europe/Warsaw')->format('d.m.Y'), '{kwota}' => PanelFormat::money($request->value_minor)]) }} <span class="hc-badge">{{ $c['paczki_stany'][$request->status] ?? $request->status }}</span></p>
                    <p class="hc-small">{{ collect($request->items)->map(fn ($item) => $item['quantity'] . ' × ' . $item['name'])->implode(', ') }}</p>
                </li>
            @endforeach
        </ul>
    @endif
@endsection
