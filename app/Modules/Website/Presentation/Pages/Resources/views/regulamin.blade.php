@extends('website::layout', [
    'title' => 'Regulamin programu HCDS 2026',
    'description' => 'Regulamin Programu Partnerskiego Holistic Clinical Dietetics Society (HCDS) 2026.',
])

@section('main')
    <section class="hc-section hc-legal">
        <div class="hc-container">
            {{-- Linia wersji (ustawienie regulamin_version) stoi pod tytułem, poza treścią regulaminu z regulamin.html (plik 03). --}}
            {{-- Z34: do czasu regulaminu z nową nazwą. --}}
            <p class="hc-small hc-legal-note">{{ (require resource_path('content/panel.php'))['dokumenty']['nowa_nazwa'] }}</p>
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
