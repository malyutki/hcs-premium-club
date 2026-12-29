{{-- Pola "Moje punkty" i "Moja prowizja" (plik 02, rozdział 8) z księgi programu, wewnątrz .hc-panel-month. $earnings, $partner;
     opcjonalnie $monthLabel dla minionego miesiąca: wtedy bez "w tym miesiącu" i bez podpowiedzi o progu kolejnego poziomu. --}}
@php
    use App\Modules\Partners\Presentation\Support\PanelFormat;
    $z = $t['zarobki'];
    $levels = $t['poziom']['nazwy'];
    $next = $earnings['next'];
    $past = isset($monthLabel);
    // Pasek postępu do następnego poziomu (tylko bieżący miesiąc). Ozdobny: liczby podaje tekst obok.
    // Elite Authority nie ma wyższego poziomu: bez paska (pełny pasek przy 0 pkt sugerowałby spełniony próg).
    // Poziom z rekordu miesiąca ($earnings), tak jak $next; partners.level zmienia się dopiero przy zamknięciu miesiąca.
    $progress = match (true) {
        $past, $next === null && $earnings['level'] === 'elite_authority' => null,
        $next === null => 100,
        $next['points_tenths'] === 0 => null,
        $earnings['points_tenths'] <= 0 => 0,
        default => max(2, (int) floor(100 * $earnings['points_tenths'] / max(1, $earnings['points_tenths'] + $next['points_tenths']))),
    };
@endphp
<section class="hc-panel-stat" aria-labelledby="punkty-tytul">
    <h2 id="punkty-tytul" class="hc-h3">{{ $z['punkty_tytul'] }}</h2>
    <p class="hc-panel-value">{{ PanelFormat::points($earnings['points_tenths']) }} <span class="hc-small">{{ $past ? strtr($z['punkty_w_miesiacu'], ['{miesiac}' => $monthLabel]) : $z['punkty_miesiac'] }}</span></p>
    @if ($progress !== null)
        <div class="hc-panel-progress" aria-hidden="true"><span style="width: {{ $progress }}%"></span></div>
    @endif
    @if ($past)
        {{-- Wynik minionego miesiąca jest już zamknięty: bez podpowiedzi, ile brakuje. --}}
    @elseif ($next === null)
        <p class="hc-small">{{ $earnings['level'] === 'elite_authority' ? $z['najwyzszy'] : $z['progi_spelnione'] }}</p>
    @elseif ($next['points_tenths'] === 0)
        <p class="hc-small">{{ strtr($z['brakuje_tylko_netto'], ['{poziom}' => $levels[$next['level']], '{netto}' => PanelFormat::money($next['net_minor'])]) }}</p>
    @elseif ($next['net_minor'] > 0)
        <p class="hc-small">{{ strtr($z['brakuje_netto'], ['{poziom}' => $levels[$next['level']], '{punkty}' => PanelFormat::points($next['points_tenths']), '{netto}' => PanelFormat::money($next['net_minor'])]) }}</p>
    @else
        <p class="hc-small">{{ strtr($z['brakuje'], ['{poziom}' => $levels[$next['level']], '{punkty}' => PanelFormat::points($next['points_tenths'])]) }}</p>
    @endif
    {{-- Dla minionego miesiąca suma roczna kończy się na tym miesiącu, więc etykieta nazywa zakres. --}}
    <p class="hc-small">{{ $past
        ? strtr($z['punkty_rok_do'], ['{rok}' => $yearLabel ?? '', '{miesiac}' => $monthLabel, '{punkty}' => PanelFormat::points($earnings['year_points_tenths'])])
        : strtr($z['punkty_rok'], ['{punkty}' => PanelFormat::points($earnings['year_points_tenths'])]) }}</p>
</section>
<section class="hc-panel-stat" aria-labelledby="prowizja-tytul">
    <h2 id="prowizja-tytul" class="hc-h3">{{ $z['prowizja_tytul'] }}</h2>
    <p class="hc-panel-value">{{ PanelFormat::money($earnings['commission_minor']) }} <span class="hc-small">{{ $earnings['closed'] ? strtr($z['prowizja_zamknieta'], ['{miesiac}' => $monthLabel ?? '']) : ($past ? strtr($z['prowizja_w_miesiacu'], ['{miesiac}' => $monthLabel]) : $z['prowizja_miesiac']) }}</span></p>
    <p class="hc-small">{{ strtr($z['netto'], ['{netto}' => PanelFormat::money($earnings['net_minor'])]) }}</p>
    <p class="hc-small">{{ strtr($earnings['closed'] ? $z['prowizja_ostateczna'] : ($past ? $z['prowizja_poziom_miniony'] : $z['prowizja_poziom']), ['{poziom}' => $levels[$earnings['level']] ?? $levels['registered_partner']]) }}</p>
    @if ($link ?? true)
        <a class="hc-link" href="/panel/zamowienia">{{ $z['zobacz'] }}</a>
    @endif
</section>
