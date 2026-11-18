@extends('office::layout', ['title' => $t['start']['tytul']])

@section('main')
    <div class="hc-panel-head">
        <h1 class="hc-h1">{{ $t['start']['tytul'] }}</h1>
        <p class="hc-lead">{{ strtr($t['start']['powitanie'], ['{imie}' => $user->name]) }}</p>
    </div>
    <ul class="hc-office-stats">
        @foreach ($t['start']['karty'] as $key => $card)
            <li class="hc-card">
                <a class="hc-office-stat" href="{{ $card['link'] }}">
                    <span class="hc-panel-value">{{ $counts[$key] }}</span>
                    <span class="hc-office-stat-label">{{ $card['tytul'] }}</span>
                </a>
            </li>
        @endforeach
    </ul>
    <div class="hc-panel-notice"><p>{{ $t['start']['robocze'] }}</p></div>
@endsection
