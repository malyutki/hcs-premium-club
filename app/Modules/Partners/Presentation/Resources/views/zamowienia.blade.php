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
    <div class="hc-card hc-panel-month is-two">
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
                    <tbody class="{{ $order['reversal'] ? 'is-reversal' : ($order['correction'] ? 'is-correction' : '') }}">
                        @foreach ($order['lines'] as $index => $line)
                            <tr>
                                @if ($index === 0)
                                    <td rowspan="{{ count($order['lines']) }}">{{ $order['date']->format('d.m.Y') }}@if ($order['reversal'])<br><span class="hc-small">{{ $z['zwrot'] }}</span>@elseif ($order['correction'])<br><span class="hc-small">{{ $z['korekta'] }}</span>@endif</td>
                                @endif
                                <td>
                                    @if ($line['quantity'] === null)
                                        {{ $line['product'] }}@if (filled($order['note']))<br><span class="hc-small">{{ $order['note'] }}</span>@endif
                                    @elseif ($line['bundle'] !== null)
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

    @if ($invoiceDue !== null)
        @php
            $f = $t['faktura'];
            $failed = $errors->getBag('faktura')->first('faktura');
            $date = static fn ($value): string => $value?->timezone('Europe/Warsaw')->format('d.m.Y') ?? '';
        @endphp
        <section class="hc-card hc-panel-card hc-invoice" id="faktura" aria-labelledby="faktura-tytul">
            <h2 id="faktura-tytul" class="hc-h3">{{ strtr($f['tytul'], ['{miesiac}' => $monthName($month)]) }}</h2>
            @if ($invoiceDue <= 0)
                <p>{{ $f['bez_prowizji'] }}</p>
            @else
                <p class="hc-panel-value">{{ PanelFormat::money($invoiceDue) }} <span class="hc-small">{{ strtr($f['kwota'], ['{kwota}' => PanelFormat::money($invoiceDue)]) }}</span></p>
                @if ($invoiceCarried < 0)
                    <p class="hc-small">{{ strtr($f['pomniejszona'], ['{kwota}' => PanelFormat::money(-$invoiceCarried)]) }}</p>
                @endif
                <div class="hc-panel-instruction">
                    <h3 class="hc-panel-mini">{{ $f['instrukcja'] }}</h3>
                    <p>{{ strtr($instruction, ['{miesiac}' => $monthName($month), '{identyfikator}' => (string) $partner->identifier, '{kwota}' => PanelFormat::money($invoiceDue)]) }}</p>
                </div>
                @if ($invoice !== null)
                    <p><span class="hc-badge">{{ strtr($f['stan'][$invoice->status] ?? $invoice->status, ['{data}' => $date($invoice->status === 'oplacona' ? $invoice->paid_at : ($invoice->status === 'przyjeta' ? $invoice->accepted_at : $invoice->uploaded_at))]) }}</span></p>
                    @if ($invoice->status === 'do_poprawy' && filled($invoice->office_note))
                        <p><strong>{{ $f['uwaga_biura'] }}</strong> {{ $invoice->office_note }}</p>
                    @endif
                    <p><a class="hc-link" href="/panel/faktura/{{ $month }}">{{ $f['pobierz'] }}</a></p>
                @endif
                @if ($invoice === null || $invoice->replaceable())
                    @if (! $billingComplete)
                        <p class="hc-panel-notice">{{ $f['brak_danych'] }} <a class="hc-link" href="/panel/rozliczenia">{{ $f['brak_danych_link'] }}</a></p>
                    @else
                        <form class="hc-form" method="post" action="/panel/faktura/{{ $month }}" enctype="multipart/form-data" novalidate data-submit-once>
                            @csrf
                            <div class="hc-field">
                                <label for="faktura-plik">{{ $f['pole'] }}</label>
                                <input id="faktura-plik" name="faktura" type="file" accept="application/pdf,.pdf" required @if ($failed) aria-invalid="true" aria-describedby="faktura-blad" autofocus @endif>
                                @if ($failed)
                                    <p class="hc-error" id="faktura-blad">@icon('circle-alert')<span>{{ $failed }}</span></p>
                                @endif
                            </div>
                            <button class="hc-btn primary" type="submit">{{ $invoice === null ? $f['wgraj'] : $f['wgraj_ponownie'] }}</button>
                        </form>
                    @endif
                @endif
            @endif
        </section>
    @endif
@endsection
