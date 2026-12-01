@extends('office::layout', ['title' => $t['biblioteka']['tytul']])

@php($bb = $t['biblioteka'])

@section('main')
    <div class="hc-panel-head">
        <h1 class="hc-h1">{{ $bb['tytul'] }}</h1>
        <p class="hc-body">{{ $bb['wstep'] }}</p>
    </div>

    <div class="hc-office-scroll">
        <table class="hc-office-table">
            <thead>
                <tr>
                    <th scope="col">{{ $bb['produkt'] }}</th>
                    @foreach ($kinds as $kind)
                        <th scope="col">{{ $bb['rodzaje'][$kind->value] }}</th>
                    @endforeach
                    <th scope="col"><span class="sr-only">{{ $bb['zarzadzaj'] }}</span></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($products as $product)
                    @php($present = $product->libraryFiles->keyBy(static fn ($f) => $f->kind->value))
                    <tr>
                        <th scope="row">{{ $product->name }}</th>
                        @foreach ($kinds as $kind)
                            <td>{{ $present->has($kind->value) ? $present[$kind->value]->version_label : '-' }}</td>
                        @endforeach
                        <td><a class="hc-link" href="/biuro/biblioteka/{{ $product->shop_slug }}">{{ $bb['zarzadzaj'] }}<span class="sr-only">: {{ $product->name }}</span></a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endsection
