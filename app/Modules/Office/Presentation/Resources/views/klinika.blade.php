@extends('office::layout', ['title' => $t['klinika']['tytul']])

@php
    $kl = $t['klinika'];
    $meetingErrors = $errors->getBag('spotkanie')->any();
    $newErrors = $errors->getBag('nowy')->any();
@endphp

@section('main')
    <div class="hc-panel-head">
        <h1 class="hc-h1">{{ $kl['tytul'] }}</h1>
        <p class="hc-body">{{ $kl['wstep'] }}</p>
    </div>

    <section class="hc-card hc-panel-card" id="spotkanie" aria-labelledby="spotkanie-tytul">
        <h2 id="spotkanie-tytul" class="hc-h3">{{ $kl['spotkanie_tytul'] }}</h2>
        <p class="hc-small">{{ $kl['spotkanie_wstep'] }}</p>
        <p>{{ strtr($kl['spotkanie_teraz'], ['{data}' => $meeting['date']->format('d.m.Y'), '{temat}' => $meeting['topic'] !== '' ? $meeting['topic'] : $kl['bez_tematu']]) }}</p>
        <form class="hc-form" method="post" action="/biuro/klinika/spotkanie" novalidate>
            @csrf
            @include('office::partials.field', ['bag' => 'spotkanie', 'id' => 'spotkanie-data', 'name' => 'data', 'type' => 'date', 'label' => $kl['data'], 'required' => false, 'value' => $meetingErrors ? old('data') : $stored['data']])
            @include('office::partials.field', ['bag' => 'spotkanie', 'id' => 'spotkanie-temat', 'name' => 'temat', 'label' => $kl['temat'], 'required' => false, 'value' => $meetingErrors ? old('temat') : $stored['temat'], 'attrs' => 'maxlength="200"'])
            @include('office::partials.field', ['bag' => 'spotkanie', 'id' => 'spotkanie-link', 'name' => 'link', 'type' => 'url', 'label' => $kl['link'], 'hint' => $kl['link_podpowiedz'], 'required' => false, 'value' => $meetingErrors ? old('link') : $stored['link'], 'attrs' => 'maxlength="500" inputmode="url"'])
            <button class="hc-btn secondary" type="submit">{{ $kl['zapisz_spotkanie'] }}</button>
        </form>
    </section>

    <section class="hc-card hc-panel-card" id="nowy-odcinek" aria-labelledby="nowy-tytul">
        <h2 id="nowy-tytul" class="hc-h3">{{ $kl['nowy_tytul'] }}</h2>
        <form class="hc-form" method="post" action="/biuro/klinika/odcinki" novalidate>
            @csrf
            @include('office::partials.field', ['bag' => 'nowy', 'id' => 'nowy-numer', 'name' => 'numer', 'type' => 'number', 'label' => $kl['numer'], 'value' => $newErrors ? old('numer') : $nextNumber, 'attrs' => 'min="0" max="999" inputmode="numeric"'])
            @include('office::partials.field', ['bag' => 'nowy', 'id' => 'nowy-tytul-pole', 'name' => 'tytul', 'label' => $kl['tytul_odcinka'], 'value' => $newErrors ? old('tytul') : '', 'attrs' => 'maxlength="160"'])
            @include('office::partials.field', ['bag' => 'nowy', 'id' => 'nowy-data', 'name' => 'data', 'type' => 'date', 'label' => $kl['data_odcinka'], 'value' => $newErrors ? old('data') : $lastFriday->format('Y-m-d')])
            @include('office::partials.field', ['bag' => 'nowy', 'id' => 'nowy-nagranie', 'name' => 'nagranie', 'type' => 'url', 'label' => $kl['nagranie'], 'hint' => $kl['nagranie_podpowiedz'], 'required' => false, 'value' => $newErrors ? old('nagranie') : '', 'attrs' => 'maxlength="300" inputmode="url"'])
            @include('office::partials.check', ['bag' => 'nowy', 'id' => 'nowy-opublikowany', 'name' => 'opublikowany', 'label' => $kl['opublikowany'], 'checked' => $newErrors ? old('opublikowany') === '1' : true])
            <button class="hc-btn primary" type="submit">{{ $kl['dodaj'] }}</button>
        </form>
    </section>

    <h2 class="hc-subhead">{{ $kl['archiwum_tytul'] }}</h2>
    <ul class="hc-office-cards">
        @foreach ($episodes as $episode)
            @php
                $bag = 'odcinek_' . $episode->id;
                $failed = $errors->getBag($bag)->any();
                $prefix = 'odcinek-' . $episode->id;
            @endphp
            <li class="hc-card hc-panel-card" id="{{ $prefix }}">
                <h3 class="hc-h3">{{ sprintf('%02d', $episode->number) }}. {{ $episode->title }}</h3>
                <p class="hc-small">
                    {{ $episode->held_on->format('d.m.Y') }}
                    @if ($episode->video_id === null) · {{ $kl['bez_nagrania'] }} @else · <a class="hc-link" href="{{ $episode->embedUrl() }}" target="_blank" rel="noopener noreferrer">{{ $kl['otworz'] }}</a> @endif
                    @unless ($episode->published) · {{ $kl['ukryty'] }} @endunless
                </p>
                <details class="hc-panel-details" @if ($failed) open @endif>
                    <summary>{{ $kl['edytuj'] }}<span class="sr-only">: {{ sprintf('%02d', $episode->number) }}. {{ $episode->title }}</span></summary>
                    <form class="hc-form" method="post" action="/biuro/klinika/odcinki/{{ $episode->id }}" novalidate>
                        @csrf
                        @include('office::partials.field', ['bag' => $bag, 'id' => $prefix . '-numer', 'name' => 'numer', 'type' => 'number', 'label' => $kl['numer'], 'value' => $failed ? old('numer') : $episode->number, 'attrs' => 'min="0" max="999" inputmode="numeric"'])
                        @include('office::partials.field', ['bag' => $bag, 'id' => $prefix . '-tytul', 'name' => 'tytul', 'label' => $kl['tytul_odcinka'], 'value' => $failed ? old('tytul') : $episode->title, 'attrs' => 'maxlength="160"'])
                        @include('office::partials.field', ['bag' => $bag, 'id' => $prefix . '-data', 'name' => 'data', 'type' => 'date', 'label' => $kl['data_odcinka'], 'value' => $failed ? old('data') : $episode->held_on->format('Y-m-d')])
                        @include('office::partials.field', ['bag' => $bag, 'id' => $prefix . '-nagranie', 'name' => 'nagranie', 'type' => 'url', 'label' => $kl['nagranie'], 'hint' => $kl['nagranie_podpowiedz'], 'required' => false, 'value' => $failed ? old('nagranie') : ($episode->video_id === null ? '' : 'https://youtu.be/' . $episode->video_id), 'attrs' => 'maxlength="300" inputmode="url"'])
                        @include('office::partials.check', ['bag' => $bag, 'id' => $prefix . '-opublikowany', 'name' => 'opublikowany', 'label' => $kl['opublikowany'], 'checked' => $failed ? old('opublikowany') === '1' : $episode->published])
                        <button class="hc-btn secondary" type="submit">{{ $kl['zapisz'] }}</button>
                    </form>
                </details>
            </li>
        @endforeach
    </ul>
@endsection
