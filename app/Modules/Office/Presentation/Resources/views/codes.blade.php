@extends('office::layout', ['title' => $t['kody']['tytul']])

@php
    $k = $t['kody'];
@endphp

@section('main')
    <div class="hc-panel-head">
        <h1 class="hc-h1">{{ $k['tytul'] }}</h1>
        <p class="hc-body">{{ $k[\App\Modules\Office\Domain\OfficeTask::shopAutomationEnabled() ? 'wstep_automat' : 'wstep'] }}</p>
    </div>

    @forelse ($codes as $code)
        @php
            $partner = $code->partner;
            $old = $code->kind->value === 'zmiana' ? $partner->discountCodes->first(fn ($c) => $c->status->value === 'aktywny' && $c->id !== $code->id) : null;
        @endphp
        <section class="hc-card hc-panel-card" aria-labelledby="kod-{{ $code->getKey() }}">
            <div class="hc-panel-card-head">
                <h2 id="kod-{{ $code->getKey() }}" class="hc-h3 hc-office-code">{{ $code->code }}</h2>
                <span class="hc-badge">{{ $t['rodzaje_kodu'][$code->kind->value] }}</span>
            </div>
            <dl class="hc-office-data">
                <dt>{{ $k['partner'] }}</dt>
                <dd><a class="hc-link" href="/biuro/partnerzy/{{ $partner->getKey() }}">{{ $partner->imie_nazwisko }}</a> ({{ $partner->identifier ?? $t['profil']['brak'] }})</dd>
                <dt>{{ $t['profil']['stan'] }}</dt>
                <dd>
                    <span class="hc-badge">{{ $t['stany'][$partner->profile_status->value] }}</span>
                    @if ($partner->excluded)
                        <span class="hc-badge is-warning">{{ $t['profil']['wykluczony'] }}</span>
                    @endif
                </dd>
                <dt>{{ $t['profil']['email'] }}</dt>
                <dd>{{ $partner->email }} <span class="hc-badge{{ $partner->hasVerifiedEmail() ? '' : ' is-warning' }}">{{ $partner->hasVerifiedEmail() ? strtr($t['profil']['email_potwierdzony'], ['{data}' => $partner->email_verified_at->timezone('Europe/Warsaw')->format('d.m.Y')]) : $t['profil']['email_niepotwierdzony'] }}</span></dd>
                @if ($old !== null)
                    <dt>{{ $k['zastepuje'] }}</dt>
                    <dd class="hc-office-code">{{ $old->code }}</dd>
                @endif
                <dt>{{ $k['proponowany'] }}</dt>
                <dd>{{ $code->updated_at?->timezone('Europe/Warsaw')->format('d.m.Y H:i') }}</dd>
            </dl>
            @include('office::partials.code-actions', ['code' => $code, 'wroc' => '/biuro/kody'])
        </section>
    @empty
        <div class="hc-panel-notice"><p>{{ $k['pusto'] }}</p></div>
    @endforelse

    <section class="hc-card hc-panel-card" id="sklep" aria-labelledby="sklep-tytul">
        <h2 id="sklep-tytul" class="hc-h3">{{ $k['sklep_tytul'] }}</h2>
        <p class="hc-small">{{ $k['sklep_opis'] }}</p>
        @if ($shopCodes->isEmpty())
            <p class="hc-small">{{ $k['sklep_pusto'] }}</p>
        @else
            <ul class="hc-office-list">
                @foreach ($shopCodes as $shopCode)
                    <li><a class="hc-link hc-office-code" href="/biuro/zamowienia?szukaj={{ rawurlencode($shopCode->code) }}">{{ $shopCode->code }}</a> <span class="hc-small">{{ strtr($k['sklep_zamowienia'], ['{liczba}' => (int) ($shopOrders[$shopCode->getKey()] ?? 0)]) }}</span> <a class="hc-link" href="/biuro/partnerzy/nowy?kod={{ rawurlencode($shopCode->code) }}">{{ $k['sklep_dodaj_partnera'] }}<span class="sr-only"> {{ $shopCode->code }}</span></a></li>
                @endforeach
            </ul>
        @endif
        <form class="hc-form" method="post" action="/biuro/kody/sklep" novalidate>
            @csrf
            @include('office::partials.field', ['bag' => 'sklep', 'id' => 'sklep-kod', 'name' => 'kod', 'label' => $k['sklep_pole'], 'value' => old('kod'), 'attrs' => 'maxlength="32" autocapitalize="characters" spellcheck="false"'])
            <button class="hc-btn secondary" type="submit">{{ $k['sklep_przycisk'] }}</button>
        </form>
    </section>
@endsection
