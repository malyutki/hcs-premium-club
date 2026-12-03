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

    <div class="hc-earnings-grid">
        <section class="hc-card hc-panel-card hc-earnings-card" aria-labelledby="saldo-tytul">
            <h2 id="saldo-tytul" class="hc-h3">{{ $c['saldo_tytul'] }}</h2>
            <p class="hc-panel-value">{{ PanelFormat::money($balance) }}</p>
            <p class="hc-small">{{ $c['stawki'] }}</p>
            <p class="hc-small">{{ $c['wysylka'] }}</p>
        </section>
        <section class="hc-card hc-panel-card hc-earnings-card" aria-labelledby="miesiace-tytul">
            <h2 id="miesiace-tytul" class="hc-h3">{{ $c['miesiace_tytul'] }}</h2>
            @forelse ($months as $item)
                <p class="hc-small">{{ $monthName($item['month']) }}: {{ PanelFormat::money($item['cashback_minor']) }}, {{ $item['credited'] ? $c['miesiac_w_saldzie'] : $c['miesiac_czeka'] }}</p>
            @empty
                <p class="hc-small">{{ $c['brak_salda'] }}</p>
            @endforelse
        </section>
    </div>

    @if ($balance > 0)
        <section class="hc-card hc-panel-card" aria-labelledby="wybor-tytul">
            <h2 id="wybor-tytul" class="hc-h3">{{ $c['wybor_tytul'] }}</h2>
            <p class="hc-small">{{ $c['wybor_opis'] }}</p>
            @if ($billingMissing)
                <p class="hc-panel-notice">{{ $c['brak_adresu'] }} <a class="hc-link" href="/panel/rozliczenia">{{ $c['brak_adresu_link'] }}</a></p>
            @else
                <form class="hc-form" method="post" action="/panel/cashback" novalidate data-submit-once>
                    @csrf
                    <input type="hidden" name="token" value="{{ old('token', (string) \Illuminate\Support\Str::uuid()) }}">
                    @if ($error)
                        <p class="hc-error" id="cashback-blad" role="alert">@icon('circle-alert')<span>{{ $error }}</span></p>
                    @endif
                    <div class="hc-cashback-list">
                        @foreach ($products as $product)
                            <div class="hc-field">
                                <label for="ilosc-{{ $product->getKey() }}">{{ strtr($c['ilosc'], ['{produkt}' => $product->name, '{cena}' => PanelFormat::money((int) $product->getAttribute('price_minor'))]) }}</label>
                                <input id="ilosc-{{ $product->getKey() }}" name="ilosc[{{ $product->getKey() }}]" type="number" min="0" max="30" inputmode="numeric" value="{{ old('ilosc.' . $product->getKey(), 0) }}" @if ($error) aria-invalid="true" aria-describedby="cashback-blad" @if ($loop->first) autofocus @endif @endif>
                            </div>
                        @endforeach
                    </div>
                    <button class="hc-btn primary" type="submit">{{ $c['zamow'] }}</button>
                </form>
            @endif
        </section>
    @endif

    @if ($requests->isNotEmpty())
        <h2 class="hc-subhead">{{ $c['paczki_tytul'] }}</h2>
        <ul class="hc-panel-soon">
            @foreach ($requests as $request)
                <li class="hc-card">
                    <p class="hc-small">{{ strtr($c['paczka'], ['{data}' => $request->created_at->timezone('Europe/Warsaw')->format('d.m.Y'), '{kwota}' => PanelFormat::money($request->value_minor)]) }} <span class="hc-badge">{{ $c['paczki_stany'][$request->status] ?? $request->status }}</span></p>
                    <p class="hc-small">{{ collect($request->items)->map(fn ($item) => $item['quantity'] . ' × ' . $item['name'])->implode(', ') }}</p>
                </li>
            @endforeach
        </ul>
    @endif
@endsection
