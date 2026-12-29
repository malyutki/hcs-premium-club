{{-- Kod przypisywany przez Biuro: $bag, $shopCodes (kody ze sklepu bez konta), $value, $required, $label. --}}
@php($k = $t['kody'])
@include('office::partials.field', ['bag' => $bag, 'id' => 'przypisz-kod', 'name' => 'kod', 'label' => $label, 'required' => $required, 'value' => $value,
    'hint' => $k['przypisz_podpowiedz'] . ($shopCodes->isNotEmpty() ? ' ' . strtr($k['przypisz_ze_sklepu'], ['{kody}' => $shopCodes->implode(', ')]) : ''),
    'autocomplete' => 'off', 'attrs' => 'maxlength="32" autocapitalize="characters" spellcheck="false" list="przypisz-kod-lista"'])
<datalist id="przypisz-kod-lista">
    @foreach ($shopCodes as $shopCode)
        <option value="{{ $shopCode }}"></option>
    @endforeach
</datalist>
@include('office::partials.check', ['bag' => $bag, 'id' => 'przypisz-potwierdzenie', 'name' => 'potwierdzenie', 'value' => '1', 'label' => $k['przypisz_potwierdzenie'], 'checked' => old('potwierdzenie') === '1'])
