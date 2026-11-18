@extends('partners::layout', ['title' => $t['logowanie']['przycisk'], 'narrow' => true])

@section('main')
    <section class="hc-card hc-panel-card" aria-labelledby="logowanie-tytul">
        <h1 id="logowanie-tytul" class="hc-h2">{{ $t['logowanie']['tytul'] }}</h1>
        <p class="hc-body">{{ $t['logowanie']['wstep'] }}</p>
        <form class="hc-form" method="post" action="/panel/logowanie" novalidate>
            @csrf
            @include('partners::partials.field', ['bag' => 'logowanie', 'id' => 'log-email', 'name' => 'email', 'type' => 'email', 'label' => $t['logowanie']['email'], 'value' => old('email'), 'autocomplete' => 'username', 'attrs' => 'inputmode="email" maxlength="255"'])
            @include('partners::partials.field', ['bag' => 'logowanie', 'id' => 'log-haslo', 'name' => 'password', 'password' => true, 'label' => $t['logowanie']['haslo'], 'autocomplete' => 'current-password'])
            <button class="hc-btn primary hc-btn-block" type="submit">{{ $t['logowanie']['przycisk'] }}</button>
        </form>
        <p class="hc-small hc-panel-links">
            <a class="hc-link" href="/panel/haslo">{{ $t['logowanie']['nie_pamietasz'] }}</a>
        </p>
        <p class="hc-small hc-panel-links">{{ $t['logowanie']['bez_konta'] }} <a class="hc-link" href="/rejestracja">{{ $t['logowanie']['zaloz'] }}</a></p>
    </section>
@endsection
