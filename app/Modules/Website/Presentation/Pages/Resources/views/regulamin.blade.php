@extends('website::layout', [
    'title' => 'Regulamin programu HCDS 2026',
    'description' => 'Regulamin Programu Partnerskiego Holistic Clinical Dietetics Society (HCDS) 2026.',
])

@section('main')
    <section class="hc-section hc-legal">
        <div class="hc-container">
            {!! file_get_contents(resource_path('content/regulamin.html')) !!}
        </div>
    </section>
@endsection
