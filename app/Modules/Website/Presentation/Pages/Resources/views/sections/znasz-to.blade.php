@php
    $cards = [
        ['clipboard-list', 'Wyniki, osiem leków i jedno pytanie', 'Pacjentka kładzie na biurku badania i listę leków. Normy znasz. Trudniej połączyć kilka parametrów w jedną rekomendację.'],
        ['wallet', 'Pauza przed ceną', 'Wiesz, co zaproponować, i wiesz dlaczego. Zacinasz się w chwili, gdy trzeba powiedzieć, ile to kosztuje.'],
        ['shopping-bag', 'Polecasz, a pacjent kupuje gdzie indziej', 'Na wizycie deklaruje, że zamówi. Potem szuka tańszego zamiennika albo kupuje w innym sklepie.'],
        ['scale', 'Dietetyk czy sprzedawca', 'Rekomendacja ma być częścią planu. Tymczasem masz wrażenie, że w połowie wizyty zamieniasz się w sprzedawcę.'],
        ['message-circle-question', 'Trudny przypadek i cisza', 'Nie ma kogo zapytać. Decyzję podejmujesz w pojedynkę, a bezradność męczy bardziej niż sama praca.'],
        ['graduation-cap', 'Kolejny certyfikat, ten sam poniedziałek', 'Masa teorii, a nikt nie mówi, co dokładnie zrobić z pacjentem jutro. Brakuje schematu postępowania.'],
    ];
    $stats = [
        ['83%', 'kandydatów do pracy w zawodzie deklaruje brak jakiegokolwiek doświadczenia.', 'Źródło: Raport rynku pracy w zawodzie dietetyka 2022, dietetykpraca.pl, analiza 100 CV, Polska'],
        ['41%', 'dietetyków w polskim badaniu ankietowym zadeklarowało objawy wypalenia zawodowego.', 'Źródło: Kozłowska i wsp., Scientific Reports 2026, N=145, Polska'],
        ['19%', 'dietetyków zarabia poniżej płacy minimalnej. Mediana to 6 000 zł netto.', 'Źródło: badanie płacowe dietetycy.org.pl, styczeń 2026, N=304, Polska'],
        ['23,2%', 'dietetyków uznało swoją wiedzę o interakcjach lek-żywność za wystarczającą w praktyce, choć 93,4% miało ten temat na studiach.', 'Źródło: Beirão i wsp., BMC Medical Education 2026, N=151, Portugalia'],
    ];
@endphp
<section id="znasz-to" class="hc-section hc-section--flush">
    <div class="hc-container">
        <div class="hc-deck">
        <div class="hc-head" data-reveal>
            <h2 class="hc-h2 hc-h2--poster">Znasz to?</h2>
            <p class="hc-lead">Sześć sytuacji, o których dietetycy mówią najczęściej. Jeśli rozpoznajesz choć dwie, czytaj dalej.</p>
        </div>
        <div class="hc-grid-3" data-reveal-group>
            @foreach ($cards as [$icon, $title, $text])
                <article class="hc-card" data-reveal data-pick>
                    <span class="hc-ico">@icon($icon)</span>
                    <h3 class="hc-h3">{{ $title }}</h3>
                    <p class="hc-body">{{ $text }}</p>
                </article>
            @endforeach
        </div>
        </div>
        <div class="hc-gap-pin">
            <p class="hc-gap-line" data-gap-line><span>@words('To nie Twoja wada.') <em>@words('To luka w systemie kształcenia.', 4)</em></span></p>
        </div>
    </div>
    <div class="hc-stats-band">
        <div class="hc-container">
            <div class="hc-stats" data-reveal-group data-draw>
                @foreach ($stats as [$number, $text, $source])
                    <div class="hc-stat" data-reveal>
                        <p class="n">{{ $number }}</p>
                        <span class="hc-meter" aria-hidden="true" style="--v:{{ (float) str_replace(',', '.', $number) / 100 }}"></span>
                        <p class="t">{{ $text }}</p>
                        <p class="hc-small">{{ $source }}</p>
                    </div>
                @endforeach
            </div>
            <p class="hc-stats-note" data-reveal>W ankiecie wśród dietetyków sieci APZ (sierpień 2026, N=31) 35% wskazało cenę dla pacjenta jako przeszkodę w rekomendacji, a 29% dyskomfort związany z rolą sprzedawcy.</p>
        </div>
    </div>
</section>
