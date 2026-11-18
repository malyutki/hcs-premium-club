@extends('office::layout', ['title' => $t['logowanie']['kod_tytul'], 'narrow' => true])

@section('main')
    <section class="hc-card hc-panel-card" aria-labelledby="kod-tytul">
        <h1 id="kod-tytul" class="hc-h2">{{ $t['logowanie']['kod_tytul'] }}</h1>
        <p class="hc-body">{{ strtr($t['logowanie']['kod_wstep'], ['{email}' => $email]) }}</p>
        <form class="hc-form" method="post" action="/biuro/kod" novalidate>
            @csrf
            @include('office::partials.field', ['bag' => 'kod', 'id' => 'biuro-kod', 'name' => 'kod', 'label' => $t['logowanie']['kod'], 'autocomplete' => 'one-time-code', 'attrs' => 'inputmode="numeric" pattern="[0-9]*" maxlength="6"'])
            <button class="hc-btn primary hc-btn-block" type="submit">{{ $t['logowanie']['kod_przycisk'] }}</button>
        </form>
        <div class="hc-office-actions">
            <form method="post" action="/biuro/kod/wyslij">
                @csrf
                <button class="hc-btn secondary" type="submit">{{ $t['logowanie']['kod_nowy'] }}</button>
            </form>
            <form method="post" action="/biuro/wyloguj">
                @csrf
                <button class="hc-office-linkbtn" type="submit">{{ $t['logowanie']['anuluj'] }}</button>
            </form>
        </div>
    </section>
@endsection
