@extends('partners::layout', ['title' => $t['klinika']['tytul']])

@php
    $kl = $t['klinika'];
    $day = $kl['dni'][$meeting['date']->dayOfWeek] . ' ' . $meeting['date']->format('d.m.Y');
@endphp

@section('main')
    <div class="hc-panel-head">
        <h1 class="hc-h1">{{ $kl['tytul'] }}</h1>
        <p class="hc-lead">{{ $kl['wstep'] }}</p>
    </div>

    <section class="hc-card hc-panel-card" aria-labelledby="najblizsze-tytul">
        <h2 id="najblizsze-tytul" class="hc-h3">{{ $kl['najblizsze'] }}</h2>
        <p class="hc-panel-value is-text">{{ strtr($kl['termin'], ['{dzien}' => $day]) }}</p>
        @if ($meeting['topic'] !== '')
            <p><strong>{{ $kl['temat'] }}</strong> {{ $meeting['topic'] }}</p>
        @else
            <p class="hc-small">{{ $kl['temat_wkrotce'] }}</p>
        @endif
        @if ($meeting['link'] !== '')
            <a class="hc-btn primary" href="{{ $meeting['link'] }}" target="_blank" rel="noopener noreferrer">{{ $kl['dolacz'] }}</a>
        @elseif ($meeting['topic'] !== '')
            <p class="hc-small">{{ $kl['link_wkrotce'] }}</p>
        @endif
    </section>

    <h2 class="hc-subhead">{{ $kl['archiwum'] }}</h2>
    @if ($episodes->isEmpty())
        <p>{{ $kl['pusto'] }}</p>
    @else
        <p class="hc-small">{{ $kl['prywatnosc'] }}</p>
        <ul class="hc-clinic-list">
            @foreach ($episodes as $episode)
                <li class="hc-card hc-clinic-episode">
                    <div>
                        <p class="hc-small">{{ strtr($kl['odcinek'], ['{numer}' => sprintf('%02d', $episode->number)]) }} · {{ $episode->held_on->format('d.m.Y') }}</p>
                        <h3 class="hc-h3">{{ $episode->title }}</h3>
                    </div>
                    @if ($episode->video_id !== null)
                        <div class="hc-clinic-player" data-player>
                            {{-- Bez skryptu: zwykły link do odtwarzacza bez śledzenia. Ze skryptem: ramka dopiero po kliknięciu. --}}
                            <a class="hc-btn secondary" href="{{ $episode->embedUrl() }}" target="_blank" rel="noopener noreferrer"
                               data-video-src="{{ $episode->embedUrl() }}?autoplay=1&amp;rel=0&amp;playsinline=1" data-video-title="{{ $episode->title }}"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M7 4.5v15l13-7.5z"/></svg><span>{{ $kl['otworz'] }}</span><span class="sr-only">: {{ $episode->title }}</span></a>
                        </div>
                    @else
                        <p class="hc-small">{{ $kl['bez_nagrania'] }}</p>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
@endsection
