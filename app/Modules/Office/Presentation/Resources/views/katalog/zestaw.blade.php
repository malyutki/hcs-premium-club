@extends('office::layout', ['title' => $bundle === null ? $t['katalog']['zestaw_nowy'] : strtr($t['katalog']['zestaw_tytul'], ['{nazwa}' => $bundle->shop_reference]), 'narrow' => true])

@php
    $k = $t['katalog'];
    $items = $bundle?->items->keyBy('product_id');
    $failed = $errors->getBag('zestaw')->any();
@endphp

@section('main')
    <p class="hc-small"><a class="hc-link" href="/biuro/katalog">{{ $k['powrot'] }}</a></p>
    <h1 class="hc-h1">{{ $bundle === null ? $k['zestaw_nowy'] : strtr($k['zestaw_tytul'], ['{nazwa}' => $bundle->shop_reference]) }}</h1>

    <form class="hc-form hc-card hc-panel-card" method="post" action="/biuro/katalog/zestaw" novalidate>
        @csrf
        @include('office::partials.field', ['bag' => 'zestaw', 'id' => 'zestaw-pozycja', 'name' => 'zestaw', 'label' => $k['zestaw_pole'], 'hint' => $k['zestaw_podpowiedz'], 'value' => old('zestaw', $reference), 'attrs' => 'maxlength="160" spellcheck="false" autocapitalize="none"'])
        <fieldset>
            <legend class="hc-h3">{{ $k['zestaw_sklad'] }}</legend>
            @foreach ($products as $product)
                @php($item = $items?->get($product->getKey()))
                <div class="hc-office-pair">
                    @include('office::partials.field', ['bag' => 'zestaw', 'errorKey' => 'ilosc.' . $product->getKey(), 'id' => 'zestaw-ilosc-' . $product->getKey(), 'name' => 'ilosc[' . $product->getKey() . ']', 'label' => strtr($k['zestaw_ilosc'], ['{produkt}' => $product->name]), 'required' => false, 'value' => $failed ? old('ilosc.' . $product->getKey()) : ($item?->quantity ?? ''), 'attrs' => 'inputmode="numeric" maxlength="3"'])
                    @include('office::partials.check', ['bag' => 'zestaw', 'id' => 'zestaw-gratis-' . $product->getKey(), 'name' => 'gratis[' . $product->getKey() . ']', 'label' => $k['zestaw_gratis'], 'checked' => $failed ? (bool) old('gratis.' . $product->getKey()) : (bool) $item?->is_gift])
                </div>
            @endforeach
        </fieldset>
        <button class="hc-btn primary" type="submit">{{ $k['zapisz'] }}</button>
    </form>
@endsection
