@extends('partners::layout', ['title' => $t['start']['tytul']])

@php
    $verified = $partner->hasVerifiedEmail();
    $levelZero = $partner->level === \App\Modules\Partners\Domain\Partner::LEVEL_REGISTERED;
    // Ikony skrótów (Lucide, jak na stronie HCDS).
    $icons = ['biblioteka' => 'graduation-cap', 'klinika' => 'monitor', 'trudne' => 'message-circle-question', 'konsultacje' => 'message-circle'];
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

    {{-- Bez działającego kodu najpierw sprawa kodu; z kodem najpierw wyniki miesiąca. --}}
    @if ($activeCode === null)
        @include('partners::partials.start-code')
        @include('partners::partials.start-month')
    @else
        @include('partners::partials.start-month')
        @include('partners::partials.start-code')
    @endif

    <h2 class="hc-subhead">{{ $t['start']['wkrotce'] }}</h2>
    <ul class="hc-panel-shortcuts">
        @foreach ($t['karty'] as $key => $card)
            <li class="hc-card hc-panel-shortcut{{ isset($card['href']) ? '' : ' hc-soon' }}" data-card="{{ $key }}">
                @isset($icons[$key])
                    <span class="hc-ico">@icon($icons[$key])</span>
                @endisset
                <div class="hc-panel-shortcut-text">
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
                </div>
            </li>
        @endforeach
    </ul>
@endsection
