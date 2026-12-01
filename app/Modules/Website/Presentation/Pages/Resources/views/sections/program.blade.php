@php
    $program = require resource_path('content/program.php');
    $konsultacje = number_format($program['konsultacje'], 0, ',', "\u{00A0}");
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
    <div class="hc-container">
        <div class="hc-head hc-program-head" data-reveal>
            <h2 class="hc-h2">Nie musisz wiedzieć wszystkiego. Wystarczy, że wiesz, kogo zapytać.</h2>
            <p class="hc-lead">Trudny przypadek, wyniki, które nie składają się w całość, pacjentka na kilku lekach. Każdy z nas siedział kiedyś nad takim pacjentem i nie wiedział, od czego zacząć. Ty nie musisz latami dochodzić do odpowiedzi w pojedynkę i uczyć się na własnych błędach.</p>
            <p class="hc-lead">W HCDS masz pod ręką wiedzę z tysięcy przeanalizowanych przypadków, z lat pracy z pacjentami w gabinecie i z konsultacji, których dr Piotr Kaczka udziela dietetykom (tylko w dwóch ostatnich latach było ich {{ $konsultacje }}). Dostajesz ją od ludzi, ze sprawdzonych materiałów i z narzędzi AI opartych wyłącznie na naszym doświadczeniu: od analizy przypadku, przez plan żywieniowy, po suplementację. Znika niepokój, że czegoś nie wiesz. Zostaje decyzja, którą podejmujesz Ty.</p>
            <p class="hc-program-note">HCDS to współpraca merytoryczna i współpraca przy suplementach diety. Każdą z tych części możesz brać w swoim tempie.</p>
        </div>
    </div>
    <div class="hc-rail">
    <div class="hc-container hc-rail-stage">
        <div class="hc-grid-3 hc-rail-track">
            <article class="hc-card">
                <span class="hc-ico">@icon('message-circle')</span>
                <p class="hc-eyebrow">Wiedza i opieka merytoryczna</p>
                <h3 class="hc-h3">Zawsze masz kogo zapytać</h3>
                <p class="hc-card-desc">Uczysz się na naszym doświadczeniu, a nie na własnych błędach. A kiedy utkniesz przy pacjencie, nie zostajesz z tym w pojedynkę.</p>
                <ul class="hc-dots">
                    <li>Piątkowa Klinika PNB: piątki 10:00, 60 minut, jeden przypadek od wyniku do rekomendacji. Nagranie w ciągu 24 godzin, do tego nagrania archiwalne.</li>
                    <li>Baza „Trudne Przypadki”: przeszukujesz tematycznie bazę odpowiedzi i sprawdzasz, co zrobić z pacjentem (od poziomu Active Specialist).</li>
                    <li>E-maile konsultacyjne do dr. Kaczki przy najtrudniejszych przypadkach (od poziomu Active Specialist).</li>
                    <li>Newsletter merytoryczny.</li>
                    <li>Certyfikat HCDS do gabinetu (od poziomu Active Specialist).</li>
                </ul>
            </article>
            <article class="hc-card">
                <span class="hc-ico">@icon('monitor')</span>
                <div class="hc-soon-meta">
                    <span class="hc-badge">Wkrótce</span>
                    <p class="hc-eyebrow">Narzędzia AI oparte na naszej wiedzy</p>
                </div>
                <h3 class="hc-h3">Pytasz o przypadek. Odpowiada nasze doświadczenie.</h3>
                <p class="hc-card-desc">Nasze narzędzia AI nie szukają odpowiedzi w internecie. Poruszają się wyłącznie po wiedzy sprawdzonej w pracy z pacjentami: po przypadkach, procedurach i odpowiedziach z konsultacji. Jakbyśmy siedzieli przy Twoim biurku.</p>
                <ul class="hc-dots">
                    <li>Cała droga pacjenta w jednym miejscu: analiza przypadku, plan żywieniowy i suplementacja.</li>
                    <li>Podpowiedź tu i teraz: przed wizytą, w jej trakcie albo wieczorem, kiedy siadasz do planu.</li>
                    <li>Pytasz tyle razy, ile chcesz. Nikt Cię nie ocenia i nie ma głupich pytań.</li>
                    <li>Trudny przypadek przestaje być powodem, żeby odesłać pacjenta dalej.</li>
                    <li>Mniej godzin nad książkami i przy biurku. Więcej czasu i spokojnej głowy dla pacjenta oraz na działania marketingowe, promocyjne i pokazywanie swoich sukcesów w sieci i w mediach społecznościowych.</li>
                    <li>Narzędzie podpowiada kierunek. Decyzję zawsze podejmujesz Ty.</li>
                    <li>Nurivo Diet: zaawansowane narzędzie do wspierania decyzji dietetyka i zarządzania danymi klinicznymi. <span class="hc-badge">W przygotowaniu</span></li>
                </ul>
                <p class="hc-small hc-card-note">Nasze narzędzia AI pracują już w gabinetach innych dietetyków. Dostęp otwieramy etapami, a osoby z kontem w HCDS dostają zaproszenie jako pierwsze.</p>
            </article>
            <article class="hc-card">
                <span class="hc-ico">@icon('file-text')</span>
                <p class="hc-eyebrow">Suplementacja kliniczna PNB</p>
                <h3 class="hc-h3">Rekomendacja z uzasadnieniem</h3>
                <p class="hc-card-desc">Wiesz, co polecić i dlaczego. Receptury układał ten sam człowiek, który odpowiada na Twoje pytania, więc przy każdym składniku wiesz, po co jest w formule i kiedy go nie zalecać.</p>
                <ul class="hc-dots">
                    <li>Biblioteka Wiedzy i Przypadków: karty produktów, ulotki i karty kliniczne. Materiały, z których uczysz się we własnym tempie, od pierwszego dnia.</li>
                    <li>Materiały dla pacjenta do wydania w gabinecie.</li>
                    <li>@copy('Komplet gabinetowy „Suplementacja kliniczna PRO-NOO-BIOTICS”: Katalog produktów, Procedury suplementacyjne, Suplementacja jako element dietoterapii. Imienny egzemplarz po trzech kolejnych miesiącach powyżej poziomu Registered Partner.')</li>
                    <li>Program partnerski: prowizja do 21%, cashback w produktach, niższa cena dla Twojego pacjenta.</li>
                    <li>Panel Partnera: konto, w którym widzisz punkty, poziom, prowizję i ranking.</li>
                </ul>
                <p class="hc-small hc-card-note">@copy('PRO-NOO-BIOTICS to suplementy diety.')</p>
            </article>
        </div>
    </div>
    </div>
    <div class="hc-container">
        <p class="hc-program-line">Pacjent wychodzi z planem. Ty kończysz dzień ze spokojną głową.</p>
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
