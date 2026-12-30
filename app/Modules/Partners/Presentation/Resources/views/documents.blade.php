@extends('partners::layout', ['title' => $t['dokumenty']['tytul']])

@php($d = $t['dokumenty'])

@section('main')
    <div class="hc-panel-head">
        <h1 class="hc-h1">{{ $d['tytul'] }}</h1>
        <p class="hc-lead">{{ $d['wstep'] }}</p>
    </div>

    @include('partners::partials.library-tabs', ['active' => 'dokumenty'])

    <p class="hc-small">{{ $d['nowa_nazwa'] }}</p>
    <ul class="hc-panel-docs">
        @foreach ($items as $item)
            <li class="hc-card hc-panel-card" id="{{ $item['slot'] }}">
                <div class="hc-panel-card-head">
                    <h2 id="dokument-{{ $item['slot'] }}" class="hc-h3">{{ $d['nazwy'][$item['slot']] }}</h2>
                    @if ($item['version'] === null)
                        <span class="hc-badge">{{ $t['start']['w_przygotowaniu'] }}</span>
                    @endif
                </div>
                @if ($item['version'] !== null)
                    <p class="hc-panel-doc-version">{{ $item['version'] }}</p>
                    <div class="hc-panel-doc-actions">
                        <a class="hc-btn secondary" href="/panel/dokumenty/{{ $item['slot'] }}/plik" download aria-describedby="dokument-{{ $item['slot'] }}">{{ $d['pobierz'] }}</a>
                        <span class="hc-small">{{ strtr($d['rozmiar'], ['{rozmiar}' => $item['size']]) }}</span>
                        @if ($item['slot'] === 'regulamin')
                            <a class="hc-link" href="/regulamin">{{ $d['na_stronie'] }}</a>
                        @endif
                    </div>
                @else
                    <p class="hc-small">{{ $d['brak'] }}</p>
                @endif
            </li>
        @endforeach
    </ul>
@endsection
