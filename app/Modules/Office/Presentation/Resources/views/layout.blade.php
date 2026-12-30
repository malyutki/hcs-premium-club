{{-- Biuro HCDS: te same tokeny i komponenty co Panel Partnera, bez baneru zgód (tylko niezbędne ciasteczka sesji), poza wyszukiwarkami. --}}
@php
    $officeUser = auth('office')->user();
    $navItems = ['start' => '/biuro', 'profile' => '/biuro/profile', 'kody' => '/biuro/kody', 'zadania' => '/biuro/zadania', 'partnerzy' => '/biuro/partnerzy', 'zamowienia' => '/biuro/zamowienia', 'zamkniecie' => '/biuro/zamkniecie', 'rozliczenia' => '/biuro/rozliczenia', 'katalog' => '/biuro/katalog',
        'lista' => '/biuro/lista-akademii', 'szablony' => '/biuro/szablony', 'ustawienia' => '/biuro/ustawienia', 'dokumenty' => '/biuro/dokumenty', 'biblioteka' => '/biuro/biblioteka', 'klinika' => '/biuro/klinika', 'dziennik' => '/biuro/dziennik'];
    $currentPath = '/' . trim(request()->path(), '/');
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
    <link rel="preload" href="/fonts/plus-jakarta-sans-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/panel.js'])
</head>
<body class="hc-panel-body hc-office-body">
    <header class="hc-panel-header">
        <div class="hc-container hc-panel-header-row">
            <a class="hc-mark" href="/biuro">PNB Premium Club<small>{{ $t['marka'] }}</small></a>
            @if ($officeUser !== null)
                <div class="hc-panel-nav hc-office-nav">
                    <nav aria-label="{{ $t['nawigacja']['etykieta'] }}">
                        <ul>
                            @foreach ($navItems as $key => $href)
                                @php
                                    $active = $href === '/biuro' ? $currentPath === '/biuro' : str_starts_with($currentPath, $href);
                                @endphp
                                <li><a href="{{ $href }}" @if ($active) aria-current="page" @endif>{{ $t['nawigacja'][$key] }}</a></li>
                            @endforeach
                        </ul>
                    </nav>
                    <form method="post" action="/biuro/wyloguj">
                        @csrf
                        <button class="hc-panel-logout" type="submit">{{ $t['nawigacja']['wyloguj'] }}</button>
                    </form>
                </div>
            @endif
        </div>
    </header>
    <main id="tresc" class="hc-panel hc-office">
        <div class="hc-container hc-panel-inner{{ ($narrow ?? false) ? ' is-narrow' : '' }}">
            @if (session('biuro_status'))
                <p class="hc-panel-flash" role="status">{{ session('biuro_status') }}</p>
            @endif
            @if (session('biuro_error'))
                <p class="hc-panel-flash is-error" role="alert">@icon('circle-alert')<span>{{ session('biuro_error') }}</span></p>
            @endif
            @yield('main')
        </div>
    </main>
</body>
</html>
