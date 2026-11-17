@php
    $covers = [
        ['hcds-h03a-okladka-katalog-produktow', 'Okładka: Katalog produktów, część 1 z 3'],
        ['hcds-h03b-okladka-procedury-suplementacyjne', 'Okładka: Procedury suplementacyjne, część 2 z 3'],
        ['hcds-h03c-okladka-suplementacja-w-dietoterapii', 'Okładka: Suplementacja jako element dietoterapii, część 3 z 3'],
    ];
    $parts = [
        ['Część 1. Katalog produktów', 'Co masz do dyspozycji: skład i działanie każdego składnika. Pięć obszarów, od metabolizmu i jelit po hormony, układ nerwowy i układ ruchu.'],
        ['Część 2. Procedury suplementacyjne', 'Co podać przy konkretnym problemie: protokoły, dawkowanie i czas terapii.'],
        ['Część 3. Suplementacja jako element dietoterapii', 'Jak ją wprowadzić, uzasadnić i utrzymać. Także rozmowa z pacjentem o koszcie.'],
    ];
@endphp
<section id="program" class="hc-section hc-bg-mint">
    <div class="hc-rail">
    <div class="hc-container hc-rail-stage">
        <div class="hc-head" data-reveal>
            <h2 class="hc-h2">Trzy rzeczy w jednym miejscu.</h2>
            <p class="hc-lead">HCDS to współpraca merytoryczna i współpraca przy suplementach diety. Dostajesz wiedzę, opiekę i narzędzia. Każdą z tych części możesz brać w swoim tempie.</p>
        </div>
        <div class="hc-grid-3 hc-rail-track">
            <article class="hc-card">
                <span class="hc-ico">@icon('message-circle')</span>
                <p class="hc-eyebrow">Wiedza i opieka merytoryczna</p>
                <h3 class="hc-h3">Ktoś, kogo możesz zapytać</h3>
                <ul class="hc-dots">
                    <li>Piątkowa Klinika PNB: piątki 10:00, 60 minut, jeden przypadek od wyniku do rekomendacji. Nagranie w ciągu 24 godzin, do tego nagrania archiwalne.</li>
                    <li>Baza „Trudne Przypadki”: przeszukujesz tematycznie bazę odpowiedzi i sprawdzasz, co zrobić z pacjentem (od poziomu Active Specialist).</li>
                    <li>E-maile konsultacyjne do dr. Kaczki przy najtrudniejszych przypadkach (od poziomu Active Specialist).</li>
                    <li>Newsletter merytoryczny.</li>
                </ul>
            </article>
            <article class="hc-card">
                <span class="hc-ico">@icon('file-text')</span>
                <p class="hc-eyebrow">Suplementacja kliniczna PNB</p>
                <h3 class="hc-h3">Rekomendacja z uzasadnieniem</h3>
                <ul class="hc-dots">
                    <li>Biblioteka Wiedzy i Przypadków: karty produktów, ulotki i karty kliniczne. Materiały, z których uczysz się we własnym tempie, od pierwszego dnia.</li>
                    <li>@copy('Komplet gabinetowy „Suplementacja kliniczna PRO-NOO-BIOTICS”: Katalog produktów, Procedury suplementacyjne, Suplementacja jako element dietoterapii. Imienny egzemplarz po trzech kolejnych miesiącach powyżej poziomu Registered Partner.')</li>
                    <li>Program partnerski: prowizja 10-20%, cashback w produktach, niższa cena dla Twojego pacjenta.</li>
                </ul>
                <p class="hc-small hc-card-note">@copy('PRO-NOO-BIOTICS to suplementy diety.')</p>
            </article>
            <article class="hc-card">
                <span class="hc-ico">@icon('monitor')</span>
                <p class="hc-eyebrow">Narzędzia do pracy z pacjentem</p>
                <h3 class="hc-h3">Mniej papieru, więcej porządku</h3>
                <ul class="hc-dots">
                    <li>Panel Partnera: konto, w którym widzisz punkty, poziom, prowizję i ranking.</li>
                    <li>Materiały dla pacjenta do wydania w gabinecie.</li>
                    <li>Certyfikat HCDS do gabinetu (od poziomu Active Specialist).</li>
                    <li>Nurivo Diet: zaawansowane narzędzie do wspierania decyzji dietetyka i zarządzania danymi klinicznymi. <span class="hc-badge">W przygotowaniu</span></li>
                </ul>
            </article>
        </div>
    </div>
    </div>
    <div class="hc-container">
        <h3 class="hc-subhead" data-reveal>Tak wyglądają materiały, z których korzystasz.</h3>
        <div class="hc-split-40">
            <article class="hc-card" data-reveal>
                <p class="hc-eyebrow">Biblioteka Wiedzy i Przypadków · od pierwszego dnia</p>
                <ul class="hc-dots">
                    <li>@copy('**Karty produktów.** Komu polecić, co jest w składzie, z czym łączyć i jak odpowiedzieć na pytania pacjenta.')</li>
                    <li>@copy('**Ulotki.** Materiał, który wydajesz pacjentowi razem z planem.')</li>
                    <li>@copy('**Karty kliniczne.** Od czego zaczyna się problem, dla kogo jest produkt, jak go stosować i jak poprowadzić pacjenta, co mówi literatura o każdym składniku i na co uważać. Na końcu bibliografia i ściąga na jedną kartkę.')</li>
                </ul>
            </article>
            <article class="hc-card" data-reveal>
                <p class="hc-eyebrow">@copy('Komplet gabinetowy „Suplementacja kliniczna PRO-NOO-BIOTICS” · imienny, po trzech kolejnych miesiącach powyżej poziomu Registered Partner')</p>
                <div class="hc-covers">
                    @foreach ($covers as [$name, $alt])
                        <span>@include('website::partials.picture', ['name' => $name, 'widths' => [240, 480], 'sizes' => '170px', 'alt' => $alt, 'w' => 480, 'h' => 679])</span>
                    @endforeach
                </div>
                <div class="hc-parts">
                    @foreach ($parts as [$title, $text])
                        <div>
                            <h3>{{ $title }}</h3>
                            <p class="hc-small">{{ $text }}</p>
                        </div>
                    @endforeach
                </div>
            </article>
        </div>
    </div>
</section>
