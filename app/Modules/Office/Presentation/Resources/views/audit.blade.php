@extends('office::layout', ['title' => $t['dziennik']['tytul']])

@php($d = $t['dziennik'])

@section('main')
    <div class="hc-panel-head">
        <h1 class="hc-h1">{{ $d['tytul'] }}</h1>
        <p class="hc-body">{{ $d['wstep'] }}</p>
    </div>

    <form class="hc-card hc-panel-card hc-office-filters" method="get" action="/biuro/dziennik">
        @foreach (['subject' => $d['czego_dotyczy'], 'actor' => $d['kto']] as $prefix => $label)
            <div class="hc-field">
                <label for="filtr-{{ $prefix }}-typ">{{ $label }}</label>
                <select id="filtr-{{ $prefix }}-typ" name="{{ $prefix }}_type">
                    <option value="">{{ $d['dowolne'] }}</option>
                    @foreach ($d['typy'] as $value => $name)
                        <option value="{{ $value }}" @selected($filters[$prefix . '_type'] === $value)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="hc-field">
                <label for="filtr-{{ $prefix }}-id">{{ $label }}: {{ $d['id'] }}</label>
                <input id="filtr-{{ $prefix }}-id" name="{{ $prefix }}_id" type="text" inputmode="numeric" pattern="[0-9]*" maxlength="18" value="{{ $filters[$prefix . '_id'] }}">
            </div>
        @endforeach
        <button class="hc-btn secondary" type="submit">{{ $d['filtruj'] }}</button>
        <a class="hc-link" href="/biuro/dziennik">{{ $d['wyczysc'] }}</a>
    </form>

    @if ($entries->isEmpty())
        <div class="hc-panel-notice"><p>{{ $d['pusto'] }}</p></div>
    @else
        @include('office::partials.history', ['entries' => $entries, 'officeNames' => $officeNames, 'partnerLabels' => $partnerLabels, 'showSubject' => true])
        @include('office::partials.pager', ['paginator' => $entries])
    @endif
@endsection
