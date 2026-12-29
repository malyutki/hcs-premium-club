@extends('office::layout', ['title' => $t['nowy_partner']['tytul']])

@php
    $n = $t['nowy_partner'];
    $bag = 'nowy';
    $zawodError = $errors->getBag($bag)->first('zawod');
@endphp

@section('main')
    <p class="hc-small"><a class="hc-link" href="/biuro/partnerzy">{{ $t['partnerzy']['powrot'] }}</a></p>
    <div class="hc-panel-head">
        <h1 class="hc-h1">{{ $n['tytul'] }}</h1>
        <p class="hc-body">{{ $n['wstep'] }}</p>
    </div>

    <section class="hc-card hc-panel-card" aria-label="{{ $n['tytul'] }}">
        <form class="hc-form" method="post" action="/biuro/partnerzy/nowy" novalidate data-submit-once>
            @csrf
            @include('office::partials.field', ['bag' => $bag, 'id' => 'nowy-imie', 'name' => 'imie', 'label' => $n['imie'], 'value' => old('imie'), 'autocomplete' => 'off', 'attrs' => 'maxlength="120"'])
            @include('office::partials.field', ['bag' => $bag, 'id' => 'nowy-nazwisko', 'name' => 'nazwisko', 'label' => $n['nazwisko'], 'value' => old('nazwisko'), 'autocomplete' => 'off', 'attrs' => 'maxlength="120"'])
            @include('office::partials.field', ['bag' => $bag, 'id' => 'nowy-email', 'name' => 'email', 'type' => 'email', 'label' => $t['profil']['email'], 'hint' => $n['email_podpowiedz'], 'value' => old('email'), 'autocomplete' => 'off', 'attrs' => 'maxlength="255"'])
            <div class="hc-field">
                <label for="nowy-zawod">{{ $t['profil']['zawod'] }}</label>
                <select id="nowy-zawod" name="zawod" required @if ($zawodError) aria-invalid="true" aria-describedby="nowy-zawod-blad" @endif>
                    <option value="">{{ $n['wybierz'] }}</option>
                    @foreach (\App\Modules\Partners\Domain\Partner::PROFESSIONS as $zawod)
                        <option value="{{ $zawod }}" @selected(old('zawod') === $zawod)>{{ $zawod }}</option>
                    @endforeach
                </select>
                @if ($zawodError)
                    <p class="hc-error" id="nowy-zawod-blad">@icon('circle-alert')<span>{{ $zawodError }}</span></p>
                @endif
            </div>
            @include('office::partials.field', ['bag' => $bag, 'id' => 'nowy-profil', 'name' => 'profil_url', 'type' => 'url', 'required' => false, 'label' => $n['profil_url'], 'hint' => $n['profil_url_podpowiedz'], 'value' => old('profil_url'), 'autocomplete' => 'off', 'attrs' => 'maxlength="2048" inputmode="url"'])
            @include('office::partials.field', ['bag' => $bag, 'id' => 'nowy-telefon', 'name' => 'telefon', 'type' => 'tel', 'required' => false, 'label' => $n['telefon'], 'value' => old('telefon'), 'autocomplete' => 'off', 'attrs' => 'maxlength="32"'])
            @include('office::partials.assign-code-fields', ['bag' => $bag, 'label' => $n['kod'], 'required' => false, 'value' => old('kod', $code)])
            <button class="hc-btn primary" type="submit">{{ $n['przycisk'] }}</button>
        </form>
    </section>
@endsection
