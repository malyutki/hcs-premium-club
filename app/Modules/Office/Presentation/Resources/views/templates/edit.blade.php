@extends('office::layout', ['title' => $label])

@php($s = $t['szablony'])

@section('main')
    <p class="hc-small"><a class="hc-link" href="/biuro/szablony">{{ $s['powrot'] }}</a></p>
    <div class="hc-panel-head">
        <h1 class="hc-h1">{{ $label }}</h1>
        <p class="hc-body">{{ $s['wstep'] }}</p>
    </div>

    <div class="hc-office-columns">
        <section class="hc-card hc-panel-card" aria-labelledby="edycja-tytul">
            <div class="hc-panel-card-head">
                <h2 id="edycja-tytul" class="hc-h3">{{ $s['edytuj'] }}</h2>
                <span class="hc-badge">{{ $overridden ? $s['zmieniony'] : $s['domyslny'] }}</span>
            </div>
            <form class="hc-form" method="post" action="/biuro/szablony/{{ $key }}" novalidate>
                @csrf
                @include('office::partials.field', ['bag' => 'szablon', 'id' => 'szablon-temat', 'name' => 'temat', 'label' => $s['temat'], 'value' => old('temat', $subject), 'attrs' => 'maxlength="255"'])
                @include('office::partials.field', ['bag' => 'szablon', 'id' => 'szablon-tresc', 'name' => 'tresc', 'label' => $s['tresc'], 'multiline' => true, 'rows' => 16, 'value' => old('tresc', $body), 'attrs' => 'maxlength="20000"'])
                <div class="hc-office-actions">
                    <button class="hc-btn primary" type="submit" name="akcja" value="zapisz">{{ $s['zapisz'] }}</button>
                    <button class="hc-btn secondary" type="submit" name="akcja" value="podglad">{{ $s['podglad_przycisk'] }}</button>
                </div>
            </form>
            @if ($overridden)
                <form method="post" action="/biuro/szablony/{{ $key }}/domyslny">
                    @csrf
                    <button class="hc-office-linkbtn" type="submit">{{ $s['przywroc'] }}</button>
                </form>
            @endif
        </section>

        <div class="hc-panel-side">
            <section class="hc-card hc-panel-card" aria-labelledby="znaczniki-tytul">
                <h2 id="znaczniki-tytul" class="hc-h3">{{ $s['znaczniki'] }}</h2>
                <dl class="hc-office-data">
                    @foreach ($s['znaczniki_opis'] as $placeholder => $description)
                        <dt><code>{{ '{' . $placeholder . '}' }}</code></dt>
                        <dd>{{ $description }}</dd>
                    @endforeach
                </dl>
            </section>
            <section class="hc-card hc-panel-card" aria-labelledby="podglad-tytul">
                <h2 id="podglad-tytul" class="hc-h3">{{ $s['podglad'] }}</h2>
                <p class="hc-small">{{ ($unsaved ?? false) ? $s['podglad_niezapisany'] : $s['podglad_opis'] }}</p>
                <p class="hc-office-preview-subject"><strong>{{ $s['temat'] }}:</strong> {{ $preview->subject }}</p>
                <pre class="hc-office-preview">{{ $preview->body }}</pre>
            </section>
        </div>
    </div>
@endsection
