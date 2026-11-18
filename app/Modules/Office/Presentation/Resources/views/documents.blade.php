@extends('office::layout', ['title' => $t['dokumenty']['tytul']])

@php
    $dk = $t['dokumenty'];
@endphp

@section('main')
    <div class="hc-panel-head">
        <h1 class="hc-h1">{{ $dk['tytul'] }}</h1>
        <p class="hc-body">{{ $dk['wstep'] }}</p>
    </div>

    <ul class="hc-office-cards">
        @foreach ($slots as $slot)
            @php
                $document = $documents->get($slot->value);
                $bag = 'dokument_' . $slot->value;
                $placeholder = in_array($slot->value, ['zasady_wspolpracy', 'zasady_finansowe', 'symulacja_zysku'], true);
            @endphp
            <li class="hc-card hc-panel-card" id="{{ $slot->value }}">
                <h2 class="hc-h3">{{ $dk['miejsca'][$slot->value] }}</h2>
                @if ($document !== null)
                    <p class="hc-small">{{ strtr($dk['obecny'], [
                        '{plik}' => $document->original_name,
                        '{wersja}' => $document->version_label,
                        '{data}' => $document->updated_at?->timezone('Europe/Warsaw')->format('d.m.Y H:i'),
                        '{kto}' => $document->uploader?->name ?? $dk['kto_konsola'],
                    ]) }}</p>
                    <a class="hc-link" href="/biuro/dokumenty/{{ $slot->value }}/plik">{{ $dk['pobierz'] }}</a>
                @else
                    <p class="hc-small">{{ $placeholder ? $dk['czeka'] : $dk['brak'] }}</p>
                @endif
                <form class="hc-form" method="post" action="/biuro/dokumenty/{{ $slot->value }}" enctype="multipart/form-data" novalidate>
                    @csrf
                    @include('office::partials.field', ['bag' => $bag, 'id' => 'plik-' . $slot->value, 'name' => 'plik', 'type' => 'file', 'label' => $dk['plik'], 'attrs' => 'accept="application/pdf,.pdf"'])
                    @include('office::partials.field', ['bag' => $bag, 'id' => 'wersja-' . $slot->value, 'name' => 'wersja', 'label' => $dk['wersja'], 'hint' => $dk['wersja_podpowiedz'], 'value' => $errors->getBag($bag)->any() ? old('wersja') : ($document?->version_label ?? ''), 'attrs' => 'maxlength="64"'])
                    <button class="hc-btn secondary" type="submit">{{ $document !== null ? $dk['podmien'] : $dk['wgraj'] }}</button>
                </form>
            </li>
        @endforeach
    </ul>
@endsection
