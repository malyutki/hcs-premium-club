@extends('office::layout', ['title' => $t['lista']['tytul']])

@php($l = $t['lista'])

@section('main')
    <div class="hc-panel-head">
        <h1 class="hc-h1">{{ $l['tytul'] }}</h1>
        <p class="hc-body">{{ $l['wstep'] }}</p>
    </div>

    <form class="hc-office-inline" method="post" action="/biuro/lista-akademii/eksport">
        @csrf
        <button class="hc-btn secondary" type="submit">{{ $l['eksport'] }}</button>
    </form>

    <p class="hc-small">{{ strtr($l['liczba'], ['{liczba}' => $entries->total()]) }}</p>

    @if ($entries->isEmpty())
        <div class="hc-panel-notice"><p>{{ $l['pusto'] }}</p></div>
    @else
        <div class="hc-office-scroll">
            <table class="hc-office-table">
                <thead>
                    <tr>
                        @foreach ($l['kolumny'] as $column)
                            <th scope="col">{{ $column }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($entries as $entry)
                        <tr>
                            <td>{{ $entry->email }}</td>
                            <td>{{ $entry->miasto ?: $l['bez_miasta'] }}</td>
                            <td>{{ $entry->created_at?->timezone('Europe/Warsaw')->format('d.m.Y H:i') }}</td>
                            <td>{{ implode(' / ', array_filter([$entry->utm_source, $entry->utm_medium, $entry->utm_campaign, $entry->utm_content])) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @include('office::partials.pager', ['paginator' => $entries])
    @endif
@endsection
