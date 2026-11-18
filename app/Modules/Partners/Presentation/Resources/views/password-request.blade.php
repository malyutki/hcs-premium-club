@extends('partners::layout', ['title' => $t['haslo']['tytul'], 'narrow' => true])

@section('main')
    <section class="hc-card hc-panel-card" aria-labelledby="haslo-tytul">
        <h1 id="haslo-tytul" class="hc-h2">{{ $t['haslo']['tytul'] }}</h1>
        <p class="hc-body">{{ $t['haslo']['wstep'] }}</p>
        <form class="hc-form" method="post" action="/panel/haslo" novalidate>
            @csrf
            @include('partners::partials.field', ['bag' => 'haslo', 'id' => 'haslo-email', 'name' => 'email', 'type' => 'email', 'label' => $t['logowanie']['email'], 'value' => old('email'), 'autocomplete' => 'email', 'attrs' => 'inputmode="email" maxlength="255"'])
            <button class="hc-btn primary hc-btn-block" type="submit">{{ $t['haslo']['przycisk'] }}</button>
        </form>
        <p class="hc-small hc-panel-links"><a class="hc-link" href="/panel">{{ $t['haslo']['powrot'] }}</a></p>
    </section>
@endsection
