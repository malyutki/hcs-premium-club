@php
    $menu = [
        ['Program', 'program'],
        ['Warunki współpracy', 'warunki'],
        ['Punkty', 'punkty'],
        ['Akademia', 'akademia'],
        ['Opinie', 'opinie'],
        ['Pytania', 'pytania'],
    ];
@endphp
<header id="naglowek" class="hc-header" data-header>
    <div class="hc-container hc-header-row">
        <a class="hc-mark" href="/">HCDS<small>Holistic Clinical Dietetics Society</small></a>
        <nav class="hc-header-links" aria-label="Menu główne">
            @foreach ($menu as [$label, $id])
                <a href="{{ $anchor }}#{{ $id }}">{{ $label }}</a>
            @endforeach
        </nav>
        <div class="hc-header-acts">
            <a class="hc-link" href="/klub">Zaloguj do Klubu HCDS</a>
            <a class="hc-btn primary" href="{{ $anchor }}#rejestracja">Zakładam konto</a>
        </div>
        <button class="hc-menu-toggle" type="button" aria-label="Menu" aria-expanded="false" aria-controls="hc-menu" data-menu-toggle>
            <span data-menu-open>@icon('menu')</span>
            <span data-menu-close hidden>@icon('x')</span>
        </button>
    </div>
    <nav id="hc-menu" class="hc-menu" aria-label="Menu" hidden data-menu>
        <div class="hc-container">
            @foreach ($menu as [$label, $id])
                <a href="{{ $anchor }}#{{ $id }}">{{ $label }}</a>
            @endforeach
            <a class="hc-link" href="/klub">Zaloguj do Klubu HCDS</a>
        </div>
    </nav>
</header>
