@extends('website::layout', [
    'title' => 'HCDS - program dla dietetyków i specjalistów zdrowia | dr Piotr Kaczka',
    'description' => 'Wiedza podana jako gotowe decyzje, suplementacja kliniczna PRO-NOO-BIOTICS z jawnymi warunkami współpracy i narzędzia do pracy z pacjentem. Udział bezpłatny.',
])

@section('main')
    @include('website::sections.hero')
    @include('website::sections.znasz-to')
    @include('website::sections.program')
    @include('website::sections.przewodnik')
    @include('website::sections.jak-zaczac')
@endsection
