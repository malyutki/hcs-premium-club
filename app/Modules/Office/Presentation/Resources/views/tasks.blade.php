@extends('office::layout', ['title' => $t['zadania']['tytul']])

@php
    $z = $t['zadania'];
    $codeMorph = (new \App\Modules\Partners\Domain\DiscountCode())->getMorphClass();
    $partnerOf = static function ($task) use ($codeMorph) {
        $subject = $task->subject;
        if ($subject === null) {
            return null;
        }

        return $task->subject_type === $codeMorph ? $subject->partner : $subject;
    };
    $date = static fn ($value): string => $value?->timezone('Europe/Warsaw')->format('d.m.Y H:i') ?? '';
@endphp

@section('main')
    <h1 class="hc-h1">{{ $z['tytul'] }}</h1>

    @foreach ($groups as $type => $tasks)
        <section class="hc-office-group" id="{{ $type }}" aria-labelledby="typ-{{ $type }}">
            <h2 id="typ-{{ $type }}" class="hc-h3">{{ $z['typy'][$type] }} <span class="hc-badge">{{ $tasks->count() }}</span></h2>
            @forelse ($tasks as $task)
                @php
                    $partner = $partnerOf($task);
                    $bag = 'zadanie_' . $task->getKey();
                    $automatic = $task->isAutomatic();
                    $waits = $task->waitsForNewCode();
                    $shopStatus = match (true) {
                        ! \App\Modules\Office\Domain\OfficeTask::shopAutomationEnabled() || (! $automatic && $task->willRetry()) => null,
                        $task->shop_error !== null => strtr($z['automat']['powody'][$task->shop_error], ['{godzina}' => $task->shop_next_attempt_at?->timezone('Europe/Warsaw')->format('H:i') ?? '']),
                        $automatic && $waits => $z['automat']['czeka_na_nowy'],
                        $automatic => $z['automat'][$type],
                        default => null,
                    };
                    $pairCode = null;
                    if (is_int($task->payload['pair_task_id'] ?? null)) {
                        $pairTask = \App\Modules\Office\Domain\OfficeTask::query()->find($task->payload['pair_task_id']);
                        $pairCode = $pairTask?->payload['code'] ?? null;
                    }
                @endphp
                <article class="hc-card hc-panel-card hc-office-task">
                    <dl class="hc-office-data">
                        @isset($task->payload['code'])
                            <dt>{{ $type === 'nieznana_pozycja' ? $z['pozycja'] : $z['kod'] }}</dt>
                            <dd><strong class="hc-office-code">{{ $task->payload['code'] }}</strong></dd>
                        @endisset
                        @if ($type === 'nieznana_pozycja')
                            {{-- Pozycja sklepu, nie osoba: zamiast Partnera instrukcja uzupełnienia katalogu. --}}
                            <dt>{{ $z['co_zrobic'] }}</dt>
                            <dd>{{ $z['nieznana_pozycja_tekst'] }}</dd>
                        @elseif ($type !== 'kod_niezgodny' || $partner !== null)
                            <dt>{{ $z['partner'] }}</dt>
                            <dd>
                                @if ($partner !== null)
                                    <a class="hc-link" href="/biuro/partnerzy/{{ $partner->getKey() }}">{{ $partner->imie_nazwisko }}</a> ({{ $partner->identifier ?? $t['profil']['brak'] }})
                                @else
                                    {{ $z['partner_usuniety'] }}
                                @endif
                            </dd>
                        @endif
                        <dt>{{ $t['dziennik']['kolumny']['kiedy'] }}</dt>
                        <dd>{{ strtr($z['utworzono'], ['{data}' => $date($task->created_at)]) }}</dd>
                    </dl>
                    @if ($type === 'nieznana_pozycja')
                        <p class="hc-small"><a class="hc-link" href="/biuro/katalog">{{ $z['nieznana_pozycja_link'] }}</a></p>
                    @endif
                    @if ($type === 'komplet_gabinetowy')
                        <p class="hc-small">{{ $z['komplet_tekst'] }}</p>
                    @endif
                    @if ($type === 'paczka_cashback')
                        @php($cashbackRequest = \App\Modules\Programme\Domain\CashbackRequest::query()->find($task->payload['cashback_request_id'] ?? 0))
                        @if ($cashbackRequest !== null)
                            <div class="hc-panel-instruction">
                                <h3 class="hc-panel-mini">{{ $z['paczka'] }}</h3>
                                <ul class="hc-office-list">
                                    @foreach ($cashbackRequest->items as $item)
                                        <li>{{ $item['quantity'] }} × {{ $item['name'] }}</li>
                                    @endforeach
                                </ul>
                                <p class="hc-small">{{ strtr($z['paczka_wartosc'], ['{kwota}' => \App\Modules\Partners\Presentation\Support\PanelFormat::money($cashbackRequest->value_minor)]) }}</p>
                                <p class="hc-small">{{ $z['paczka_wysylka'] }}</p>
                            </div>
                        @endif
                    @endif
                    @if ($type === 'kod_niezgodny')
                        <p>{{ $z['niezgodnosc'][$task->payload['niezgodnosc'] ?? 'brak'] }}</p>
                    @endif
                    @if ($shopStatus !== null)
                        <p role="status">{{ $shopStatus }}</p>
                    @endif
                    @if ($type === 'zaloz_kod_w_sklepie' && ! $automatic)
                        <div class="hc-panel-instruction">
                            <h3 class="hc-panel-mini">{{ $z['ustawienie'] }}</h3>
                            @if (now('Europe/Warsaw')->year >= 2027)
                                <p>{{ $z['ustawienie_tekst_2027'] }}</p>
                                <p class="hc-small">{{ $z['ustawienie_przekaz'] }}</p>
                            @else
                                <p>{{ $z['ustawienie_tekst'] }}</p>
                            @endif
                        </div>
                    @endif
                    @if ($pairCode !== null)
                        <p class="hc-small">{{ strtr($z[$automatic ? 'zmiana_automat' : 'zmiana'], $type === 'zaloz_kod_w_sklepie' ? ['{stary}' => $pairCode, '{nowy}' => $task->payload['code'] ?? ''] : ['{stary}' => $task->payload['code'] ?? '', '{nowy}' => $pairCode]) }}</p>
                    @endif
                    @if ($type === 'prosba_o_usuniecie' && $partner !== null)
                        <p class="hc-small"><a class="hc-link" href="/biuro/partnerzy/{{ $partner->getKey() }}#dane">{{ $z['usuniecie_link'] }}</a></p>
                    @endif
                    @if (\App\Modules\Office\Domain\OfficeTask::shopAutomationEnabled() && $task->shop_mode !== null)
                        <div class="hc-office-inline">
                            @foreach (array_filter(['ponow' => $task->shop_error !== null || ! $automatic, 'recznie' => $automatic]) as $action => $shown)
                                <form method="post" action="/biuro/zadania/{{ $task->getKey() }}/{{ $action }}">
                                    @csrf
                                    <input type="hidden" name="wroc" value="/biuro/zadania">
                                    <button class="hc-btn secondary" type="submit">{{ $z['automat'][$action] }}</button>
                                </form>
                            @endforeach
                        </div>
                    @endif
                    @unless ($automatic)
                    <form class="hc-form" method="post" action="/biuro/zadania/{{ $task->getKey() }}/wykonane" novalidate>
                        @csrf
                        <input type="hidden" name="wroc" value="/biuro/zadania">
                        @include('office::partials.check', ['bag' => $bag, 'id' => 'zadanie-' . $task->getKey(), 'name' => 'potwierdzenie', 'label' => $z['potwierdzenia'][$type]])
                        <button class="hc-btn secondary" type="submit">{{ $z['przycisk'] }}</button>
                    </form>
                    @endunless
                </article>
            @empty
                <p class="hc-small">{{ $z['pusto'] }}</p>
            @endforelse
        </section>
    @endforeach

    <section class="hc-office-group" aria-labelledby="wykonane-tytul">
        <h2 id="wykonane-tytul" class="hc-h3">{{ $z['wykonane_tytul'] }}</h2>
        @if ($done->isEmpty())
            <p class="hc-small">{{ $t['partnerzy']['historia_pusta'] }}</p>
        @else
            <div class="hc-office-scroll">
                <table class="hc-office-table">
                    <thead>
                        <tr>
                            <th scope="col">{{ $t['dziennik']['kolumny']['co'] }}</th>
                            <th scope="col">{{ $z['kod'] }}</th>
                            <th scope="col">{{ $t['dziennik']['kolumny']['kto'] }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($done as $task)
                            <tr>
                                <td>{{ $z['typy'][$task->type->value] }}@if ($task->isCancelled()) ({{ $z['anulowane'] }})@endif</td>
                                <td class="hc-office-code">{{ $task->payload['code'] ?? '' }}</td>
                                <td>{{ strtr($z['wykonane'], ['{kto}' => $task->done_by_system ? $z['automat']['kto'] : ($task->doneBy?->name ?? ''), '{data}' => $date($task->done_at)]) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
@endsection
