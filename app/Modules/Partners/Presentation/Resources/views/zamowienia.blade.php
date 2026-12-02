@extends('partners::layout', ['title' => $t['zarobki']['tytul']])

@php
    use App\Modules\Partners\Presentation\Support\PanelFormat;
    $z = $t['zarobki'];
    $monthName = static fn (string $m): string => $z['miesiace'][substr($m, 5, 2)] . ' ' . substr($m, 0, 4);
    $bundleName = static function (?string $reference) use ($z): ?string {
        if ($reference === null) {
            return null;
        }
        [$slug, $variant] = array_pad(explode(':', $reference, 2), 2, '');

        return strtr($z['zestaw'], ['{nazwa}' => $z['zestawy'][$slug] ?? str_replace('-', ' ', $slug), '{wariant}' => $z['warianty'][$variant] ?? $variant]);
    };
    $total = ['points' => array_sum(array_column($orders, 'points_tenths')), 'net' => array_sum(array_column($orders, 'net_minor')), 'commission' => array_sum(array_column($orders, 'commission_minor'))];
@endphp

@section('main')
    <div class="hc-panel-head">
        <h1 class="hc-h1">{{ $z['tytul'] }}</h1>
        <p class="hc-lead">{{ $z['wstep'] }}</p>
    </div>

    <form class="hc-earnings-month" method="get" action="/panel/zamowienia">
        <label for="miesiac">{{ $z['miesiac'] }}</label>
        <select id="miesiac" name="miesiac">
            @foreach ($months as $option)
                <option value="{{ $option }}" @selected($option === $month)>{{ $monthName($option) }}</option>
            @endforeach
        </select>
        <button class="hc-btn secondary" type="submit">{{ $z['pokaz'] }}</button>
    </form>

    <h2 class="sr-only">{{ $z['podsumowanie'] }}</h2>
    <div class="hc-earnings-grid">
        @include('partners::partials.earnings-cards', array_merge(['earnings' => $summary, 'partner' => $partner, 'link' => false], $isCurrent ? [] : ['monthLabel' => $monthName($month), 'yearLabel' => substr($month, 0, 4)]))
    </div>

    @if ($orders === [])
        <p class="hc-panel-notice">{{ $z['pusto'] }}</p>
    @else
        <div class="hc-earnings-scroll" role="region" aria-labelledby="tabela-zamowien" tabindex="0">
            <table class="hc-earnings-table">
                <caption id="tabela-zamowien">{{ strtr($z['tabela'], ['{miesiac}' => $monthName($month)]) }}</caption>
                <thead>
                    <tr>
                        <th scope="col">{{ $z['kolumny']['data'] }}</th>
                        <th scope="col">{{ $z['kolumny']['pozycja'] }}</th>
                        <th scope="col" class="is-number">{{ $z['kolumny']['punkty'] }}</th>
                        <th scope="col" class="is-number">{{ $z['kolumny']['netto'] }}</th>
                        <th scope="col" class="is-number">{{ $z['kolumny']['prowizja'] }}</th>
                    </tr>
                </thead>
                @foreach ($orders as $order)
                    <tbody class="{{ $order['reversal'] ? 'is-reversal' : '' }}">
                        @foreach ($order['lines'] as $index => $line)
                            <tr>
                                @if ($index === 0)
                                    <td rowspan="{{ count($order['lines']) }}">{{ $order['date']->format('d.m.Y') }}@if ($order['reversal'])<br><span class="hc-small">{{ $z['zwrot'] }}</span>@endif</td>
                                @endif
                                <td>
                                    @if ($line['bundle'] !== null)
                                        <span class="hc-small">{{ $line['quantity'] }} × {{ $bundleName($line['bundle']) }}:</span><br>{{ $line['product'] }}
                                    @else
                                        {{ $line['quantity'] }} × {{ $line['product'] }}
                                    @endif
                                </td>
                                <td class="is-number">{{ PanelFormat::points($line['points_tenths']) }}</td>
                                <td class="is-number">{{ PanelFormat::money($line['net_minor']) }}</td>
                                <td class="is-number">{{ PanelFormat::money($line['commission_minor']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                @endforeach
                <tfoot>
                    <tr>
                        <th scope="row" colspan="2">{{ $z['razem'] }}</th>
                        <td class="is-number">{{ PanelFormat::points($total['points']) }}</td>
                        <td class="is-number">{{ PanelFormat::money($total['net']) }}</td>
                        <td class="is-number">{{ PanelFormat::money($total['commission']) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    @endif
    <p class="hc-small">{{ $z['uwaga'] }}</p>
@endsection
