@php($anchor = request()->is('/') ? '' : '/')
<!doctype html>
<html lang="pl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }}</title>
    <meta name="description" content="{{ $description }}">
    @if (config('hcds.noindex'))
    <meta name="robots" content="noindex, nofollow">
    @endif
    <link rel="preload" href="/fonts/fraunces-latin-opsz-normal.woff2" as="font" type="font/woff2" crossorigin>
    <link rel="preload" href="/fonts/plus-jakarta-sans-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
    <script>document.documentElement.classList.add('js')</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body>
    @include('website::partials.header')
    <main id="tresc">
        @yield('main')
    </main>
    @include('website::partials.footer')
    @include('website::partials.bar')
</body>
</html>
