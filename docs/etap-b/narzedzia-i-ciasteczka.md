# Narzędzia, ciasteczka i pamięć przeglądarki na premiumclub.pro-noo-biotics.com

Lista dla Piotra do tekstu informacji o cookies i Polityki prywatności (plik 03, wiersz „Informacja o cookies i baner zgody”). Stan z 17.11.2026, sprawdzony w kodzie: strona (landing, `/rejestracja`, `/regulamin`), Panel Partnera (`/panel`) i Panel Biura HCDS (`/biuro`). Przy każdej pozycji jest plik, w którym to widać.

## W skrócie

- Strony landingu (`/`, `/rejestracja`, `/regulamin`) nie ustawiają żadnych ciasteczek. Nie mają sesji ani CSRF (`app/Modules/Website/Presentation/Pages/Routes/web.php`, trasy poza grupą `web`). To samo dotyczy wysłania formularza rejestracji i listy oczekujących Akademii (`/api/rejestracja`, `/api/lista-akademii`) oraz linku potwierdzającego adres e-mail.
- Panel Partnera i Panel Biura używają tylko dwóch ciasteczek niezbędnych do działania: ciasteczka sesji i `XSRF-TOKEN`. Oba powstają przy pierwszym wejściu na `/panel` albo `/biuro`, także na ekranie logowania.
- Nie ma dziś żadnej analityki, pikseli reklamowych ani map ciepła. Nie ma Google Analytics, Google Tag Managera, Meta Pixela ani podobnych skryptów.
- Czcionki są na naszym serwerze. Strona nie łączy się z Google Fonts.
- Jedyna usługa zewnętrzna ładowana w przeglądarce to odtwarzacz YouTube w trybie bez ciasteczek, dopiero po kliknięciu w film z opinią.

## Ciasteczka (cookies)

| Nazwa | Gdzie | Po co | Ważność | Atrybuty | Źródło w kodzie |
|:--|:--|:--|:--|:--|:--|
| `__Host-hcds-session` w produkcji (lokalnie `hcds-session`) | tylko Panel Partnera i Panel Biura | sesja zalogowanej osoby; bez niej logowanie nie działa | 60 minut bezczynności (Biuro: wylogowanie po 30 minutach bezczynności) | `HttpOnly`, `SameSite=Lax`, w produkcji `Secure` | `config/session.php` (`cookie` z `SESSION_COOKIE`, `lifetime` z `SESSION_LIFETIME`, `http_only`, `same_site`, `secure`), `.env.example` wiersze 20-28, `app/Modules/Office/Presentation/Http/Middleware/OfficeIdleTimeout.php` |
| `XSRF-TOKEN` | tylko Panel Partnera i Panel Biura | ochrona formularzy przed podszyciem (CSRF) | jak sesja, 60 minut | bez `HttpOnly` (tak działa ten mechanizm w Laravelu), `SameSite=Lax`, w produkcji `Secure` | grupa `web` w trasach `app/Modules/Partners/Presentation/Http/Routes/routes.php` i `app/Modules/Office/Presentation/Http/Routes/routes.php`; ciasteczko tworzy `PreventRequestForgery` z Laravela |

Uwagi:

- Nazwa ciasteczka sesji pochodzi ze zmiennej `SESSION_COOKIE`. Bez niej Laravel użyłby nazwy z `APP_NAME` (np. `hcds-session`). Plan etapu B (5.3) i `.env.example` ustalają w produkcji `__Host-hcds-session` z `SESSION_SECURE_COOKIE=true`.
- Panel i Biuro nie mają opcji „zapamiętaj mnie”, więc nie ma długotrwałego ciasteczka logowania (`app/Modules/Partners/Domain/Partner.php`, `$rememberTokenName = ''`).
- Oba ciasteczka są niezbędne do działania usługi, o którą prosi użytkownik (logowanie), więc nie wymagają zgody. Dlatego Panel i Biuro nie pokazują baneru zgód (`app/Modules/Partners/Presentation/Resources/views/layout.blade.php`, komentarz na górze).

## Pamięć przeglądarki (localStorage i sessionStorage)

To nie są ciasteczka i nie trafiają do serwera, ale warto je wymienić w informacji o cookies.

| Klucz | Rodzaj | Gdzie | Co zapisuje | Jak długo | Źródło w kodzie |
|:--|:--|:--|:--|:--|:--|
| `hcds-consent` | `localStorage` | strony landingu | wybór z baneru zgód: `all` („Akceptuj”) albo `necessary` („Tylko niezbędne”) | do wyczyszczenia danych przeglądarki | `resources/js/app.js` (stała `CONSENT_KEY`), baner `app/Modules/Website/Presentation/Pages/Resources/views/partials/consent.blade.php` |
| `hcds-utm` | `sessionStorage` | strony landingu | parametry UTM z adresu wejścia (`utm_source`, `utm_medium`, `utm_campaign`, `utm_content`), żeby wysłać je razem z rejestracją albo zapisem na listę Akademii | do zamknięcia karty przeglądarki | `resources/js/app.js` (stała `UTM_KEY`) |

Uwagi:

- Wybór z baneru jest dziś tylko zapisywany. Żaden skrypt nie zależy od niego, bo nie ma analityki. Tekst baneru („Używam plików cookie do działania strony i statystyk.”) mówi o statystykach na zapas, na czas, gdy analityka dojdzie (plik 03: skrypty analityczne dopiero po zgodzie).
- Parametry UTM zapisane przy koncie albo na liście Akademii widzi Biuro HCDS (plik 02, T25).
- Panel Partnera i Panel Biura nie używają `localStorage` ani `sessionStorage` (`resources/js/panel.js`).

## Usługi zewnętrzne

| Usługa | Kiedy | Co się dzieje | Źródło w kodzie |
|:--|:--|:--|:--|
| YouTube, domena `youtube-nocookie.com` | dopiero po kliknięciu w film z opinią na landingu | przeglądarka ładuje odtwarzacz YouTube w trybie ograniczonych ciasteczek; przed kliknięciem strona nie łączy się z YouTube ani z `ytimg.com` (okładki filmów są na naszym serwerze); bez JavaScriptu jest zwykły link do youtube.com w nowej karcie | `resources/js/app.js` (adres `https://www.youtube-nocookie.com/embed/...`), `app/Modules/Website/Presentation/Pages/Resources/views/sections/opinie.blade.php`, test `tests/Feature/PagesTest.php` (`test_opinion_videos_load_nothing_from_youtube_before_a_click`) |
| Poczta SMTP, skrzynka w LH.pl | po rejestracji, przy odzyskiwaniu hasła, przy decyzjach Biura i przy logowaniu do Biura | e-maile systemowe (np. „Potwierdź adres”, „Twój kod działa”) wychodzą z serwera przez SMTP LH.pl, port 587 ze STARTTLS; odpowiedzi trafiają na `sekretariat@pro-noo-biotics.com` (Reply-To); dane skrzynki jeszcze do uzupełnienia | `config/mail.php`, `.env.example` wiersze 32-42 |

Czego nie ma:

- Czcionek z Google Fonts ani innych zewnętrznych czcionek: Fraunces i Plus Jakarta Sans leżą w `public/fonts` i są wczytywane z `resources/css/fonts.css` (adresy `/fonts/...`).
- Skryptów, stylów i obrazów z innych domen. Film dr. Kaczki w sekcji przewodnika jest plikiem na naszym serwerze (`resources/content/film.php`, `/video/...`).
- Analityki, pikseli, map ciepła, czatu, reCAPTCHA. Formularze chroni sprawdzenie pochodzenia zapytania, limity i ukryte pole, bez usług zewnętrznych.

Linki do stron partnerów (pro-noo-biotics.com, ppbhc.com, nurivo.pl) i do profili specjalistów otwierają się w nowej karcie dopiero po kliknięciu. Nie ładują niczego na naszej stronie.

## Dane po stronie serwera (dla porządku)

Nie są to ciasteczka, ale mogą być potrzebne w Polityce prywatności:

- Tabela `sessions` w bazie: identyfikator sesji, adres IP i nazwa przeglądarki zalogowanej osoby (`app/Modules/SharedKernel/Infrastructure/Database/Migrations/2026_11_17_100002_create_sessions_table.php`).
- Dziennik działań Biura i Partnerów z adresem IP (`audit_log`). Plan etapu B (5.8) zakłada usuwanie adresów IP po 90 dniach; to sprzątanie nie jest jeszcze uruchomione w harmonogramie.
- Limity prób (logowanie, formularze) w pamięci podręcznej serwera, liczone po adresie IP i adresie e-mail.

## Kiedy ta lista się zmieni

Przy dodaniu analityki, piksela reklamowego, newslettera (etap C) albo nowego osadzonego narzędzia. Każde takie narzędzie trzeba dopisać tutaj i w Polityce prywatności, a skrypty analityczne uruchamiać dopiero po zgodzie z baneru.
