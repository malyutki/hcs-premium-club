@extends('partners::layout', ['title' => $t['biblioteka']['tytul']])

@php($b = $t['biblioteka'])

@section('main')
    <div class="hc-panel-head">
        <h1 class="hc-h1">{{ $b['tytul'] }}</h1>
        <p class="hc-lead">{{ $b['wstep'] }}</p>
    </div>

    @include('partners::partials.library-tabs', ['active' => 'produkty'])

    {{-- Bez skryptu: zwykły formularz GET. Ze skryptem lista filtruje się w trakcie pisania. --}}
    <form class="hc-library-search" method="get" action="/panel/biblioteka" role="search" data-library-form>
        <div class="hc-field">
            <label for="szukaj">{{ $b['szukaj'] }}</label>
            <p class="hc-small" id="szukaj-podpowiedz">{{ $b['szukaj_podpowiedz'] }}</p>
            <div class="hc-library-search-row">
                <input id="szukaj" name="q" type="search" value="{{ $query }}" maxlength="80" autocomplete="off" aria-describedby="szukaj-podpowiedz" aria-controls="produkty" data-library-search>
                <button class="hc-btn secondary" type="submit">{{ $b['szukaj_przycisk'] }}</button>
            </div>
        </div>
    </form>

    <p class="hc-small" role="status" aria-live="polite" data-library-count data-template="{{ $b['wyniki'] }}">{{ strtr($b['wyniki'], ['{liczba}' => count($matching)]) }}</p>
    <p class="hc-small" data-library-empty @if ($matching !== []) hidden @endif>{{ $b['brak_wynikow'] }} @if ($query !== '')<a class="hc-link" href="/panel/biblioteka">{{ $b['wyczysc'] }}</a>@endif</p>

    {{-- Najpierw produkty z materiałami, dalej w kolejności katalogu. --}}
    <ul class="hc-card hc-library-list" id="produkty">
        @foreach ($products->sortByDesc(static fn ($product): int => $product->library_files_count > 0 ? 1 : 0) as $product)
            <li class="hc-library-item{{ $product->library_files_count > 0 ? ' has-files' : '' }}" data-search="{{ $product->searchText() }}" @unless (in_array($product->id, $matching, true)) hidden @endunless>
                <div class="hc-library-item-text">
                    <h2 class="hc-h3">{{ $product->name }}@if ($product->is_shot) <span class="hc-small">({{ $b['shot'] }})</span>@endif</h2>
                    @if ($product->tags() !== [])
                        <p class="hc-small">{{ $b['tagi'] }} {{ implode(', ', $product->tags()) }}</p>
                    @endif
                </div>
                <p class="hc-small hc-library-files">{{ $product->library_files_count > 0 ? strtr($b['pliki'], ['{liczba}' => $product->library_files_count]) : $b['bez_plikow'] }}</p>
                <a class="hc-link" href="/panel/biblioteka/{{ $product->shop_slug }}">{{ $b['otworz'] }}<span class="sr-only">: {{ $product->name }}</span></a>
            </li>
        @endforeach
    </ul>
@endsection
