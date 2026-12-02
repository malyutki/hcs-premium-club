@extends('office::layout', ['title' => $t['zamowienia']['tytul']])

@php
    use App\Modules\Partners\Presentation\Support\PanelFormat;
    $z = $t['zamowienia'];
    $date = static fn ($value): string => $value?->timezone('Europe/Warsaw')->format('d.m.Y H:i') ?? '';
@endphp

@section('main')
    <div class="hc-panel-head">
        <h1 class="hc-h1">{{ $z['tytul'] }}</h1>
        <p class="hc-body">{{ $z['wstep'] }}</p>
    </div>

    <section class="hc-card hc-panel-card" aria-labelledby="sync-tytul">
        <h2 id="sync-tytul" class="hc-h3">{{ $z['sync_tytul'] }}</h2>
        @if (! $configured)
            <p class="hc-small">{{ $z['sync_brak_api'] }}</p>
        @else
            <p class="hc-small">{{ $cursor !== null ? strtr($z['sync_stan'], ['{data}' => $cursor->format('d.m.Y H:i')]) : $z['sync_nigdy'] }}</p>
        @endif
        @if ($unknown > 0)
            <p class="hc-small"><a class="hc-link" href="/biuro/katalog">{{ strtr($z['sync_nieznane'], ['{liczba}' => $unknown]) }}</a></p>
        @endif
        @if ($shopCodes > 0)
            <p class="hc-small"><a class="hc-link" href="/biuro/kody#sklep">{{ strtr($z['sync_kody'], ['{liczba}' => $shopCodes]) }}</a></p>
        @endif
        @if ($configured)
            <form method="post" action="/biuro/zamowienia/synchronizuj">
                @csrf
                <button class="hc-btn secondary" type="submit">{{ $z['sync_przycisk'] }}</button>
            </form>
        @endif
    </section>

    <form class="hc-office-filters" method="get" action="/biuro/zamowienia">
        <div class="hc-field">
            <label for="zam-miesiac">{{ $z['miesiac'] }}</label>
            <input id="zam-miesiac" name="miesiac" type="month" value="{{ $month }}">
        </div>
        <div class="hc-field">
            <label for="zam-szukaj">{{ $z['szukaj'] }}</label>
            <input id="zam-szukaj" name="szukaj" type="search" value="{{ $search }}" maxlength="64">
        </div>
        <button class="hc-btn secondary" type="submit">{{ $z['pokaz'] }}</button>
    </form>

    <p class="hc-small">{{ strtr($z['liczba'], ['{liczba}' => $orders->total()]) }}</p>

    @if ($orders->isEmpty())
        <div class="hc-panel-notice"><p>{{ $z['pusto'] }}</p></div>
    @else
        <div class="hc-office-scroll" role="region" aria-labelledby="zamowienia-tabela" tabindex="0">
            <table class="hc-office-table">
                <caption class="sr-only" id="zamowienia-tabela">{{ $z['tabela'] }}</caption>
                <thead>
                    <tr>
                        @foreach ($z['kolumny'] as $column)
                            <th scope="col">{{ $column }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($orders as $order)
                        @php
                            $partner = $order->discountCode?->partner;
                            $sum = $sums->get($order->getKey());
                            $state = match (true) {
                                $order->getAttribute('accrual_skipped') !== null => $z['stany']['bez_naliczen'],
                                $order->cancelled_at !== null => strtr($z['stany']['anulowane'], ['{data}' => $order->cancelled_at->timezone('Europe/Warsaw')->format('d.m.Y')]),
                                $order->refunded_at !== null => strtr($z['stany']['zwrocone'], ['{data}' => $order->refunded_at->timezone('Europe/Warsaw')->format('d.m.Y')]),
                                default => $z['stany']['oplacone'],
                            };
                        @endphp
                        <tr>
                            <td>{{ $date($order->paid_at) }}</td>
                            <th scope="row"><a class="hc-link" href="/biuro/zamowienia/{{ $order->getKey() }}">{{ substr($order->shop_order_id, 0, 8) }}</a></th>
                            <td class="hc-office-code">{{ $order->code }}</td>
                            <td>
                                @if ($partner !== null)
                                    <a class="hc-link" href="/biuro/partnerzy/{{ $partner->getKey() }}">{{ $partner->identifier }}</a>
                                @else
                                    <span class="hc-small">{{ $z['stany']['bez_konta'] }}</span>
                                @endif
                            </td>
                            <td>{{ $order->lines->sum('quantity') }}</td>
                            <td>{{ PanelFormat::points((int) ($sum?->getAttribute('points') ?? 0)) }}</td>
                            <td>{{ PanelFormat::money((int) ($sum?->getAttribute('net') ?? 0)) }}</td>
                            <td class="hc-small">{{ $state }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @include('office::partials.pager', ['paginator' => $orders])
    @endif
@endsection
