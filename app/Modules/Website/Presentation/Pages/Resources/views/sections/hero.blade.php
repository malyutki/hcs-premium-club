@php($tick = '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M8 12.5l2.7 2.7L16 9.8"/></svg>')
<section id="hero">
    <div class="hc-hero">
        {{-- Modyfikator --portrait: plik jest pionowy, więc zdjęcie zajmuje prawą część hero. Po dostarczeniu oryginału poziomego (min. 2400 px) usuń modyfikator. --}}
        <div class="hc-hero-media hc-hero-media--portrait" data-hero-media>
            @include('website::partials.picture', ['name' => 'hcds-h01-hero', 'widths' => [480, 960, 1440], 'sizes' => '(max-width: 640px) 100vw, 62vw', 'alt' => 'Dr Piotr Kaczka przy stole z dietetyczką, nad notatkami', 'w' => 1440, 'h' => 1247, 'eager' => true])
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
