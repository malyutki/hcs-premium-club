{{-- $stronaRejestracji: na podstronie blok ma h1, a tytuł karty h2. Na landingu h2 i h3. --}}
@php
    $zgody = (require resource_path('content/zgody.php'))['teksty'];
    $doRegulaminu = static fn (string $tekst): string => preg_replace('/\{([^}]+)\}/u', '<a href="/regulamin" target="_blank" rel="noopener">$1</a>', e($tekst));
    $naglowek = ($stronaRejestracji ?? false) ? 'h1' : 'h2';
    $tytulKarty = ($stronaRejestracji ?? false) ? 'h2' : 'h3';
@endphp
<section id="rejestracja" class="hc-section dark">
    <div class="hc-container hc-signup">
        <div class="hc-signup-text">
            <{{ $naglowek }} class="hc-h2">Twoja wiedza jest gotowa. Brakuje systemu, który zamienia ją w decyzje.</{{ $naglowek }}>
            <p class="hc-body">Po założeniu konta dzieje się to, w tej kolejności:</p>
            <ol class="hc-signup-list">
                <li>Dostajesz e-mail z potwierdzeniem i linkiem do Panelu Partnera.</li>
                <li>Od razu otwierasz Bibliotekę Wiedzy i Przypadków oraz nagrania archiwalne Piątkowej Kliniki PNB.</li>
                <li>Biuro PNB Premium Club sprawdza profil i uruchamia Twój kod dla pacjentów.</li>
                <li>W najbliższy piątek o 10:00 możesz wejść na Piątkową Klinikę PNB.</li>
            </ol>
            <div class="hc-signup-contact">
                <picture>
                    <source type="image/webp" srcset="/img/hcds-h12-piotr-kaczka-96.webp 96w, /img/hcds-h12-piotr-kaczka-192.webp 192w" sizes="96px">
                    <img src="/img/hcds-h12-piotr-kaczka-192.jpg" width="96" height="96" alt="Dr Piotr Kaczka" loading="lazy" decoding="async">
                </picture>
                <p>Pytania przed rejestracją: <a href="tel:+48531198828">+48 531 198 828</a>.</p>
            </div>
        </div>
        <div class="hc-card hc-signup-card" data-bar-hide data-form-box>
            <{{ $tytulKarty }} class="hc-h3">Załóż konto w PNB Premium Club</{{ $tytulKarty }}>
            <form class="hc-form" method="post" action="#rejestracja" data-signup-form data-endpoint="{{ config('hcds.rejestracja_endpoint') }}">
                <div class="hc-field" data-field>
                    <label for="rej-imie">Imię i nazwisko</label>
                    <input id="rej-imie" name="imie_nazwisko" type="text" required maxlength="255" autocomplete="name">
                    <p class="hc-error" id="rej-imie-blad" hidden></p>
                </div>
                <div class="hc-field" data-field>
                    <label for="rej-email">E-mail</label>
                    <input id="rej-email" name="email" type="email" required maxlength="255" autocomplete="email">
                    <p class="hc-error" id="rej-email-blad" hidden></p>
                </div>
                <div class="hc-field" data-field>
                    <label for="rej-haslo">Hasło</label>
                    <div class="hc-password">
                        <input id="rej-haslo" name="haslo" type="password" required minlength="8" autocomplete="new-password">
                        <button type="button" aria-label="Pokaż hasło" aria-pressed="false" data-password-toggle>
                            <span data-eye>@icon('eye')</span>
                            <span data-eye-off hidden>@icon('eye-off')</span>
                        </button>
                    </div>
                    <p class="hc-error" id="rej-haslo-blad" hidden></p>
                </div>
                <div class="hc-field" data-field>
                    <label for="rej-zawod">Zawód</label>
                    <select id="rej-zawod" name="zawod" required>
                        <option value="">Wybierz</option>
                        @foreach (['dietetyk kliniczny', 'dietetyk sportowy', 'trener', 'fizjoterapeuta', 'farmaceuta', 'inny'] as $zawod)
                            <option value="{{ $zawod }}">{{ $zawod }}</option>
                        @endforeach
                    </select>
                    <p class="hc-error" id="rej-zawod-blad" hidden></p>
                </div>
                <div class="hc-field" data-field>
                    <label for="rej-profil">Link do profilu</label>
                    <p class="hc-small" id="rej-profil-podpowiedz">strona, Instagram, Facebook, LinkedIn</p>
                    <input id="rej-profil" name="profil_url" type="url" required maxlength="2048" inputmode="url" aria-describedby="rej-profil-podpowiedz">
                    <p class="hc-error" id="rej-profil-blad" hidden></p>
                </div>
                <div class="hc-field" data-field>
                    <label for="rej-telefon">Telefon (opcjonalnie)</label>
                    <input id="rej-telefon" name="telefon" type="tel" maxlength="32" autocomplete="tel">
                </div>
                <div class="hc-consents">
                    <div data-field>
                        <label class="hc-check"><input id="rej-regulamin" name="zgoda_regulamin" type="checkbox" required><span>{!! $doRegulaminu($zgody['zgoda_regulamin']) !!}</span></label>
                        <p class="hc-error" id="rej-regulamin-blad" hidden></p>
                    </div>
                    <div data-field>
                        <label class="hc-check"><input id="rej-apz" name="oswiadczenie_apz" type="checkbox" required><span>{{ $zgody['oswiadczenie_apz'] }}</span></label>
                        <p class="hc-error" id="rej-apz-blad" hidden></p>
                    </div>
                    <div data-field>
                        <label class="hc-check"><input id="rej-dane" name="zgoda_dane" type="checkbox" required><span>{{ $zgody['zgoda_dane'] }}</span></label>
                        <p class="hc-error" id="rej-dane-blad" hidden></p>
                    </div>
                    <div>
                        <label class="hc-check"><input id="rej-newsletter" name="newsletter" type="checkbox"><span>{{ $zgody['newsletter'] }}</span></label>
                    </div>
                </div>
                @include('website::partials.honeypot')
                <p class="hc-error" data-form-error role="alert" hidden></p>
                <button class="hc-btn primary hc-btn-block" type="submit">Zakładam konto</button>
                <p class="hc-small hc-signin">Masz już konto? <a class="hc-link" href="/panel">Zaloguj się</a></p>
            </form>
        </div>
    </div>
</section>
