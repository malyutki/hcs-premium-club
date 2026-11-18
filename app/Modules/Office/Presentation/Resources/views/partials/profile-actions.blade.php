{{-- Działania Biura przy profilu: $partner, $wroc (adres powrotu w /biuro); opcjonalnie $withClose. --}}
@php
    $p = $t['profil'];
    $id = $partner->getKey();
    $status = $partner->profile_status->value;
    $inQueue = in_array($status, ['nowy', 'dopytanie'], true);
    $canApprove = in_array($status, ['nowy', 'dopytanie', 'odrzucony'], true) && ! $partner->excluded;
    $rejectBag = 'odrzuc_' . $id;
    $askBag = 'dopytaj_' . $id;
@endphp
<div class="hc-office-actions-block">
    @if ($canApprove)
        <form class="hc-office-inline" method="post" action="/biuro/partnerzy/{{ $id }}/zatwierdz">
            @csrf
            <input type="hidden" name="wroc" value="{{ $wroc }}">
            @if ($partner->hasVerifiedEmail())
                <button class="hc-btn primary" type="submit">{{ $p['zatwierdz'] }}</button>
                <p class="hc-small">{{ $p['zatwierdz_podpowiedz'] }}</p>
            @else
                <button class="hc-btn secondary" type="submit" disabled>{{ $p['zatwierdz'] }}</button>
                <p class="hc-small">{{ $p['zatwierdz_niepotwierdzony'] }}</p>
            @endif
        </form>
    @endif

    @if ($inQueue)
        <details class="hc-panel-details" @if ($errors->getBag($rejectBag)->any()) open @endif>
            <summary>{{ $p['odrzuc'] }}</summary>
            <form class="hc-form" method="post" action="/biuro/partnerzy/{{ $id }}/odrzuc" novalidate>
                @csrf
                <input type="hidden" name="wroc" value="{{ $wroc }}">
                @include('office::partials.field', ['bag' => $rejectBag, 'id' => 'odrzuc-' . $id, 'name' => 'powod', 'multiline' => true, 'label' => $p['odrzuc_pole'], 'value' => $errors->getBag($rejectBag)->any() ? old('powod') : '', 'attrs' => 'maxlength="2000"'])
                <button class="hc-btn secondary" type="submit">{{ $p['odrzuc_przycisk'] }}</button>
            </form>
        </details>
        <details class="hc-panel-details" @if ($errors->getBag($askBag)->any()) open @endif>
            <summary>{{ $p['dopytaj'] }}</summary>
            <form class="hc-form" method="post" action="/biuro/partnerzy/{{ $id }}/dopytaj" novalidate>
                @csrf
                <input type="hidden" name="wroc" value="{{ $wroc }}">
                @include('office::partials.field', ['bag' => $askBag, 'id' => 'dopytaj-' . $id, 'name' => 'wiadomosc', 'multiline' => true, 'label' => $p['dopytaj_pole'], 'value' => $errors->getBag($askBag)->any() ? old('wiadomosc') : '', 'attrs' => 'maxlength="2000"'])
                <button class="hc-btn secondary" type="submit">{{ $p['dopytaj_przycisk'] }}</button>
            </form>
        </details>
    @endif

    <details class="hc-panel-details" @if ($errors->getBag('notatka_' . $id)->any()) open @endif>
        <summary>{{ $p['notatka'] }}</summary>
        <form class="hc-form" method="post" action="/biuro/partnerzy/{{ $id }}/notatka" novalidate>
            @csrf
            <input type="hidden" name="wroc" value="{{ $wroc }}">
            @include('office::partials.field', ['bag' => 'notatka_' . $id, 'id' => 'notatka-' . $id, 'name' => 'notatka', 'multiline' => true, 'required' => false, 'label' => $p['notatka'], 'value' => $partner->office_note, 'attrs' => 'maxlength="2000"'])
            <button class="hc-btn secondary" type="submit">{{ $p['notatka_przycisk'] }}</button>
        </form>
    </details>

    <details class="hc-panel-details">
        <summary>{{ $p['wykluczenie'] }}</summary>
        <form class="hc-form" method="post" action="/biuro/partnerzy/{{ $id }}/wykluczenie">
            @csrf
            <input type="hidden" name="wroc" value="{{ $wroc }}">
            <label class="hc-check"><input id="wykluczenie-{{ $id }}" name="wykluczenie" type="checkbox" value="1" @checked($partner->excluded)><span>{{ $p['wykluczenie_pole'] }}</span></label>
            <p class="hc-small">{{ $p['wykluczenie_podpowiedz'] }}</p>
            <button class="hc-btn secondary" type="submit">{{ $p['wykluczenie_przycisk'] }}</button>
        </form>
    </details>

    @if (($withClose ?? false) && $status !== 'zamkniety')
        <details class="hc-panel-details" @if ($errors->getBag('zamknij_' . $id)->any()) open @endif>
            <summary>{{ $p['zamknij'] }}</summary>
            <form class="hc-form" method="post" action="/biuro/partnerzy/{{ $id }}/zamknij" novalidate>
                @csrf
                <input type="hidden" name="wroc" value="{{ $wroc }}">
                <p class="hc-small">{{ $p['zamknij_tekst'] }}</p>
                @include('office::partials.check', ['bag' => 'zamknij_' . $id, 'id' => 'zamknij-' . $id, 'name' => 'potwierdzenie', 'label' => $p['zamknij_pole']])
                <button class="hc-btn secondary" type="submit">{{ $p['zamknij_przycisk'] }}</button>
            </form>
        </details>
    @endif
</div>
