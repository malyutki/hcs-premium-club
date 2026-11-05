{{-- name, widths, sizes, alt, w, h; opcjonalnie class, eager --}}
@php
    $largest = max($widths);
    $set = static fn (string $ext): string => collect($widths)->map(static fn (int $width): string => "/img/{$name}-{$width}.{$ext} {$width}w")->implode(', ');
@endphp
<picture>
    <source type="image/webp" srcset="{{ $set('webp') }}" sizes="{{ $sizes }}">
    <img src="/img/{{ $name }}-{{ $largest }}.jpg" srcset="{{ $set('jpg') }}" sizes="{{ $sizes }}" width="{{ $w }}" height="{{ $h }}" alt="{{ $alt }}"@if ($class ?? false) class="{{ $class }}"@endif @if ($eager ?? false) fetchpriority="high" @else loading="lazy" decoding="async" @endif>
</picture>
