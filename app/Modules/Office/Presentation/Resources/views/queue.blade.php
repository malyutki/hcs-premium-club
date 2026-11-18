@extends('office::layout', ['title' => $t['profil']['kolejka_tytul']])

@section('main')
    <div class="hc-panel-head">
        <h1 class="hc-h1">{{ $t['profil']['kolejka_tytul'] }}</h1>
        <p class="hc-body">{{ $t['profil']['kolejka_wstep'] }}</p>
    </div>

    @forelse ($partners as $partner)
        <section class="hc-card hc-panel-card hc-office-profile" aria-labelledby="profil-{{ $partner->getKey() }}">
            <div class="hc-panel-card-head">
                <h2 id="profil-{{ $partner->getKey() }}" class="hc-h3">{{ $partner->imie_nazwisko }}</h2>
                <a class="hc-link" href="/biuro/partnerzy/{{ $partner->getKey() }}">{{ $t['profil']['karta'] }}</a>
            </div>
            @include('office::partials.profile', ['partner' => $partner])
            @include('office::partials.profile-actions', ['partner' => $partner, 'wroc' => '/biuro/profile'])
        </section>
    @empty
        <div class="hc-panel-notice"><p>{{ $t['profil']['kolejka_pusta'] }}</p></div>
    @endforelse
@endsection
