@extends('office::layout', ['title' => $t['szablony']['tytul']])

@php($s = $t['szablony'])

@section('main')
    <div class="hc-panel-head">
        <h1 class="hc-h1">{{ $s['tytul'] }}</h1>
        <p class="hc-body">{{ $s['wstep'] }}</p>
    </div>
    <ul class="hc-office-cards">
        @foreach ($templates as $key => $template)
            <li class="hc-card hc-panel-card">
                <div class="hc-panel-card-head">
                    <h2 class="hc-h3">{{ $template['label'] }}</h2>
                    <span class="hc-badge">{{ $template['overridden'] ? $s['zmieniony'] : $s['domyslny'] }}</span>
                </div>
                <p class="hc-small">{{ $s['temat'] }}: {{ $template['subject'] }}</p>
                <a class="hc-link" href="/biuro/szablony/{{ $key }}">{{ $s['edytuj'] }}</a>
            </li>
        @endforeach
    </ul>
@endsection
