{{-- Formularz kodu dla pacjentów ze sprawdzaniem na żywo (panel.js, GET /panel/kod/sprawdz). $label, $button, $primary, $value. --}}
<form class="hc-form hc-panel-code-form" method="post" action="/panel/kod" novalidate>
    @csrf
    @include('partners::partials.field', [
        'bag' => 'kod',
        'id' => 'kod',
        'name' => 'kod',
        'label' => $label,
        'hint' => $codeRules,
        'value' => old('kod', $value ?? ''),
        'status' => true,
        'autocomplete' => 'off',
        'attrs' => 'autocapitalize="characters" spellcheck="false" maxlength="' . (int) $codeMax . '" data-code-check data-url="/panel/kod/sprawdz" data-messages="' . e(json_encode($codeMessages, JSON_UNESCAPED_UNICODE)) . '"',
    ])
    <button class="hc-btn {{ ($primary ?? false) ? 'primary' : 'secondary' }}" type="submit">{{ $button }}</button>
</form>
