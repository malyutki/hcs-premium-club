{{-- Panel Partnera: bez baneru zgód (tylko niezbędne ciasteczka sesji), zawsze poza wyszukiwarkami. --}}
@php
    $partner = auth('partner')->user();
    $nav = $partner !== null && ! $partner->isLockedOut();
@endphp
<!doctype html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} - {{ $t['tytul'] }}</title>
    <meta name="robots" content="noindex, nofollow">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="icon" href="/favicon-32.png" type="image/png" sizes="32x32">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <link rel="preload" href="/fonts/fraunces-latin-opsz-normal.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="/fonts/plus-jakarta-sans-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/panel.js'])
</head>
<body class="hc-panel-body">
    <header class="hc-panel-header">
        <div class="hc-container hc-panel-header-row">
            <a class="hc-mark" href="/panel">HCDS<small>{{ $t['marka'] }}</small></a>
            @if ($partner !== null)
                <div class="hc-panel-nav">
                    @if ($nav)
                        <nav aria-label="{{ $t['nawigacja']['etykieta'] }}">
                            <ul>
                                <li><a href="/panel" @if (request()->is('panel')) aria-current="page" @endif>{{ $t['nawigacja']['start'] }}</a></li>
                                @if ($partner->activeCode() !== null)
                                    <li><a href="/panel/rozliczenia" @if (request()->is('panel/rozliczenia')) aria-current="page" @endif>{{ $t['nawigacja']['rozliczenia'] }}</a></li>
                                @endif
                                <li><a href="/panel/zamowienia" @if (request()->is('panel/zamowienia')) aria-current="page" @endif>{{ $t['nawigacja']['zamowienia'] }}</a></li>
                                <li><a href="/panel/ranking" @if (request()->is('panel/ranking')) aria-current="page" @endif>{{ $t['nawigacja']['ranking'] }}</a></li>
                                <li><a href="/panel/cashback" @if (request()->is('panel/cashback')) aria-current="page" @endif>{{ $t['nawigacja']['cashback'] }}</a></li>
                                <li><a href="/panel/biblioteka" @if (request()->is('panel/biblioteka*') || request()->is('panel/dokumenty')) aria-current="page" @endif>{{ $t['nawigacja']['biblioteka'] }}</a></li>
                                <li><a href="/panel/klinika" @if (request()->is('panel/klinika')) aria-current="page" @endif>{{ $t['nawigacja']['klinika'] }}</a></li>
                                <li><a href="/panel/ustawienia" @if (request()->is('panel/ustawienia')) aria-current="page" @endif>{{ $t['nawigacja']['ustawienia'] }}</a></li>
                            </ul>
                        </nav>
                    @endif
                    <form method="post" action="/panel/wyloguj">
                        @csrf
                        <button class="hc-panel-logout" type="submit">{{ $t['nawigacja']['wyloguj'] }}</button>
                    </form>
                </div>
            @endif
        </div>
    </header>
    <main id="tresc" class="hc-panel">
        <div class="hc-container hc-panel-inner{{ ($narrow ?? false) ? ' is-narrow' : '' }}">
            @if (session('panel_status'))
                <p class="hc-panel-flash" role="status">{{ session('panel_status') }}</p>
            @endif
            @if (session('panel_error'))
                <p class="hc-panel-flash is-error" role="alert">@icon('circle-alert')<span>{{ session('panel_error') }}</span></p>
            @endif
            @yield('main')
        </div>
    </main>
    <footer class="hc-panel-footer">
        <div class="hc-container">
            <p>{{ $t['stopka']['pytania'] }} <a href="tel:+48531198828">{{ $t['stopka']['telefon'] }}</a>, <a href="mailto:{{ $t['stopka']['email'] }}">{{ $t['stopka']['email'] }}</a></p>
            <p><a href="/">{{ $t['stopka']['strona'] }}</a></p>
        </div>
    </footer>
</body>
</html>
