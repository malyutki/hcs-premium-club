@extends('office::layout', ['title' => strtr($t['zamowienia']['karta'], ['{numer}' => substr($order->shop_order_id, 0, 8)])])

@php
    use App\Modules\Partners\Presentation\Support\PanelFormat;
    $z = $t['zamowienia'];
    $partner = $order->discountCode?->partner;
    $date = static fn ($value): string => $value?->timezone('Europe/Warsaw')->format('d.m.Y H:i') ?? '';
    $skipped = $order->getAttribute('accrual_skipped') !== null;
    $entryRow = static function ($entry) use ($products, $z): array {
        return [
            $z['wpis'][$entry->reason] ?? $entry->reason,
            $products->get($entry->product_id)?->name ?? '?',
            $entry->month,
            PanelFormat::points($entry->points_tenths),
            PanelFormat::money($entry->net_minor),
            PanelFormat::money($entry->cashback_eligible_net_minor),
            (string) $entry->getAttribute('note'),
        ];
    };
@endphp

@section('main')
    <p class="hc-small"><a class="hc-link" href="/biuro/zamowienia?miesiac={{ $order->paid_at->timezone('Europe/Warsaw')->format('Y-m') }}">{{ $z['powrot'] }}</a></p>
    <h1 class="hc-h1">{{ strtr($z['karta'], ['{numer}' => $order->shop_order_id]) }}</h1>

    <section class="hc-card hc-panel-card">
        <dl class="hc-office-data">
            <dt>{{ $z['dane']['kod'] }}</dt>
            <dd class="hc-office-code">{{ $order->code }}</dd>
            <dt>{{ $z['dane']['partner'] }}</dt>
            <dd>
                @if ($partner !== null)
                    <a class="hc-link" href="/biuro/partnerzy/{{ $partner->getKey() }}">{{ $partner->imie_nazwisko }}</a> ({{ $partner->identifier }})
                @else
                    {{ $z['stany']['bez_konta'] }}
                @endif
            </dd>
            <dt>{{ $z['dane']['zlozone'] }}</dt>
            <dd>{{ $date($order->placed_at) }}</dd>
            <dt>{{ $z['dane']['oplacone'] }}</dt>
            <dd>{{ $date($order->paid_at) }}</dd>
            @if ($order->cancelled_at !== null)
                <dt>{{ $z['dane']['anulowane'] }}</dt>
                <dd>{{ $date($order->cancelled_at) }}</dd>
            @endif
            @if ($order->refunded_at !== null)
                <dt>{{ $z['dane']['zwrocone'] }}</dt>
                <dd>{{ $date($order->refunded_at) }}</dd>
            @endif
            <dt>{{ $z['dane']['synchronizacja'] }}</dt>
            <dd>{{ $date($order->synced_at) }}</dd>
        </dl>
        @if ($skipped)
            <p class="hc-panel-notice">{{ $z['stany']['bez_naliczen'] }}</p>
        @endif
    </section>

    <h2 class="hc-subhead">{{ $z['pozycje'] }}</h2>
    @foreach ($order->lines as $line)
        <section class="hc-card hc-panel-card">
            <h3 class="hc-h3">{{ strtr($z['pozycja'], ['{ilosc}' => $line->quantity, '{pozycja}' => $line->reference]) }}</h3>
            <p class="hc-small">{{ strtr($z['brutto'], ['{kwota}' => PanelFormat::money($line->gross_minor), '{rabat}' => PanelFormat::money((int) ($line->discount_minor ?? 0))]) }}</p>
            @if ($line->ledgerEntries->isEmpty())
                <p class="hc-small">{{ $z['bez_wpisow'] }}</p>
            @else
                <div class="hc-office-scroll" role="region" aria-labelledby="wpisy-{{ $line->getKey() }}" tabindex="0">
                    <table class="hc-office-table">
                        <caption class="sr-only" id="wpisy-{{ $line->getKey() }}">{{ strtr($z['wpisy_tabela'], ['{pozycja}' => $line->reference]) }}</caption>
                        <thead><tr>@foreach ($z['wpis_kolumny'] as $column)<th scope="col">{{ $column }}</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach ($line->ledgerEntries->sortBy('id') as $entry)
                                <tr>@foreach ($entryRow($entry) as $cell)<td>{{ $cell }}</td>@endforeach</tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endforeach

    <h2 class="hc-subhead">{{ $z['korekty'] }}</h2>
    @if ($order->corrections->isEmpty())
        <p class="hc-small">{{ $z['korekty_pusto'] }}</p>
    @else
        <div class="hc-office-scroll" role="region" aria-labelledby="korekty-tabela" tabindex="0">
            <table class="hc-office-table">
                <caption class="sr-only" id="korekty-tabela">{{ $z['korekty'] }}</caption>
                <thead><tr>@foreach ($z['wpis_kolumny'] as $column)<th scope="col">{{ $column }}</th>@endforeach<th scope="col">{{ $t['dziennik']['kolumny']['kto'] }}</th></tr></thead>
                <tbody>
                    @foreach ($order->corrections as $entry)
                        <tr>@foreach ($entryRow($entry) as $cell)<td>{{ $cell }}</td>@endforeach<td class="hc-small">{{ strtr($z['korekta_autor'], ['{kto}' => $authors[$entry->getAttribute('created_by')] ?? '', '{data}' => $date($entry->created_at)]) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <section class="hc-card hc-panel-card" id="korekta" aria-labelledby="korekta-tytul">
        <h2 id="korekta-tytul" class="hc-h3">{{ $z['korekta_tytul'] }}</h2>
        @if ($skipped)
            <p class="hc-small">{{ $z['korekta_bez_naliczen'] }}</p>
        @else
            <p class="hc-small">{{ $z['korekta_opis'] }}</p>
            <form class="hc-form" method="post" action="/biuro/zamowienia/{{ $order->getKey() }}/korekta" novalidate data-submit-once>
                @csrf
                <input type="hidden" name="token" value="{{ old('token', (string) \Illuminate\Support\Str::uuid()) }}">
                @php($productError = $errors->getBag('korekta')->first('produkt'))
                <div class="hc-field">
                    <label for="korekta-produkt">{{ $z['korekta_produkt'] }}</label>
                    <select id="korekta-produkt" name="produkt" required @if ($productError) aria-invalid="true" aria-describedby="korekta-produkt-blad" @endif>
                        <option value="" disabled @selected(old('produkt') === null)>{{ $z['korekta_produkt_wybierz'] }}</option>
                        @foreach ($catalog as $product)
                            <option value="{{ $product->getKey() }}" @selected((string) old('produkt') === (string) $product->getKey())>{{ $product->name }}</option>
                        @endforeach
                    </select>
                    @if ($productError)
                        <p class="hc-error" id="korekta-produkt-blad">@icon('circle-alert')<span>{{ $productError }}</span></p>
                    @endif
                </div>
                <div class="hc-office-pair">
                    @include('office::partials.field', ['bag' => 'korekta', 'id' => 'korekta-punkty', 'name' => 'punkty', 'label' => $z['korekta_punkty'], 'value' => old('punkty', '0'), 'attrs' => 'inputmode="decimal" maxlength="20"'])
                    @include('office::partials.field', ['bag' => 'korekta', 'id' => 'korekta-netto', 'name' => 'netto', 'label' => $z['korekta_netto'], 'value' => old('netto', '0'), 'attrs' => 'inputmode="decimal" maxlength="20"'])
                </div>
                @include('office::partials.check', ['bag' => 'korekta', 'id' => 'korekta-cashback', 'name' => 'cashback', 'label' => $z['korekta_cashback'], 'checked' => $errors->getBag('korekta')->any() ? (bool) old('cashback') : true])
                @include('office::partials.field', ['bag' => 'korekta', 'id' => 'korekta-powod', 'name' => 'powod', 'label' => $z['korekta_powod'], 'value' => old('powod'), 'multiline' => true, 'attrs' => 'maxlength="300"'])
                <button class="hc-btn primary" type="submit">{{ $z['korekta_przycisk'] }}</button>
            </form>
        @endif
    </section>
@endsection
