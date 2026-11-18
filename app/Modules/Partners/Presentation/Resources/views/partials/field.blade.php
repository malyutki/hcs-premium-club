{{--
    Pole formularza Panelu, jak na landingu: etykieta, podpowiedź przed polem, błąd z serwera powiązany przez aria-describedby.
    $id, $name, $label; opcjonalnie $bag, $type, $value, $hint, $autocomplete, $multiline, $password, $required, $attrs, $status.
--}}
@php
    $bag = $bag ?? 'default';
    $error = $errors->getBag($bag)->first($name);
    $type = $type ?? 'text';
    $required = $required ?? true;
    $described = trim(implode(' ', array_filter([
        isset($hint) ? $id . '-podpowiedz' : null,
        ($status ?? false) ? $id . '-stan' : null,
        $error ? $id . '-blad' : null,
    ])));
    $common = 'id="' . e($id) . '" name="' . e($name) . '"'
        . ($required ? ' required' : '')
        . (isset($autocomplete) ? ' autocomplete="' . e($autocomplete) . '"' : '')
        . ($described !== '' ? ' aria-describedby="' . e($described) . '"' : '')
        . ($error ? ' aria-invalid="true" autofocus' : '')
        . (isset($attrs) ? ' ' . $attrs : '');
@endphp
<div class="hc-field">
    <label for="{{ $id }}">{{ $label }}</label>
    @isset($hint)
        <p class="hc-small" id="{{ $id }}-podpowiedz">{{ $hint }}</p>
    @endisset
    @if ($multiline ?? false)
        <textarea {!! $common !!} rows="3">{{ $value ?? '' }}</textarea>
    @elseif ($password ?? false)
        <div class="hc-password">
            <input {!! $common !!} type="password">
            <button type="button" aria-label="{{ $t['logowanie']['pokaz_haslo'] }}" aria-pressed="false" data-password-toggle data-label-show="{{ $t['logowanie']['pokaz_haslo'] }}" data-label-hide="{{ $t['logowanie']['ukryj_haslo'] }}">
                <span data-eye>@icon('eye')</span>
                <span data-eye-off hidden>@icon('eye-off')</span>
            </button>
        </div>
    @else
        <input {!! $common !!} type="{{ $type }}" value="{{ $value ?? '' }}">
    @endif
    @if ($status ?? false)
        <p class="hc-code-status" id="{{ $id }}-stan" aria-live="polite" data-code-status></p>
    @endif
    @if ($error)
        <p class="hc-error" id="{{ $id }}-blad">@icon('circle-alert')<span>{{ $error }}</span></p>
    @endif
</div>
