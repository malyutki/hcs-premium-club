{{-- Zatwierdzenie albo odesłanie propozycji kodu: $code (stan "proponowany"), $wroc.
     Po odhaczeniu któregokolwiek zadania zakładania kodu odesłania do poprawy już nie ma. --}}
@php
    $k = $t['kody'];
    $bag = 'popraw_' . $code->getKey();
    $inSetup = \App\Modules\Office\Domain\OfficeTask::setupInProgress($code);
    $automat = \App\Modules\Office\Domain\OfficeTask::setupIsAutomatic($code) ? '_automat' : '';
    $setupStarted = $inSetup && \App\Modules\Office\Domain\OfficeTask::setupStarted($code);
@endphp
<div class="hc-office-actions-block">
    @if ($setupStarted)
        <p class="hc-small">{{ $k['zakladany' . $automat] }}</p>
    @elseif ($inSetup)
        <p class="hc-small">{{ $k['w_sklepie' . $automat] }}</p>
    @else
        <form class="hc-office-inline" method="post" action="/biuro/kody/{{ $code->getKey() }}/zatwierdz">
            @csrf
            <input type="hidden" name="wroc" value="{{ $wroc }}">
            <button class="hc-btn primary" type="submit">{{ $k['zatwierdz'] }}</button>
        </form>
    @endif
    @unless ($setupStarted)
        <details class="hc-panel-details" @if ($errors->getBag($bag)->any()) open @endif>
            <summary>{{ $k['popraw'] }}</summary>
            <form class="hc-form" method="post" action="/biuro/kody/{{ $code->getKey() }}/popraw" novalidate>
                @csrf
                <input type="hidden" name="wroc" value="{{ $wroc }}">
                @include('office::partials.field', ['bag' => $bag, 'id' => 'popraw-' . $code->getKey(), 'name' => 'powod', 'multiline' => true, 'label' => $k['popraw_pole'], 'value' => $errors->getBag($bag)->any() ? old('powod') : '', 'attrs' => 'maxlength="2000"'])
                <button class="hc-btn secondary" type="submit">{{ $k['popraw_przycisk'] }}</button>
            </form>
        </details>
    @endunless
</div>
