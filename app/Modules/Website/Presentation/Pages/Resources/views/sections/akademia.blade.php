<section id="akademia" class="hc-section">
    <div class="hc-container">
        <div class="hc-head" data-reveal>
            <h2 class="hc-h2">Co dochodzi w kolejnych miesiącach.</h2>
        </div>
        <div class="hc-grid-2" data-reveal-group>
            <article class="hc-card hc-soon" data-reveal>
                <div class="hc-soon-photo">
                    @include('website::partials.picture', ['name' => 'hcds-h08-akademia', 'widths' => [480, 960, 1200], 'sizes' => '(max-width: 640px) 100vw, 540px', 'alt' => 'Dr Piotr Kaczka prowadzi wykład dla dietetyków', 'w' => 1200, 'h' => 750])
                </div>
                <div class="hc-soon-meta">
                    <span class="hc-badge">W przygotowaniu</span>
                    <p class="hc-eyebrow">Akademia HCDS · kurs</p>
                </div>
                <h3 class="hc-h3">Kurs, po którym wiesz, co zrobić z pacjentką jutro.</h3>
                <p class="hc-body">Nie uczymy od nowa fizjologii. Uczymy decyzji. Dwa poziomy: Basic i Premium.</p>
                <ul class="hc-dots">
                    <li>Proporcje makro i szablony pod jednostki chorobowe.</li>
                    <li>Pacjentka na pięciu lekach: co robi dietetyk.</li>
                    <li>Plateau i wyjście z terapii GLP-1.</li>
                </ul>
                <div class="hc-waitlist-box" data-form-box>
                    <form class="hc-waitlist" method="post" action="#akademia" data-waitlist-form data-endpoint="{{ config('hcds.lista_endpoint') }}">
                        <div class="hc-field" data-field>
                            <label for="lista-email">Twój e-mail</label>
                            <div class="hc-waitlist-row">
                                <input id="lista-email" name="email" type="email" required autocomplete="email">
                                <button class="hc-btn secondary" type="submit">Zapisz mnie na listę oczekujących</button>
                            </div>
                            <p class="hc-error" id="lista-email-blad" hidden></p>
                        </div>
                        @include('website::partials.honeypot')
                        <p class="hc-error" data-form-error role="alert" hidden></p>
                        <p class="hc-small">Jedna wiadomość, gdy kurs ruszy. Bez daty, dopóki nie jest pewna.</p>
                    </form>
                </div>
            </article>
            <article class="hc-card hc-soon" data-reveal>
                <div class="hc-soon-meta">
                    <span class="hc-badge">W przygotowaniu</span>
                    <p class="hc-eyebrow">Nurivo Diet · narzędzie</p>
                </div>
                <h3 class="hc-h3">Wyniki badań pacjenta w jednym miejscu.</h3>
                <p class="hc-body">Zaawansowane narzędzie do wspierania decyzji dietetyka i zarządzania danymi klinicznymi. Wgrywasz wyniki, a Nurivo Diet je porządkuje: historia, porównania, przeliczanie jednostek, szybkie podsumowanie przed wizytą. Bez interpretacji klinicznej. Decyzja zostaje u Ciebie.</p>
                <div class="hc-btns hc-soon-action">
                    <a class="hc-btn secondary" href="https://nurivo.pl?utm_source=hcds&utm_medium=landing&utm_campaign=pkvertex" target="_blank" rel="noopener">Zapisz się na testy w nurivo.pl</a>
                </div>
            </article>
        </div>
    </div>
</section>
