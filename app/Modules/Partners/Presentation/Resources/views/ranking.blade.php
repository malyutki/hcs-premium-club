@extends('partners::layout', ['title' => $t['ranking']['tytul']])

{{-- Ranking (plik 02, rozdział 8; T21): w HTML tylko miejsca, identyfikatory, punkty, poziomy i znacznik "to Ty". --}}
@php
    use App\Modules\Partners\Presentation\Support\PanelFormat;
    $r = $t['ranking'];
    $levels = $t['poziom']['nazwy'];
    $monthName = $t['zarobki']['miesiace'][substr($month, 5, 2)] . ' ' . substr($month, 0, 4);
    $description = $view === 'rok' ? strtr($r['rok_opis'], ['{rok}' => substr($month, 0, 4)]) : strtr($r['miesiac_opis'], ['{miesiac}' => $monthName]);
    $limits = $view === 'rok' ? [] : [5 => $r['limit_elite'], 25 => $r['limit_clinical']];
@endphp

@section('main')
    <div class="hc-panel-head">
        <h1 class="hc-h1">{{ $r['tytul'] }}</h1>
        <p class="hc-lead">{{ $r['wstep'] }}</p>
    </div>

    <nav class="hc-panel-tabs" aria-label="{{ $r['przelacznik'] }}">
        <a href="/panel/ranking" @if ($view === 'miesiac') aria-current="page" @endif>{{ $r['miesiac'] }}</a>
        <a href="/panel/ranking?widok=rok" @if ($view === 'rok') aria-current="page" @endif>{{ $r['rok'] }}</a>
    </nav>

    @unless ($inRanking)
        <p class="hc-panel-notice">{{ $r['poza'] }}</p>
    @endunless

    @if ($rows === [])
        <p class="hc-panel-notice">{{ $r['pusto'] }}</p>
    @else
        <p class="hc-small hc-ranking-description">{{ $description }}</p>
        <div class="hc-earnings-scroll" role="region" aria-labelledby="tabela-rankingu" tabindex="0">
            <table class="hc-earnings-table hc-ranking-table">
                <caption id="tabela-rankingu">{{ strtr($r['tabela'], ['{widok}' => $view === 'rok' ? substr($month, 0, 4) : $monthName]) }}</caption>
                <thead>
                    <tr>
                        <th scope="col" class="is-number">{{ $r['kolumny']['miejsce'] }}</th>
                        <th scope="col">{{ $r['kolumny']['identyfikator'] }}</th>
                        <th scope="col" class="is-number">{{ $r['kolumny']['punkty'] }}</th>
                        <th scope="col">{{ $r['kolumny']['poziom'] }}</th>
                        <th scope="col" class="is-number">{{ $r['kolumny']['rok'] }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rows as $index => $row)
                        <tr @if ($row['me']) class="is-me" @endif>
                            <td class="is-number">{{ $row['place'] }}</td>
                            <th scope="row">{{ $row['identifier'] }}@if ($row['me']) <span class="hc-badge">{{ $r['ty'] }}</span>@endif</th>
                            <td class="is-number">{{ PanelFormat::points($row['points_tenths']) }}</td>
                            <td>{{ $levels[$row['level']] ?? $row['level'] }}</td>
                            <td class="is-number">{{ PanelFormat::points($row['year_points_tenths']) }}</td>
                        </tr>
                        @if (isset($limits[$index + 1]) && $index + 1 < count($rows))
                            <tr class="hc-ranking-limit"><td colspan="5">{{ $limits[$index + 1] }}</td></tr>
                        @endif
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($view === 'miesiac')
            <p class="hc-small">{{ $r['limity_uwaga'] }}</p>
        @endif
    @endif
@endsection
