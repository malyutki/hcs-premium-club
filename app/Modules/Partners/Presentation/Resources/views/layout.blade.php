{{-- Panel Partnera: bez baneru zgód (tylko niezbędne ciasteczka sesji), zawsze poza wyszukiwarkami. --}}
@php
    $partner = auth('partner')->user();
    $nav = $partner !== null && ! $partner->isLockedOut() && ! $partner->invitationPending();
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
    {{-- Klasa js od razu, żeby menu na telefonie nie mignęło rozwinięte przed załadowaniem skryptu.
         Gdy panel.js się nie załaduje, po zdarzeniu load klasa znika i menu zostaje widoczne. --}}
    <script>document.documentElement.classList.add('js');addEventListener('load',function(){if(!window.hcPanelReady)document.documentElement.classList.remove('js')})</script>
    @vite(['resources/css/app.css', 'resources/js/panel.js'])
</head>
<body class="hc-panel-body">
    @php
        $item = static fn (string $href, string $label, bool $current): string => '<li><a href="' . $href . '"' . ($current ? ' aria-current="page"' : '') . '>' . e($label) . '</a></li>';
        $n = $t['nawigacja'];
    @endphp
    <header class="hc-panel-header">
        <div class="hc-container hc-panel-header-row">
            <a class="hc-mark" href="/panel">PNB Premium Club<small>{{ $t['marka'] }}</small></a>
            @if ($partner !== null)
                {{-- Na telefonie menu zwija się pod tym przyciskiem; bez skryptu przycisk jest ukryty, a menu widoczne. --}}
                <button class="hc-panel-menu-toggle" type="button" aria-expanded="false" aria-controls="panel-menu" data-menu-toggle>@icon('menu')<span>{{ $n['menu'] }}</span></button>
            @endif
        </div>
    </header>
    <div class="hc-container hc-panel-shell{{ $partner !== null ? ' has-menu' : '' }}">
        @if ($partner !== null)
            <div class="hc-panel-menu" id="panel-menu" data-menu>
                @if ($nav)
                    <nav aria-label="{{ $n['etykieta'] }}">
                        <p class="hc-panel-menu-group" id="menu-program">{{ $n['grupy']['program'] }}</p>
                        <ul aria-labelledby="menu-program">
                            {!! $item('/panel', $n['start'], request()->is('panel')) !!}
                            {!! $item('/panel/zamowienia', $n['zamowienia'], request()->is('panel/zamowienia')) !!}
                            {!! $item('/panel/ranking', $n['ranking'], request()->is('panel/ranking')) !!}
                            {!! $item('/panel/cashback', $n['cashback'], request()->is('panel/cashback')) !!}
                        </ul>
                        <p class="hc-panel-menu-group" id="menu-wiedza">{{ $n['grupy']['wiedza'] }}</p>
                        <ul aria-labelledby="menu-wiedza">
                            {!! $item('/panel/biblioteka', $n['biblioteka'], request()->is('panel/biblioteka*') || request()->is('panel/dokumenty')) !!}
                            {!! $item('/panel/klinika', $n['klinika'], request()->is('panel/klinika')) !!}
                        </ul>
                        <p class="hc-panel-menu-group" id="menu-konto">{{ $n['grupy']['konto'] }}</p>
                        <ul aria-labelledby="menu-konto">
                            @if ($partner->activeCode() !== null)
                                {!! $item('/panel/rozliczenia', $n['rozliczenia'], request()->is('panel/rozliczenia')) !!}
                            @endif
                            {!! $item('/panel/ustawienia', $n['ustawienia'], request()->is('panel/ustawienia')) !!}
                        </ul>
                    </nav>
                @endif
                <form class="hc-panel-menu-logout" method="post" action="/panel/wyloguj">
                    @csrf
                    <button class="hc-panel-logout" type="submit">{{ $n['wyloguj'] }}</button>
                </form>
            </div>
        @endif
        <main id="tresc" class="hc-panel">
            <div class="hc-panel-inner{{ ($narrow ?? false) ? ' is-narrow' : '' }}">
                @if (session('panel_status'))
                    <p class="hc-panel-flash" role="status">{{ session('panel_status') }}</p>
                @endif
                @if (session('panel_error'))
                    <p class="hc-panel-flash is-error" role="alert">@icon('circle-alert')<span>{{ session('panel_error') }}</span></p>
                @endif
                @yield('main')
            </div>
        </main>
    </div>
    <footer class="hc-panel-footer">
        <div class="hc-container">
            <p>{{ $t['stopka']['pytania'] }} <a href="tel:+48531198828">{{ $t['stopka']['telefon'] }}</a>, <a href="mailto:{{ $t['stopka']['email'] }}">{{ $t['stopka']['email'] }}</a></p>
            <p><a href="/">{{ $t['stopka']['strona'] }}</a></p>
        </div>
    </footer>
</body>
</html>
