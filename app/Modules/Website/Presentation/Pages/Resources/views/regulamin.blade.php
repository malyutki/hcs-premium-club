@extends('website::layout', [
    'title' => 'Regulamin programu HCDS 2026',
    'description' => 'Regulamin Programu Partnerskiego Holistic Clinical Dietetics Society (HCDS) 2026.',
])

@section('main')
    <section class="hc-section hc-legal">
        <div class="hc-container">
            {{-- Linia wersji (ustawienie regulamin_version) stoi pod tytułem, poza treścią regulaminu z regulamin.html (plik 03). --}}
            @php([$legalTitle, $legalBody] = array_pad(explode('</h1>', file_get_contents(resource_path('content/regulamin.html')), 2), 2, null))
            @if ($legalBody === null)
                <p class="hc-small hc-legal-version">{{ $regulaminVersion }}</p>
                {!! $legalTitle !!}
            @else
                {!! $legalTitle !!}</h1>
                <p class="hc-small hc-legal-version">{{ $regulaminVersion }}</p>
                {!! $legalBody !!}
            @endif
        </div>
    </section>
@endsection
