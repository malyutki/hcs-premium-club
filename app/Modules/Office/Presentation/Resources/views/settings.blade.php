@extends('office::layout', ['title' => $t['ustawienia']['tytul']])

@php
    $u = $t['ustawienia'];
    $field = static fn (string $name): array => ['bag' => 'ustawienia', 'id' => 'ust-' . str_replace('_', '-', $name), 'name' => $name, 'label' => $u[$name], 'value' => old($name, $values[$name])];
    $updated = $shopCodesUpdatedAt !== null ? \Illuminate\Support\Carbon::parse($shopCodesUpdatedAt)->timezone('Europe/Warsaw')->format('d.m.Y H:i') : $u['shop_codes_nigdy'];
@endphp

@section('main')
    <div class="hc-panel-head">
        <h1 class="hc-h1">{{ $u['tytul'] }}</h1>
        <p class="hc-body">{{ $u['wstep'] }}</p>
    </div>

    <form class="hc-office-settings" method="post" action="/biuro/ustawienia" novalidate>
        @csrf
        <section class="hc-card hc-panel-card" aria-labelledby="ust-identyfikator">
            <h2 id="ust-identyfikator" class="hc-h3">{{ $u['identyfikator_tytul'] }}</h2>
            @include('office::partials.field', $field('identifier_prefix') + ['hint' => $u['identifier_prefix_podpowiedz'], 'attrs' => 'maxlength="9" autocapitalize="characters"'])
            @include('office::partials.field', $field('identifier_past_prefixes') + ['hint' => $u['identifier_past_prefixes_podpowiedz'], 'multiline' => true, 'required' => false])
        </section>

        <section class="hc-card hc-panel-card" aria-labelledby="ust-kod">
            <h2 id="ust-kod" class="hc-h3">{{ $u['kod_tytul'] }}</h2>
            <div class="hc-office-pair">
                @include('office::partials.field', $field('code_min') + ['type' => 'number', 'attrs' => 'min="1" max="32" inputmode="numeric"'])
                @include('office::partials.field', $field('code_max') + ['type' => 'number', 'attrs' => 'min="1" max="32" inputmode="numeric"'])
            </div>
            @include('office::partials.field', $field('code_pattern') + ['hint' => $u['code_pattern_podpowiedz'], 'attrs' => 'maxlength="255" spellcheck="false"'])
        </section>

        <section class="hc-card hc-panel-card" aria-labelledby="ust-regulamin">
            <h2 id="ust-regulamin" class="hc-h3">{{ $u['regulamin_tytul'] }}</h2>
            @include('office::partials.field', $field('regulamin_version') + ['hint' => $u['regulamin_version_podpowiedz'], 'attrs' => 'maxlength="64"'])
            @include('office::partials.field', $field('biuro_email') + ['type' => 'email', 'required' => false, 'attrs' => 'maxlength="255" inputmode="email"'])
        </section>

        <section class="hc-card hc-panel-card" aria-labelledby="ust-sklep">
            <h2 id="ust-sklep" class="hc-h3">{{ $u['sklep_tytul'] }}</h2>
            <p class="hc-small">{{ strtr($u['shop_codes_stan'], ['{liczba}' => $shopCodesCount, '{data}' => $updated]) }}</p>
            @include('office::partials.field', $field('shop_codes') + ['hint' => $u['shop_codes_podpowiedz'], 'multiline' => true, 'rows' => 10, 'required' => false, 'attrs' => 'spellcheck="false"'])
        </section>

        <section class="hc-card hc-panel-card" aria-labelledby="ust-program">
            <h2 id="ust-program" class="hc-h3">{{ $u['program_tytul'] }}</h2>
            <p class="hc-small" id="ust-emaile-podpowiedz">{{ $u['emaile_programu_podpowiedz'] }}</p>
            @include('office::partials.check', ['bag' => 'ustawienia', 'id' => 'ust-emaile-programu', 'name' => 'emaile_programu', 'label' => $u['emaile_programu'], 'checked' => $errors->getBag('ustawienia')->any() ? (bool) old('emaile_programu') : (bool) $values['emaile_programu']])
            <div class="hc-field">
                <label for="ust-ranking-dzien">{{ $u['ranking_dzien'] }}</label>
                <select id="ust-ranking-dzien" name="ranking_dzien">
                    @foreach ($u['dni'] as $day => $name)
                        <option value="{{ $day }}" @selected((string) old('ranking_dzien', $values['ranking_dzien']) === (string) $day)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            @include('office::partials.field', $field('faktura_instrukcja') + ['hint' => $u['faktura_instrukcja_podpowiedz'], 'multiline' => true, 'rows' => 4, 'attrs' => 'maxlength="2000"'])
        </section>

        <button class="hc-btn primary" type="submit">{{ $u['zapisz'] }}</button>
    </form>
@endsection
