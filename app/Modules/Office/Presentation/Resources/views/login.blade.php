@extends('office::layout', ['title' => $t['logowanie']['przycisk'], 'narrow' => true])

@section('main')
    <section class="hc-card hc-panel-card" aria-labelledby="logowanie-tytul">
        <h1 id="logowanie-tytul" class="hc-h2">{{ $t['logowanie']['tytul'] }}</h1>
        <p class="hc-body">{{ $t['logowanie']['wstep'] }}</p>
        <form class="hc-form" method="post" action="/biuro/logowanie" novalidate>
            @csrf
            @include('office::partials.field', ['bag' => 'logowanie', 'id' => 'biuro-email', 'name' => 'email', 'type' => 'email', 'label' => $t['logowanie']['email'], 'value' => old('email'), 'autocomplete' => 'username', 'attrs' => 'inputmode="email" maxlength="255"'])
            @include('office::partials.field', ['bag' => 'logowanie', 'id' => 'biuro-haslo', 'name' => 'password', 'password' => true, 'label' => $t['logowanie']['haslo'], 'autocomplete' => 'current-password'])
            <button class="hc-btn primary hc-btn-block" type="submit">{{ $t['logowanie']['przycisk'] }}</button>
        </form>
    </section>
@endsection
