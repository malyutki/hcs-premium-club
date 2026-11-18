@extends('office::layout', ['title' => $partner->imie_nazwisko])

@php
    $l = $t['partnerzy'];
    $dn = $t['dane'];
    $wroc = '/biuro/partnerzy/' . $partner->getKey();
    $date = static fn ($value): string => $value?->timezone('Europe/Warsaw')->format('d.m.Y H:i') ?? '';
    $billing = $partner->billing;
    $codes = $partner->discountCodes->sortByDesc('id');
@endphp

@section('main')
    <p class="hc-small"><a class="hc-link" href="/biuro/partnerzy">{{ $l['powrot'] }}</a></p>
    <div class="hc-panel-head">
        <h1 class="hc-h1">{{ $partner->imie_nazwisko }}</h1>
        @if ($partner->deletion_requested_at !== null)
            <p class="hc-panel-flash is-error">@icon('circle-alert')<span>{{ strtr($l['prosba_o_usuniecie'], ['{data}' => $date($partner->deletion_requested_at)]) }}</span></p>
        @endif
    </div>

    <div class="hc-office-columns">
        <section class="hc-card hc-panel-card" aria-labelledby="profil-tytul">
            <h2 id="profil-tytul" class="hc-h3">{{ $t['profil']['karta'] }}</h2>
            @include('office::partials.profile', ['partner' => $partner])
            <p class="hc-small">{{ strtr($t['profil']['zgody_opis'], [
                '{wersja}' => $partner->regulamin_version ?? $t['profil']['brak'],
                '{data}' => $date($partner->regulamin_accepted_at),
                '{zgody}' => $partner->consents_version ?? $t['profil']['brak'],
                '{newsletter}' => $partner->newsletter_consent_at !== null ? $t['profil']['tak'] : $t['profil']['nie'],
            ]) }}</p>
            @include('office::partials.profile-actions', ['partner' => $partner, 'wroc' => $wroc, 'withClose' => true])
        </section>

        <div class="hc-panel-side">
            <section class="hc-card hc-panel-card" aria-labelledby="kody-tytul">
                <h2 id="kody-tytul" class="hc-h3">{{ $t['kody']['historia'] }}</h2>
                @forelse ($codes as $code)
                    <div class="hc-office-code-row">
                        <p><strong class="hc-office-code">{{ $code->code }}</strong> <span class="hc-badge">{{ $t['stany_kodu'][$code->status->value] }}</span> <span class="hc-small">{{ $t['rodzaje_kodu'][$code->kind->value] }}</span></p>
                        @if (filled($code->office_reason))
                            <p class="hc-small">{{ $t['kody']['powod_biura'] }} {{ $code->office_reason }}</p>
                        @endif
                        @if ($code->status->value === 'proponowany')
                            @include('office::partials.code-actions', ['code' => $code, 'wroc' => $wroc])
                        @endif
                    </div>
                @empty
                    <p class="hc-small">{{ $t['profil']['kod_brak'] }}</p>
                @endforelse
            </section>

            <section class="hc-card hc-panel-card" aria-labelledby="rozliczenia-tytul">
                <h2 id="rozliczenia-tytul" class="hc-h3">{{ $l['rozliczenia'] }}</h2>
                @if ($billing === null)
                    <p class="hc-small">{{ $l['rozliczenia_brak'] }}</p>
                @else
                    <dl class="hc-office-data">
                        <dt>{{ $l['nip'] }}</dt><dd>{{ $billing->nip ?: $t['profil']['brak'] }}</dd>
                        <dt>{{ $l['nazwa_firmy'] }}</dt><dd>{{ $billing->nazwa_firmy ?: $t['profil']['brak'] }}</dd>
                        <dt>{{ $l['adres_faktury'] }}</dt><dd class="hc-office-pre">{{ $billing->adres_faktury ?: $t['profil']['brak'] }}</dd>
                        <dt>{{ $l['adres_wysylki'] }}</dt><dd class="hc-office-pre">{{ $billing->adres_wysylki ?: $t['profil']['brak'] }}</dd>
                    </dl>
                @endif
            </section>

            @if ($tasks->isNotEmpty())
                <section class="hc-card hc-panel-card" aria-labelledby="zadania-tytul">
                    <h2 id="zadania-tytul" class="hc-h3">{{ $l['zadania'] }}</h2>
                    <ul class="hc-office-list">
                        @foreach ($tasks as $task)
                            <li>
                                {{ $t['zadania']['typy'][$task->type->value] }}
                                @isset($task->payload['code']) <span class="hc-office-code">{{ $task->payload['code'] }}</span> @endisset
                                @if ($task->isDone())
                                    <span class="hc-small">- {{ $task->isCancelled() ? $t['zadania']['anulowane'] : strtr($t['zadania']['wykonane'], ['{kto}' => $task->doneBy?->name ?? '', '{data}' => $date($task->done_at)]) }}</span>
                                @else
                                    <a class="hc-link" href="/biuro/zadania#{{ $task->type->value }}">{{ $t['nawigacja']['zadania'] }}</a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>
    </div>

    <section class="hc-card hc-panel-card" id="dane" aria-labelledby="dane-tytul">
        <h2 id="dane-tytul" class="hc-h3">{{ $dn['tytul'] }}</h2>
        <form class="hc-office-inline" method="post" action="/biuro/partnerzy/{{ $partner->getKey() }}/dane">
            @csrf
            <button class="hc-btn secondary" type="submit">{{ $dn['eksport'] }}</button>
            <p class="hc-small">{{ $dn['eksport_opis'] }}</p>
        </form>
        <details class="hc-panel-details" id="usuniecie" @if ($errors->usuniecie->any()) open @endif>
            <summary>{{ $dn['usun_tytul'] }}</summary>
            <form class="hc-form" method="post" action="/biuro/partnerzy/{{ $partner->getKey() }}/usun" novalidate>
                @csrf
                <p class="hc-small">{{ $dn['usun_opis'] }}</p>
                @include('office::partials.field', ['bag' => 'usuniecie', 'id' => 'usun-potwierdzenie', 'name' => 'potwierdzenie', 'label' => $dn['usun_pole'], 'autocomplete' => 'off', 'attrs' => 'maxlength="255"'])
                <button class="hc-btn secondary" type="submit">{{ $dn['usun_przycisk'] }}</button>
            </form>
        </details>
    </section>

    <section class="hc-office-group" aria-labelledby="historia-tytul">
        <h2 id="historia-tytul" class="hc-h3">{{ $l['historia'] }}</h2>
        @if ($history->isEmpty())
            <p class="hc-small">{{ $l['historia_pusta'] }}</p>
        @else
            @include('office::partials.history', ['entries' => $history, 'officeNames' => \App\Modules\Office\Domain\OfficeUser::query()->pluck('name', 'id')->all(), 'partnerLabels' => [$partner->getKey() => $partner->identifier ?? $partner->imie_nazwisko]])
        @endif
    </section>
@endsection
