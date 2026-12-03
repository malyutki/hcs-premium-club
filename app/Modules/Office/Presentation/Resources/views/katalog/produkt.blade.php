@extends('office::layout', ['title' => $product === null ? $t['katalog']['produkt_nowy'] : strtr($t['katalog']['produkt_tytul'], ['{nazwa}' => $product->name]), 'narrow' => true])

@php
    use App\Modules\Office\Presentation\Support\OfficeNumber;
    $k = $t['katalog'];
    $value = static fn (string $field, string $column, int $decimals): string => (string) old($field, OfficeNumber::format($product?->getAttribute($column), $decimals));
    $failed = $errors->getBag('produkt')->any();
@endphp

@section('main')
    <p class="hc-small"><a class="hc-link" href="/biuro/katalog">{{ $k['powrot'] }}</a></p>
    <h1 class="hc-h1">{{ $product === null ? $k['produkt_nowy'] : strtr($k['produkt_tytul'], ['{nazwa}' => $product->name]) }}</h1>

    <form class="hc-form hc-card hc-panel-card" method="post" action="{{ $product === null ? '/biuro/katalog/produkt' : '/biuro/katalog/produkt/' . $product->getKey() }}" novalidate>
        @csrf
        @if ($product === null)
            @include('office::partials.field', ['bag' => 'produkt', 'id' => 'produkt-slug', 'name' => 'slug', 'label' => $k['pola']['slug'], 'hint' => $k['slug_podpowiedz'], 'value' => old('slug', request()->query('slug')), 'attrs' => 'maxlength="120" spellcheck="false" autocapitalize="none"'])
        @else
            <p class="hc-small">{{ $k['pola']['slug'] }}: <span class="hc-office-code">{{ $product->shop_slug }}</span></p>
        @endif
        @include('office::partials.field', ['bag' => 'produkt', 'id' => 'produkt-nazwa', 'name' => 'nazwa', 'label' => $k['pola']['nazwa'], 'value' => old('nazwa', $product?->name), 'attrs' => 'maxlength="120"'])
        @foreach ($numbers as $field => [$column, $decimals])
            @include('office::partials.field', ['bag' => 'produkt', 'id' => 'produkt-' . $field, 'name' => $field, 'label' => $k['pola'][$field], 'value' => $value($field, $column, $decimals), 'attrs' => 'inputmode="decimal" maxlength="16"'])
        @endforeach
        @include('office::partials.check', ['bag' => 'produkt', 'id' => 'produkt-shot', 'name' => 'shot', 'label' => $k['pola']['shot'], 'checked' => $failed ? (bool) old('shot') : (bool) $product?->is_shot])
        @include('office::partials.check', ['bag' => 'produkt', 'id' => 'produkt-aktywny', 'name' => 'aktywny', 'label' => $k['pola']['aktywny'], 'checked' => $failed ? (bool) old('aktywny') : ($product?->active ?? true)])
        <button class="hc-btn primary" type="submit">{{ $k['zapisz'] }}</button>
    </form>
@endsection
