@extends('office::layout', ['title' => $product->name])

@php
    $bb = $t['biblioteka'];
    $tagErrors = $errors->getBag('tagi')->any();
@endphp

@section('main')
    <div class="hc-panel-head">
        <p><a class="hc-link" href="/biuro/biblioteka">{{ $bb['powrot'] }}</a></p>
        <h1 class="hc-h1">{{ $product->name }}</h1>
        <p class="hc-small">{{ strtr($bb['stan'], ['{liczba}' => $files->count()]) }}</p>
    </div>

    <ul class="hc-office-cards">
        @foreach ($kinds as $kind)
            @php
                $file = $files->get($kind->value);
                $bag = 'plik_' . $kind->value;
            @endphp
            <li class="hc-card hc-panel-card" id="{{ $kind->value }}">
                <h2 class="hc-h3">{{ $bb['rodzaje'][$kind->value] }}</h2>
                @if ($file !== null)
                    <p class="hc-small">{{ strtr($bb['obecny'], [
                        '{plik}' => $file->original_name,
                        '{wersja}' => $file->version_label,
                        '{data}' => $file->updated_at?->timezone('Europe/Warsaw')->format('d.m.Y H:i'),
                        '{kto}' => $file->uploader?->name ?? $bb['kto_konsola'],
                    ]) }}</p>
                    <a class="hc-link" href="/biuro/biblioteka/{{ $product->shop_slug }}/{{ $kind->value }}/plik">{{ $bb['pobierz'] }}</a>
                @else
                    <p class="hc-small">{{ $bb['brak'] }}</p>
                @endif
                <form class="hc-form" method="post" action="/biuro/biblioteka/{{ $product->shop_slug }}/{{ $kind->value }}" enctype="multipart/form-data" novalidate>
                    @csrf
                    @include('office::partials.field', ['bag' => $bag, 'id' => 'plik-' . $kind->value, 'name' => 'plik', 'type' => 'file', 'label' => $bb['plik'], 'hint' => $bb['plik_podpowiedz'], 'attrs' => 'accept="application/pdf,.pdf"'])
                    @include('office::partials.field', ['bag' => $bag, 'id' => 'wersja-' . $kind->value, 'name' => 'wersja', 'label' => $bb['wersja'], 'hint' => $bb['wersja_podpowiedz'], 'value' => $errors->getBag($bag)->any() ? old('wersja') : ($file?->version_label ?? ''), 'attrs' => 'maxlength="64"'])
                    <button class="hc-btn secondary" type="submit">{{ $file !== null ? $bb['podmien'] : $bb['wgraj'] }}</button>
                </form>
                @if ($file !== null)
                    <form method="post" action="/biuro/biblioteka/{{ $product->shop_slug }}/{{ $kind->value }}/usun">
                        @csrf
                        <button class="hc-btn secondary" type="submit">{{ $bb['usun'] }}<span class="sr-only">: {{ strtr($bb['usun_opis'], ['{rodzaj}' => $bb['rodzaje'][$kind->value], '{produkt}' => $product->name]) }}</span></button>
                    </form>
                @endif
            </li>
        @endforeach
    </ul>

    <section class="hc-card hc-panel-card" id="tagi" aria-labelledby="tagi-tytul">
        <h2 id="tagi-tytul" class="hc-h3">{{ $bb['tagi_tytul'] }}</h2>
        <form class="hc-form" method="post" action="/biuro/biblioteka/{{ $product->shop_slug }}/tagi" novalidate>
            @csrf
            @include('office::partials.field', ['bag' => 'tagi', 'id' => 'tagi-pole', 'name' => 'tagi', 'label' => $bb['tagi'], 'hint' => $bb['tagi_podpowiedz'], 'required' => false, 'value' => $tagErrors ? old('tagi') : implode(', ', $product->tags()), 'attrs' => 'maxlength="500"'])
            <button class="hc-btn secondary" type="submit">{{ $bb['tagi_zapisz'] }}</button>
        </form>
    </section>
@endsection
