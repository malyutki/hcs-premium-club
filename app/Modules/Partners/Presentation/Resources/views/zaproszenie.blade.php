@extends('partners::layout', ['title' => $t['zaproszenie']['tytul'], 'narrow' => true])

@php
    $z = $t['zaproszenie'];
    $zgody = (require resource_path('content/zgody.php'))['teksty'];
    $doRegulaminu = static fn (string $tekst): string => preg_replace('/\{([^}]+)\}/u', '<a href="/regulamin" target="_blank" rel="noopener">$1</a>', e($tekst));
    $bag = $errors->getBag('zaproszenie');
@endphp

@section('main')
    <section class="hc-card hc-panel-card" aria-labelledby="zaproszenie-tytul">
        <h1 id="zaproszenie-tytul" class="hc-h2">{{ $z['tytul'] }}</h1>
        <p class="hc-body">{{ strtr($z['wstep'], ['{email}' => $email]) }}</p>
        <form class="hc-form" method="post" action="{{ $action }}" novalidate>
            @csrf
            <input type="email" value="{{ $email }}" autocomplete="username" hidden>
            @include('partners::partials.field', ['bag' => 'zaproszenie', 'id' => 'zaproszenie-haslo', 'name' => 'password', 'password' => true, 'label' => $z['haslo'], 'hint' => $t['haslo']['nowe_podpowiedz'], 'autocomplete' => 'new-password', 'attrs' => 'minlength="8"'])
            <div class="hc-consents">
                @foreach ([...$consents, 'newsletter'] as $name)
                    @php($error = $bag->first($name))
                    <div>
                        <label class="hc-check"><input id="zaproszenie-{{ $name }}" name="{{ $name }}" type="checkbox" value="1" @checked(old($name) === '1') @if ($name !== 'newsletter') required @endif @if ($error) aria-invalid="true" aria-describedby="zaproszenie-{{ $name }}-blad" @endif><span>{!! $doRegulaminu($zgody[$name]) !!}</span></label>
                        @if ($error)
                            <p class="hc-error" id="zaproszenie-{{ $name }}-blad">@icon('circle-alert')<span>{{ $error }}</span></p>
                        @endif
                    </div>
                @endforeach
            </div>
            <button class="hc-btn primary hc-btn-block" type="submit">{{ $z['przycisk'] }}</button>
        </form>
    </section>
@endsection
