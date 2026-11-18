@extends('partners::layout', ['title' => $t['rozliczenia']['tytul'], 'narrow' => true])

@php($r = $t['rozliczenia'])

@section('main')
    <section class="hc-card hc-panel-card" aria-labelledby="rozliczenia-tytul">
        <h1 id="rozliczenia-tytul" class="hc-h2">{{ $r['tytul'] }}</h1>
        <p class="hc-body">{{ $r['wstep'] }}</p>
        <form class="hc-form" method="post" action="/panel/rozliczenia" novalidate>
            @csrf
            @include('partners::partials.field', ['bag' => 'rozliczenia', 'id' => 'roz-nip', 'name' => 'nip', 'label' => $r['nip'], 'hint' => $r['nip_podpowiedz'], 'value' => old('nip', $billing->nip), 'attrs' => 'inputmode="numeric" maxlength="32"'])
            @include('partners::partials.field', ['bag' => 'rozliczenia', 'id' => 'roz-firma', 'name' => 'nazwa_firmy', 'label' => $r['nazwa_firmy'], 'value' => old('nazwa_firmy', $billing->nazwa_firmy), 'autocomplete' => 'organization', 'attrs' => 'maxlength="255"'])
            @include('partners::partials.field', ['bag' => 'rozliczenia', 'id' => 'roz-faktura', 'name' => 'adres_faktury', 'label' => $r['adres_faktury'], 'value' => old('adres_faktury', $billing->adres_faktury), 'multiline' => true, 'attrs' => 'maxlength="1000"'])
            @include('partners::partials.field', ['bag' => 'rozliczenia', 'id' => 'roz-wysylka', 'name' => 'adres_wysylki', 'label' => $r['adres_wysylki'], 'hint' => $r['adres_wysylki_podpowiedz'], 'value' => old('adres_wysylki', $billing->adres_wysylki), 'multiline' => true, 'attrs' => 'maxlength="1000"'])
            <button class="hc-btn primary" type="submit">{{ $r['przycisk'] }}</button>
        </form>
    </section>
@endsection
