@php($tick = '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.7 2.7L16 9.8"/></svg>')
<section id="hero">
    <div class="hc-hero">
        {{-- Film Piotra z 31.12.2026: ostatnia klatka przechodzi w pierwszą, więc wystarcza loop, bez przenikania. Okładka to pierwsza klatka. --}}
        <div class="hc-hero-media">
            <video class="hc-hero-film" autoplay muted loop playsinline preload="metadata" width="1920" height="1080" poster="/video/premium-club-hero-dlugi-okladka.jpg" aria-label="Dietetyczka przy biurku uczestniczy w szkoleniu online prowadzonym przez dr. Piotra Kaczkę">
                <source src="/video/premium-club-hero-dlugi-720p.mp4" type="video/mp4" media="(max-width: 768px)">
                <source src="/video/premium-club-hero-dlugi-1080p.mp4" type="video/mp4">
            </video>
        </div>
        <div class="hc-hero-shade"></div>
        <div class="hc-container hc-hero-inner">
            <div class="hc-hero-text">
                <p class="hc-eyebrow">PNB Premium Club · program partnerski <span class="nb">PRO-NOO-BIOTICS</span> · dla dietetyków i specjalistów zdrowia</p>
                <h1 class="hc-h1">@words('Jutro w gabinecie wiesz, co zrobić.') <em>@words('I nie zostajesz z tym', 6) <span class="hc-slot" aria-hidden="true" data-faces>@foreach (['przanowska', 'kapinos', 'kucharski', 'rossudowska'] as $twarz)<img src="/img/hcds-portret-{{ $twarz }}-128.jpg" width="128" height="128" alt="">@endforeach</span> @words('w pojedynkę.', 11)</em></h1>
                <p class="hc-lead">PNB Premium Club to program dr. Piotra Kaczki. Dostajesz:</p>
                <ul class="hc-checks">
                    <li>{!! $tick !!}<span>Wiedzę podaną jako gotowe decyzje</span></li>
                    <li>{!! $tick !!}<span>Suplementację kliniczną <span class="nb">PRO-NOO-BIOTICS</span> z jawnymi warunkami współpracy</span></li>
                    <li>{!! $tick !!}<span>Narzędzia do pracy z pacjentem</span></li>
                </ul>
                <div class="hc-btns">
                    <a class="hc-btn primary" href="#rejestracja">Zakładam konto</a>
                    <a class="hc-btn on-dark" href="#warunki">Zobacz warunki współpracy</a>
                </div>
                <p class="hc-small">Udział bezpłatny. Bez MLM. Konto zakładasz w kilka minut.</p>
            </div>
            <figure class="hc-quote">
                <img class="hc-av s48" src="/img/hcds-portret-przanowska-128.jpg" width="48" height="48" alt="Klaudia Przanowska">
                <div>
                    <p>„Największą wartością tej współpracy jest poczucie, że nie jestem sama z trudnymi decyzjami.”</p>
                    <p class="who">Klaudia Przanowska, dietetyk · <a class="hc-link" href="#opinie">Zobacz opinie</a></p>
                </div>
            </figure>
        </div>
    </div>
    <div class="hc-strip-band">
        <div class="hc-container">
            <div class="hc-strip">
                <div>Główny konsultant merytoryczny sieci APZ</div>
                <div>46 procedur suplementacyjnych</div>
                <div>1 097 konsultacji dla dietetyków w 2025 roku</div>
                <div>Piątkowa Klinika PNB: co tydzień, na żywo</div>
            </div>
        </div>
    </div>
</section>
