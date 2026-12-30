{{-- Dane profilu Partnera dla Biura: $partner (z załadowanymi discountCodes). --}}
@php
    $p = $t['profil'];
    $code = \App\Modules\Office\Presentation\Http\Controllers\PartnerController::currentCode($partner);
    $utm = array_filter(['source' => $partner->utm_source, 'medium' => $partner->utm_medium, 'campaign' => $partner->utm_campaign, 'content' => $partner->utm_content]);
    $date = static fn ($value): string => $value?->timezone('Europe/Warsaw')->format('d.m.Y H:i') ?? '';
@endphp
<dl class="hc-office-data">
    <dt>{{ $p['email'] }}</dt>
    <dd>
        <a href="mailto:{{ $partner->email }}">{{ $partner->email }}</a>
        @if ($partner->hasVerifiedEmail())
            <span class="hc-badge">{{ strtr($p['email_potwierdzony'], ['{data}' => $date($partner->email_verified_at)]) }}</span>
        @else
            <span class="hc-badge is-warning">{{ $p['email_niepotwierdzony'] }}</span>
        @endif
    </dd>
    <dt>{{ $p['zawod'] }}</dt>
    <dd>{{ $partner->zawod }}</dd>
    <dt>{{ $p['profil_url'] }}</dt>
    <dd>
        @if ($partner->profil_url)
            <a class="hc-office-url" href="{{ $partner->profil_url }}" target="_blank" rel="noopener noreferrer">{{ $partner->profil_url }}<span class="sr-only"> ({{ $p['otworz_profil'] }})</span></a>
        @else
            {{ $p['brak'] }}
        @endif
        <p class="hc-small hc-office-note">{{ $p['ocena_profilu'] }}</p>
    </dd>
    <dt>{{ $p['telefon'] }}</dt>
    <dd>{{ $partner->telefon ?: $p['brak'] }}</dd>
    <dt>{{ $p['utm'] }}</dt>
    <dd>
        @forelse ($utm as $name => $value)
            <span class="hc-office-utm">{{ $name }}: {{ $value }}</span>
        @empty
            {{ $p['utm_brak'] }}
        @endforelse
    </dd>
    <dt>{{ $p['rejestracja'] }}</dt>
    <dd>{{ $date($partner->created_at) }}</dd>
    <dt>{{ $p['stan'] }}</dt>
    <dd>
        <span class="hc-badge">{{ $t['stany'][$partner->profile_status->value] }}</span>
        @if ($partner->excluded)
            <span class="hc-badge is-warning">{{ $p['wykluczony'] }}</span>
        @endif
    </dd>
    <dt>{{ $p['identyfikator'] }}</dt>
    <dd>{{ $partner->identifier ?? $p['brak'] }}</dd>
    <dt>{{ $p['kod'] }}</dt>
    <dd>
        @if ($code !== null)
            <strong class="hc-office-code">{{ $code->code }}</strong>
            <span class="hc-badge">{{ $t['stany_kodu'][$code->status->value] }}</span>
            @if ($code->kind->value === 'zmiana')
                <span class="hc-small">{{ $t['rodzaje_kodu']['zmiana'] }}</span>
            @endif
        @else
            {{ $p['kod_brak'] }}
        @endif
    </dd>
    <dt>{{ $p['notatka'] }}</dt>
    <dd>{{ $partner->office_note ?: $p['brak'] }}</dd>
</dl>
