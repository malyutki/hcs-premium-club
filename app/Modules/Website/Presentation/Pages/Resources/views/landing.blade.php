@extends('website::layout', [
    'title' => 'PNB Premium Club - program dla dietetyków i specjalistów zdrowia | dr Piotr Kaczka',
    'description' => 'Wiedza podana jako gotowe decyzje, suplementacja kliniczna PRO-NOO-BIOTICS z jawnymi warunkami współpracy i narzędzia do pracy z pacjentem. Udział bezpłatny.',
])

@push('head')
    @include('website::partials.structured-data')
@endpush

@section('main')
    @include('website::sections.hero')
    @include('website::sections.znasz-to')
    @include('website::sections.program')
    @include('website::sections.przewodnik')
    @include('website::sections.jak-zaczac')
    @include('website::sections.warunki')
    @include('website::sections.punkty')
    @include('website::sections.akademia')
    @include('website::sections.opinie')
    @include('website::sections.dla-kogo')
    @include('website::sections.pytania')
    @include('website::partials.rejestracja')
@endsection
