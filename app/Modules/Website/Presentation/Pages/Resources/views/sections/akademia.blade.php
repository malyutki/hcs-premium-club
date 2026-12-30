@php($akademia = require resource_path('content/akademia.php'))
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
                    <p class="hc-eyebrow">Akademia HCDS</p>
                </div>
                <h3 class="hc-h3">Nauka, po której wiesz, co zrobić z pacjentką jutro.</h3>
                <p class="hc-small">Prowadzą: dr Piotr Kaczka i Marta Ciapczyńska.</p>
                <p class="hc-body">Nie uczymy od nowa fizjologii. Uczymy decyzji i rozmowy z pacjentem. Zaczynamy od warsztatów stacjonarnych.</p>
                <div class="hc-academy-workshop">
                    <b>Warsztaty stacjonarne</b>
                    <p class="hc-body">Dwa dni w małej grupie, na prawdziwych przypadkach: od pierwszej wizyty i wywiadu po decyzję i plan dla pacjenta. Tego nie zrobi za Ciebie żadne narzędzie.</p>
                </div>
                <p class="hc-body">W programie między innymi: proporcje makro i szablony pod jednostki chorobowe, pacjentka na pięciu lekach, plateau i wyjście z terapii GLP-1.</p>
                <div class="hc-waitlist-box" data-form-box>
                    <form class="hc-waitlist" method="post" action="#akademia" data-waitlist-form data-endpoint="{{ config('hcds.lista_endpoint') }}">
                        <div class="hc-waitlist-row">
                            <div class="hc-field" data-field>
                                <label for="lista-email">Twój e-mail</label>
                                <input id="lista-email" name="email" type="email" required maxlength="255" autocomplete="email">
                                <p class="hc-error" id="lista-email-blad" hidden></p>
                            </div>
                            <div class="hc-field">
                                <label for="lista-miasto">Najbliższe miasto (opcjonalnie)</label>
                                <select id="lista-miasto" name="miasto">
                                    <option value="">Wybierz</option>
                                    @foreach ($akademia['miasta'] as $miasto)
                                        <option value="{{ $miasto }}">{{ $miasto }}</option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <button class="hc-btn secondary" type="submit">Zapisz mnie na listę oczekujących</button>
                        @include('website::partials.honeypot')
                        <p class="hc-error" data-form-error role="alert" hidden></p>
                        <p class="hc-small">Jedna wiadomość, gdy ogłosimy terminy i miasta. Bez dat, dopóki nie są pewne.</p>
                        <p class="hc-small hc-admin-note">{!! preg_replace('/\{([^}]+)\}/u', '<a href="/polityka-prywatnosci">$1</a>', e($akademia['administrator'])) !!}</p>
                    </form>
                </div>
            </article>
            <div class="hc-soon-col">
                <article class="hc-card hc-soon" data-reveal>
                    <div class="hc-soon-meta">
                        <span class="hc-badge">W przygotowaniu</span>
                        <p class="hc-eyebrow">Nurivo Diet · narzędzie</p>
                    </div>
                    <h3 class="hc-h3">Wyniki badań pacjenta w jednym miejscu.</h3>
                    <p class="hc-body">Zaawansowane narzędzie do wspierania decyzji dietetyka i zarządzania danymi klinicznymi. Wgrywasz wyniki, a Nurivo Diet je porządkuje: historia, porównania, przeliczanie jednostek, szybkie podsumowanie przed wizytą. Bez interpretacji klinicznej. Decyzja zostaje u Ciebie.</p>
                    <div class="hc-btns hc-soon-action">
                        <a class="hc-btn secondary" href="https://nurivo.pl?utm_source=premiumclub&utm_medium=landing&utm_campaign=pkvertex" target="_blank" rel="noopener">Zapisz się na testy w nurivo.pl</a>
                    </div>
                </article>
                <article class="hc-card hc-soon" data-reveal>
                    <div class="hc-soon-meta">
                        <span class="hc-badge">W przygotowaniu</span>
                        <p class="hc-eyebrow">Narzędzia AI PNB Premium Club</p>
                    </div>
                    <h3 class="hc-h3">Nasze doświadczenie. Na jedno kliknięcie.</h3>
                    <p class="hc-body">Narzędzia AI, które poruszają się wyłącznie po naszej wiedzy: od analizy przypadku, przez plan żywieniowy, po suplementację. Pracują już w gabinetach innych dietetyków. Decyzja zawsze zostaje u Ciebie.</p>
                    <p class="hc-body">Dostęp otwieramy etapami. Osoby z kontem w PNB Premium Club dostają zaproszenie jako pierwsze.</p>
                    <div class="hc-soon-action"><a class="hc-link" href="#rejestracja">Zakładam konto</a></div>
                </article>
            </div>
        </div>
    </div>
</section>
