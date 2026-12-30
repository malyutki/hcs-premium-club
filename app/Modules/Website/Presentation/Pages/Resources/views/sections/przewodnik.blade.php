@php($opinie = (require resource_path('content/opinie.php'))['przewodnik'])
@php($film = require resource_path('content/film.php'))
<section id="przewodnik" class="hc-section">
    <div class="hc-container">
        <div class="hc-guide">
            <div class="hc-guide-photo" data-draw data-wipe>
                @include('website::partials.picture', ['name' => 'hcds-h04-przewodnik', 'widths' => [480, 960, 1280], 'sizes' => '(max-width: 900px) 100vw, (max-width: 1200px) 44vw, calc(50vw - 140px)', 'alt' => 'Dr Piotr Kaczka siedzi wśród dietetyków podczas zjazdu', 'w' => 1280, 'h' => 1600])
            </div>
            <div class="hc-guide-text" data-reveal>
                <p class="hc-eyebrow">dr Piotr Kaczka, PhD, EMBA · Ekspert ds. żywienia funkcjonalnego i suplementacji klinicznej</p>
                <h2 class="hc-h2">Kto jest po drugiej stronie.</h2>
                <p class="hc-body">Wiem, jak wygląda Twój dzień: godziny analiz, trudne przypadki, szukanie przyczyny zamiast gaszenia objawów. Od lat robię to razem z dietetykami sieci APZ (Dobry Dietetyk, Fit Dietetyk) jako ich główny konsultant merytoryczny.</p>
                <p class="hc-body">@copy('Jestem autorem receptur wszystkich preparatów PRO-NOO-BIOTICS. Wcześniej, w latach 2010-2021, pracowałem w Olimp Laboratories, od specjalisty R&D do dyrektora. Dlatego o każdym składniku mogę powiedzieć, po co jest w formule i kiedy go nie zalecać.')</p>
                <p class="hc-body">W PNB Premium Club dostajesz zaplecze zbudowane w tej pracy: procedury, przypadki z gabinetów i odpowiedź, kiedy utkniesz. Teraz zamykamy tę wiedzę w narzędziach AI, żeby była przy Tobie tu i teraz, kiedy siedzisz nad konkretnym pacjentem.</p>
                <p class="hc-body">PNB Premium Club jest częścią PK VERTEX. Kim jestem i jak pracuję, sprawdzisz na ppbhc.com.</p>
                <div class="hc-btns">
                    <a class="hc-btn secondary" href="https://ppbhc.com/?utm_source=premiumclub&utm_medium=landing&utm_campaign=pkvertex" target="_blank" rel="noopener">Zobacz, kto za tym stoi: ppbhc.com</a>
                </div>
                <p class="hc-small">Doktor nauk biologicznych (biofizyka, IBB PAN) · EMBA w ochronie zdrowia (WUM i SGH) · publikacje m.in. w GeroScience, Nutrients i Clinical Epigenetics · wykładowca dietetyki klinicznej i sportowej</p>
            </div>
        </div>
        <div class="hc-film-block" data-reveal>
            <div class="hc-film{{ $film['pionowy'] ? ' is-vertical' : '' }}" data-video data-src="{{ $film['src'] }}">
                @if ($film['okladka'])
                    @include('website::partials.picture', $film['pionowy']
                        ? ['name' => $film['okladka'], 'widths' => [360, 720], 'sizes' => '360px', 'alt' => $film['alt'], 'w' => 720, 'h' => 1280]
                        : ['name' => $film['okladka'], 'widths' => [720, 1440], 'sizes' => '(max-width: 760px) 100vw, 720px', 'alt' => $film['alt'], 'w' => 1440, 'h' => 810])
                @endif
                <button class="play" type="button" aria-label="Odtwórz film: dr Piotr Kaczka" @disabled($film['src'] === '')><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4.5v15l13-7.5z"/></svg></button>
            </div>
            <p class="hc-small">{{ $film['podpis'] }}</p>
            <a class="hc-link" href="#rejestracja">Zakładam konto</a>
        </div>
        <div class="hc-grid-3 hc-opinions" data-reveal-group>
            @foreach ($opinie as $opinia)
                @include('website::partials.opinion', ['opinia' => $opinia])
            @endforeach
        </div>
    </div>
</section>
