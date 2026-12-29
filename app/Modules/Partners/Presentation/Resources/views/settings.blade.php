@extends('partners::layout', ['title' => $t['ustawienia']['tytul'], 'narrow' => true])

@php($u = $t['ustawienia'])

@section('main')
    <h1 class="hc-h2 hc-panel-page-title">{{ $u['tytul'] }}</h1>

    <section class="hc-card hc-panel-card" aria-labelledby="dane-tytul">
        <h2 id="dane-tytul" class="hc-h3">{{ $u['dane_tytul'] }}</h2>
        <form class="hc-form" method="post" action="/panel/ustawienia/dane" novalidate>
            @csrf
            @include('partners::partials.field', ['bag' => 'dane', 'id' => 'ust-imie', 'name' => 'imie_nazwisko', 'label' => $u['imie_nazwisko'], 'value' => old('imie_nazwisko', $partner->imie_nazwisko), 'autocomplete' => 'name', 'attrs' => 'maxlength="255"'])
            @include('partners::partials.field', ['bag' => 'dane', 'id' => 'ust-telefon', 'name' => 'telefon', 'type' => 'tel', 'required' => false, 'label' => $u['telefon'], 'value' => old('telefon', $partner->telefon), 'autocomplete' => 'tel', 'attrs' => 'maxlength="32"'])
            @include('partners::partials.field', ['bag' => 'dane', 'id' => 'ust-profil', 'name' => 'profil_url', 'type' => 'url', 'required' => $partner->profil_url !== null, 'label' => $partner->profil_url === null ? $u['profil_url_opcjonalnie'] : $u['profil_url'], 'hint' => $u['profil_url_podpowiedz'], 'value' => old('profil_url', $partner->profil_url), 'attrs' => 'inputmode="url" maxlength="2048"'])
            <div class="hc-field">
                <span>{{ $u['email'] }}</span>
                <p class="hc-panel-readonly">{{ $partner->email }}</p>
                <p class="hc-small">{{ $u['email_zmiana'] }}</p>
            </div>
            <button class="hc-btn secondary" type="submit">{{ $u['dane_przycisk'] }}</button>
        </form>
    </section>

    <section class="hc-card hc-panel-card" aria-labelledby="haslo-tytul">
        <h2 id="haslo-tytul" class="hc-h3">{{ $u['haslo_tytul'] }}</h2>
        <form class="hc-form" method="post" action="/panel/ustawienia/haslo" novalidate>
            @csrf
            <input type="email" value="{{ $partner->email }}" autocomplete="username" hidden>
            @include('partners::partials.field', ['bag' => 'haslo', 'id' => 'ust-obecne-haslo', 'name' => 'current_password', 'password' => true, 'label' => $u['obecne_haslo'], 'autocomplete' => 'current-password'])
            @include('partners::partials.field', ['bag' => 'haslo', 'id' => 'ust-nowe-haslo', 'name' => 'password', 'password' => true, 'label' => $u['nowe_haslo'], 'hint' => $u['nowe_haslo_podpowiedz'], 'autocomplete' => 'new-password', 'attrs' => 'minlength="8"'])
            <button class="hc-btn secondary" type="submit">{{ $u['haslo_przycisk'] }}</button>
        </form>
    </section>

    <section class="hc-card hc-panel-card" aria-labelledby="newsletter-tytul">
        <h2 id="newsletter-tytul" class="hc-h3">{{ $u['newsletter_tytul'] }}</h2>
        <form class="hc-form" method="post" action="/panel/ustawienia/newsletter">
            @csrf
            <label class="hc-check"><input id="ust-newsletter" name="newsletter" type="checkbox" value="1" @checked($partner->newsletter_consent_at !== null)><span>{{ $u['newsletter_pole'] }}</span></label>
            <button class="hc-btn secondary" type="submit">{{ $u['newsletter_przycisk'] }}</button>
        </form>
    </section>

    <section class="hc-card hc-panel-card" aria-labelledby="usuniecie-tytul">
        <h2 id="usuniecie-tytul" class="hc-h3">{{ $u['usuniecie_tytul'] }}</h2>
        @if ($partner->deletion_requested_at !== null)
            <p class="hc-body">{{ strtr($u['usuniecie_czeka'], ['{data}' => $partner->deletion_requested_at->timezone('Europe/Warsaw')->format('d.m.Y')]) }}</p>
        @else
            @php($deletionError = $errors->usuniecie->first('potwierdzenie'))
            <p class="hc-body">{{ $u['usuniecie_tekst'] }}</p>
            <form class="hc-form" method="post" action="/panel/ustawienia/usuniecie" novalidate>
                @csrf
                <div>
                    <label class="hc-check"><input id="ust-usuniecie" name="potwierdzenie" type="checkbox" value="1" required @if ($deletionError) aria-invalid="true" aria-describedby="ust-usuniecie-blad" autofocus @endif><span>{{ $u['usuniecie_pole'] }}</span></label>
                    @if ($deletionError)
                        <p class="hc-error" id="ust-usuniecie-blad">@icon('circle-alert')<span>{{ $deletionError }}</span></p>
                    @endif
                </div>
                <button class="hc-btn secondary" type="submit">{{ $u['usuniecie_przycisk'] }}</button>
            </form>
        @endif
    </section>
@endsection
