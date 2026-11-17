@php($opinie = (require resource_path('content/opinie.php'))['przewodnik'])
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
                <p class="hc-body">W HCDS dostajesz zaplecze zbudowane w tej pracy: procedury, przypadki z gabinetów i odpowiedź, kiedy utkniesz.</p>
                <p class="hc-body">HCDS jest częścią PK VERTEX. Kim jestem i jak pracuję, sprawdzisz na ppbhc.com.</p>
                <div class="hc-btns">
                    <a class="hc-btn secondary" href="https://ppbhc.com/?utm_source=hcds&utm_medium=landing&utm_campaign=pkvertex" target="_blank" rel="noopener">Zobacz, kto za tym stoi: ppbhc.com</a>
                </div>
                <p class="hc-small">Doktor nauk biologicznych (biofizyka, IBB PAN) · EMBA w ochronie zdrowia (WUM i SGH) · publikacje m.in. w GeroScience, Nutrients i Clinical Epigenetics · wykładowca dietetyki klinicznej i sportowej</p>
            </div>
        </div>
        <div class="hc-grid-3 hc-opinions" data-reveal-group>
            @foreach ($opinie as $opinia)
                @include('website::partials.opinion', ['opinia' => $opinia])
            @endforeach
        </div>
    </div>
</section>
