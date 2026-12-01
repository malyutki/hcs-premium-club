@extends('partners::layout', ['title' => $product->name])

@php($b = $t['biblioteka'])

@section('main')
    <div class="hc-panel-head">
        <p><a class="hc-link" href="/panel/biblioteka">{{ $b['powrot'] }}</a></p>
        <h1 class="hc-h1">{{ $product->name }}</h1>
        @if ($product->tags() !== [])
            <p class="hc-small">{{ $b['tagi'] }} {{ implode(', ', $product->tags()) }}</p>
        @endif
    </div>

    @if ($files === [])
        <p>{{ $b['brak'] }}</p>
    @else
        <ul class="hc-panel-docs">
            @foreach ($files as $file)
                @php($kind = $b['rodzaje'][$file['kind']])
                <li class="hc-card hc-panel-card">
                    <div class="hc-panel-card-head">
                        <h2 id="plik-{{ $file['kind'] }}" class="hc-h3">{{ $kind['nazwa'] }}</h2>
                        <span class="hc-badge">{{ $b['dla'] }} {{ $kind['dla'] }}</span>
                    </div>
                    <p>{{ $kind['opis'] }}</p>
                    <p class="hc-panel-doc-version">{{ $file['version'] }}</p>
                    <div class="hc-panel-doc-actions">
                        <a class="hc-btn secondary" href="/panel/biblioteka/{{ $product->shop_slug }}/{{ $file['kind'] }}" download aria-describedby="plik-{{ $file['kind'] }}">{{ $b['pobierz'] }}</a>
                        <span class="hc-small">{{ strtr($b['rozmiar'], ['{rozmiar}' => $file['size']]) }}</span>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
@endsection
