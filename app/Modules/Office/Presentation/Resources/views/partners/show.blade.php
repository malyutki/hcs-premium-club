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

    @if ($invitation !== null)
        <section class="hc-card hc-panel-card" id="zaproszenie" aria-labelledby="zaproszenie-tytul">
            <h2 id="zaproszenie-tytul" class="hc-h3">{{ $t['zaproszenie']['tytul'] }}</h2>
            <p class="hc-small">{{ strtr($t['zaproszenie']['opis'], ['{email}' => $partner->email, '{dni}' => \App\Modules\Partners\Application\PartnerInvitation::VALID_DAYS]) }}</p>
            <p class="hc-small hc-office-url" data-copy-value>{{ $invitation }}</p>
            <div class="hc-office-inline">
                <button class="hc-btn secondary" type="button" data-copy="{{ $invitation }}" data-copied="{{ $t['zaproszenie']['skopiowano'] }}">{{ $t['zaproszenie']['kopiuj'] }}</button>
                <p class="hc-small" aria-live="polite" data-copy-status></p>
            </div>
        </section>
    @endif

    <div class="hc-office-columns">
        <section class="hc-card hc-panel-card" aria-labelledby="profil-tytul">
            <h2 id="profil-tytul" class="hc-h3">{{ $t['profil']['karta'] }}</h2>
            @include('office::partials.profile', ['partner' => $partner])
            @if ($partner->invitationPending())
                <p class="hc-small">{{ $t['zaproszenie']['zgody'] }}</p>
            @else
            <p class="hc-small">{{ strtr($t['profil']['zgody_opis'], [
                '{wersja}' => $partner->regulamin_version ?? $t['profil']['brak'],
                '{data}' => $date($partner->regulamin_accepted_at),
                '{zgody}' => $partner->consents_version ?? $t['profil']['brak'],
                '{newsletter}' => $partner->newsletter_consent_at !== null ? $t['profil']['tak'] : $t['profil']['nie'],
            ]) }}</p>
            @endif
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
                @if ($codes->isNotEmpty())
                    <p class="hc-small"><a class="hc-link" href="/biuro/zamowienia?szukaj={{ rawurlencode((string) $partner->identifier) }}">{{ $l['zamowienia_link'] }}</a></p>
                @endif
            </section>

            {{-- Kod przypisany przez Biuro: ze sklepu bez konta (plan etapu C, sekcja 3) albo nowy. --}}
            @if (! $partner->isLockedOut())
                <section class="hc-card hc-panel-card" id="przypisz" aria-labelledby="przypisz-tytul">
                    <h2 id="przypisz-tytul" class="hc-h3">{{ $activeCode === null ? $t['kody']['przypisz_tytul'] : $t['kody']['przypisz_zmiana_tytul'] }}</h2>
                    @if (! $canAssignCode)
                        <p class="hc-small">{{ $t['kody']['przypisz_niedostepny'] }}</p>
                    @else
                        <p class="hc-small">{{ $activeCode === null ? $t['kody']['przypisz_opis'] : strtr($t['kody']['przypisz_zmiana_opis'], ['{kod}' => $activeCode->code]) }}</p>
                        <form class="hc-form" method="post" action="{{ $wroc }}/kod" novalidate data-submit-once>
                            @csrf
                            @include('office::partials.assign-code-fields', ['bag' => 'przypisz', 'label' => $t['kody']['kod'], 'required' => true, 'value' => old('kod'), 'shopCodes' => $activeCode === null ? $shopCodes : collect()])
                            <button class="hc-btn secondary" type="submit">{{ $t['kody']['przypisz_przycisk'] }}</button>
                        </form>
                    @endif
                </section>
            @endif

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

            @php($zk = $t['zamkniecie'])
            <section class="hc-card hc-panel-card" id="poziom" aria-labelledby="poziom-tytul">
                <h2 id="poziom-tytul" class="hc-h3">{{ $zk['poziom_tytul'] }}</h2>
                <p>{{ strtr($zk['poziom_teraz'], ['{poziom}' => $zk['nazwy'][$levelNow['level']]]) }}@if ($levelNow['protected']) ({{ $zk['ochronny'] }})@endif</p>
                <h3 class="hc-panel-mini">{{ $zk['poziom_historia'] }}</h3>
                @if ($levels->isEmpty())
                    <p class="hc-small">{{ $zk['poziom_brak_historii'] }}</p>
                @else
                    <ul class="hc-office-list">
                        @foreach ($levels as $change)
                            <li class="hc-small">{{ strtr($zk['poziom_historia_wpis'], [
                                '{miesiac}' => $change->month,
                                '{z}' => $zk['nazwy'][$change->from_level] ?? $change->from_level,
                                '{na}' => $zk['nazwy'][$change->to_level] ?? $change->to_level,
                                '{ochronny}' => $change->protected ? ' (' . $zk['ochronny'] . ')' : '',
                                '{powod}' => $change->reason,
                            ]) }} ({{ $zk['zrodla'][$change->source] ?? $change->source }})</li>
                        @endforeach
                    </ul>
                @endif
                <details class="hc-panel-details" @if ($errors->getBag('poziom')->any()) open @endif>
                    <summary>{{ $zk['poziom_zmiana'] }}</summary>
                    <form class="hc-form" method="post" action="/biuro/partnerzy/{{ $partner->getKey() }}/poziom" novalidate>
                        @csrf
                        @foreach (['miesiac' => 'poziom-miesiac', 'poziom' => 'poziom-nowy'] as $fieldName => $fieldId)
                            @php($fieldError = $errors->getBag('poziom')->first($fieldName))
                            <div class="hc-field">
                                <label for="{{ $fieldId }}">{{ $fieldName === 'miesiac' ? $zk['poziom_miesiac'] : $zk['poziom_nowy'] }}</label>
                                <select id="{{ $fieldId }}" name="{{ $fieldName }}" @if ($fieldError) aria-invalid="true" aria-describedby="{{ $fieldId }}-blad" @endif>
                                    @if ($fieldName === 'miesiac')
                                        @foreach ($months as $i => $m)
                                            <option value="{{ $m }}" @selected(old('miesiac') === $m)>{{ $m }} ({{ $i === 0 ? $zk['miesiac_biezacy'] : $zk['miesiac_kolejny'] }})</option>
                                        @endforeach
                                    @else
                                        @foreach ($zk['nazwy'] as $value => $name)
                                            <option value="{{ $value }}" @selected(old('poziom', $levelNow['level']) === $value)>{{ $name }}</option>
                                        @endforeach
                                    @endif
                                </select>
                                @if ($fieldError)
                                    <p class="hc-error" id="{{ $fieldId }}-blad">@icon('circle-alert')<span>{{ $fieldError }}</span></p>
                                @endif
                            </div>
                        @endforeach
                        @include('office::partials.field', ['bag' => 'poziom', 'id' => 'poziom-powod', 'name' => 'powod', 'label' => $zk['poziom_powod'], 'hint' => $zk['poziom_powod_podpowiedz'], 'value' => old('powod', ''), 'attrs' => 'maxlength="500"'])
                        <button class="hc-btn secondary" type="submit">{{ $zk['poziom_zapisz'] }}</button>
                    </form>
                </details>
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
                                    <span class="hc-small">- {{ $task->isCancelled() ? $t['zadania']['anulowane'] : strtr($t['zadania']['wykonane'], ['{kto}' => $task->done_by_system ? $t['zadania']['automat']['kto'] : ($task->doneBy?->name ?? ''), '{data}' => $date($task->done_at)]) }}</span>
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
