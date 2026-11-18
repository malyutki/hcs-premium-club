@extends('partners::layout', ['title' => $t['zablokowany']['tytul'], 'narrow' => true])

@section('main')
    <section class="hc-card hc-panel-card" aria-labelledby="zablokowany-tytul">
        <h1 id="zablokowany-tytul" class="hc-h2">{{ $t['zablokowany']['tytul'] }}</h1>
        <p class="hc-body">{{ $t['zablokowany']['tekst'] }}</p>
        <dl class="hc-panel-contact">
            <dt>{{ $t['zablokowany']['telefon'] }}</dt>
            <dd><a href="tel:+48531198828">{{ $t['stopka']['telefon'] }}</a></dd>
            <dt>{{ $t['zablokowany']['email'] }}</dt>
            <dd><a href="mailto:{{ $t['stopka']['email'] }}">{{ $t['stopka']['email'] }}</a></dd>
        </dl>
    </section>
@endsection
