@extends('website::layout', [
    'title' => 'Załóż konto w PNB Premium Club',
    'description' => 'Konto zakładasz w kilka minut. Udział bezpłatny. Bez MLM.',
])

@section('main')
    @include('website::partials.rejestracja', ['stronaRejestracji' => true])
@endsection
