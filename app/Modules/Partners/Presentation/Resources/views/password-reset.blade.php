@extends('partners::layout', ['title' => $t['haslo']['nowe_tytul'], 'narrow' => true])

@section('main')
    <section class="hc-card hc-panel-card" aria-labelledby="nowe-haslo-tytul">
        <h1 id="nowe-haslo-tytul" class="hc-h2">{{ $t['haslo']['nowe_tytul'] }}</h1>
        @if ($valid)
            <p class="hc-body">{{ $t['haslo']['nowe_wstep'] }}</p>
            <form class="hc-form" method="post" action="/panel/haslo/nowe" novalidate>
                @csrf
                <input type="hidden" name="token" value="{{ $token }}">
                <input type="hidden" name="email" value="{{ $email }}">
                <input type="email" value="{{ $email }}" autocomplete="username" hidden>
                @include('partners::partials.field', ['bag' => 'nowe_haslo', 'id' => 'nowe-haslo', 'name' => 'password', 'password' => true, 'label' => $t['haslo']['nowe'], 'hint' => $t['haslo']['nowe_podpowiedz'], 'autocomplete' => 'new-password', 'attrs' => 'minlength="8"'])
                <button class="hc-btn primary hc-btn-block" type="submit">{{ $t['haslo']['nowe_przycisk'] }}</button>
            </form>
        @else
            <p class="hc-body">{{ $t['haslo']['link_niewazny'] }}</p>
            <p><a class="hc-btn secondary" href="/panel/haslo">{{ $t['haslo']['przycisk'] }}</a></p>
        @endif
        <p class="hc-small hc-panel-links"><a class="hc-link" href="/panel">{{ $t['haslo']['powrot'] }}</a></p>
    </section>
@endsection
