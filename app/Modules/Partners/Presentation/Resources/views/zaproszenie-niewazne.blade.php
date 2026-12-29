@extends('partners::layout', ['title' => $t['zaproszenie']['niewazne_tytul'], 'narrow' => true])

@section('main')
    <section class="hc-card hc-panel-card" aria-labelledby="zaproszenie-tytul">
        <h1 id="zaproszenie-tytul" class="hc-h2">{{ $t['zaproszenie']['niewazne_tytul'] }}</h1>
        <p class="hc-body">{{ $t['zaproszenie']['niewazne'] }}</p>
        <p><a class="hc-btn secondary" href="/panel">{{ $t['zaproszenie']['do_logowania'] }}</a></p>
    </section>
@endsection
