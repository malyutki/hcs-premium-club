@extends('office::layout', ['title' => $t['katalog']['tytul']])

@php
    use App\Modules\Office\Presentation\Support\OfficeNumber;
    use App\Modules\Partners\Presentation\Support\PanelFormat;
    $k = $t['katalog'];
    $percent = static fn ($bp): string => $bp === null ? '-' : OfficeNumber::format((int) $bp, 2) . '%';
    $variants = ['start', 'recommended', 'full'];
@endphp

@section('main')
    <div class="hc-panel-head">
        <h1 class="hc-h1">{{ $k['tytul'] }}</h1>
        <p class="hc-body">{{ $k['wstep'] }}</p>
    </div>

    @if ($unknown->isNotEmpty())
        <section class="hc-card hc-panel-card" aria-labelledby="nieznane-tytul">
            <h2 id="nieznane-tytul" class="hc-h3">{{ $k['nieznane_tytul'] }}</h2>
            <p class="hc-small">{{ $k['nieznane_opis'] }}</p>
            <ul class="hc-office-list">
                @foreach ($unknown as $task)
                    @php
                        $reference = (string) ($task->payload['code'] ?? '');
                        $isBundle = preg_match('/:(' . implode('|', $variants) . ')$/', $reference) === 1;
                    @endphp
                    <li>
                        <span class="hc-office-code">{{ $reference }}</span>
                        @if ($isBundle)
                            <a class="hc-link" href="/biuro/katalog/zestaw?zestaw={{ rawurlencode($reference) }}">{{ $k['nieznana_zestaw'] }}</a>
                        @else
                            <a class="hc-link" href="/biuro/katalog/produkt?slug={{ rawurlencode($reference) }}">{{ $k['nieznana_produkt'] }}</a>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    <div class="hc-panel-card-head">
        <h2 class="hc-subhead">{{ $k['produkty'] }}</h2>
        <a class="hc-btn secondary" href="/biuro/katalog/produkt">{{ $k['nowy_produkt'] }}</a>
    </div>
    <div class="hc-office-scroll" role="region" aria-labelledby="produkty-tabela" tabindex="0">
        <table class="hc-office-table">
            <caption class="sr-only" id="produkty-tabela">{{ $k['produkty'] }}</caption>
            <thead><tr>@foreach ($k['kolumny'] as $column)<th scope="col">{{ $column }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($products as $product)
                    @php($complete = $product->getAttribute('vat_rate_bp') !== null && $product->getAttribute('price_minor') !== null && $product->getAttribute('points_tenths') !== null)
                    <tr>
                        <th scope="row"><a class="hc-link" href="/biuro/katalog/produkt/{{ $product->getKey() }}">{{ $product->name }}</a><br><span class="hc-small hc-office-code">{{ $product->shop_slug }}</span></th>
                        <td>{{ $product->is_shot ? $k['tak'] : $k['nie'] }}</td>
                        <td>{{ $percent($product->getAttribute('vat_rate_bp')) }}</td>
                        <td>{{ $product->getAttribute('price_minor') === null ? '-' : PanelFormat::money((int) $product->getAttribute('price_minor')) }}</td>
                        <td>{{ $product->getAttribute('points_tenths') === null ? '-' : PanelFormat::points((int) $product->getAttribute('points_tenths')) }}</td>
                        <td>{{ implode(' / ', array_map($percent, [$product->getAttribute('rate_bp_registered'), $product->getAttribute('rate_bp_active'), $product->getAttribute('rate_bp_clinical'), $product->getAttribute('rate_bp_elite')])) }}</td>
                        <td class="hc-small">{{ ! $complete ? $k['niepelny'] : ($product->active ? $k['aktywny'] : $k['nieaktywny']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="hc-panel-card-head">
        <h2 class="hc-subhead">{{ $k['zestawy'] }}</h2>
        <a class="hc-btn secondary" href="/biuro/katalog/zestaw">{{ $k['nowy_zestaw'] }}</a>
    </div>
    <ul class="hc-office-list">
        @foreach ($bundles as $bundle)
            <li>
                <a class="hc-link hc-office-code" href="/biuro/katalog/zestaw?zestaw={{ rawurlencode($bundle->shop_reference) }}">{{ $bundle->shop_reference }}</a>:
                @if ($bundle->items->isEmpty())
                    <span class="hc-small">{{ $k['skladniki_pusto'] }}</span>
                @else
                    {{ $bundle->items->map(fn ($item) => $item->quantity . ' × ' . ($item->product?->name ?? '?') . ($item->is_gift ? ' (' . $k['gratis'] . ')' : ''))->implode(', ') }}
                @endif
            </li>
        @endforeach
    </ul>
@endsection
