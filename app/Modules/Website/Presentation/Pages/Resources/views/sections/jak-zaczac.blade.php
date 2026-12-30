@php
    $steps = [
        ['Zakładasz konto', 'Podajesz dane i link do swojego profilu. Od razu masz status Registered Partner i dostęp do Panelu Partnera: Biblioteki Wiedzy i Przypadków, Piątkowej Kliniki PNB i nagrań archiwalnych.'],
        ['Ustalasz swój kod', 'W Panelu wpisujesz kod, który chcesz dawać pacjentom. Biuro PNB Premium Club sprawdza profil i uruchamia kod tak szybko, jak to możliwe. Z kodem pacjent płaci mniej, a jego zamówienie zapisuje się na Twoim koncie. Ty odbierasz prowizję za wdrożenie skutecznej suplementacji w dietoterapii.'],
        ['Pracujesz po swojemu', 'Układasz plan dla pacjenta tak jak zawsze. Punkty, poziom, prowizję i miejsce w rankingu widzisz w Panelu Partnera.'],
    ];
@endphp
<section id="jak-zaczac" class="hc-section dark">
    <svg class="hc-wave" viewBox="0 0 1440 48" preserveAspectRatio="none" aria-hidden="true" focusable="false"><path d="M0 48V30C180 6 360 0 600 14s420 32 840 2v32z"/></svg>
    <div class="hc-container">
        <div class="hc-head" data-reveal>
            <h2 class="hc-h2">Trzy kroki. Pierwszy zajmuje kilka minut.</h2>
        </div>
    </div>
    <div class="hc-steps">
        @foreach ($steps as $index => [$title, $text])
            <div class="hc-step">
                <div class="hc-container hc-step-in">
                    <div class="hc-step-txt">
                        <span class="sr-only">KROK {{ $index + 1 }}</span>
                        <h3>{{ $title }}</h3>
                        <p>{{ $text }}</p>
                    </div>
                    <span class="n" aria-hidden="true">{{ $index + 1 }}</span>
                </div>
            </div>
        @endforeach
    </div>
    <div class="hc-container">
        <div class="hc-center" data-reveal>
            <a class="hc-btn primary" href="#rejestracja">Zakładam konto</a>
        </div>
    </div>
</section>
