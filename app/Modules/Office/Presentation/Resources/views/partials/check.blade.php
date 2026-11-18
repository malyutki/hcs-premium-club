{{-- Pole wyboru z błędem z serwera: $id, $name, $label, $bag; opcjonalnie $checked, $value. --}}
@php($checkError = $errors->getBag($bag ?? 'default')->first($name))
<div>
    <label class="hc-check"><input id="{{ $id }}" name="{{ $name }}" type="checkbox" value="{{ $value ?? '1' }}" @checked($checked ?? false) @if ($checkError) aria-invalid="true" aria-describedby="{{ $id }}-blad" autofocus @endif><span>{{ $label }}</span></label>
    @if ($checkError)
        <p class="hc-error" id="{{ $id }}-blad">@icon('circle-alert')<span>{{ $checkError }}</span></p>
    @endif
</div>
