# Etap B: rejestracja, logowanie, kod zniżkowy, panel Biura

Plan z 17.11.2026, wersja 2 (po dwóch niezależnych przeglądach: zgodność ze specyfikacją oraz bezpieczeństwo i architektura). Źródła: paczka Piotra z 13.11.2026 (`docs/sources/HCDS_POPRAWKI_2026-11-13/`): plik 00 (kolejność etapów), plik 02 rozdziały 1-4 (oraz 15-17 w zakresie potrzebnym tu), plik 03 (dokumenty i zgody). Przegląd sklepu PNB (`~/code/pronoobiotics`) z tego samego dnia.

## 1. Decyzje

| Sprawa | Decyzja | Kto |
|:--|:--|:--|
| Kod zniżkowy w sklepie | Ręcznie: po zatwierdzeniu Biuro zakłada kod w adminie sklepu. HCDS ma interfejs `ShopCodes` z adapterem ręcznym; adapter API sklepu powstanie osobno w `pronoobiotics`. | Użytkownik, 17.11 |
| Poczta | SMTP skrzynki LH.pl, port 587 ze STARTTLS (Hetzner blokuje 25 i 465), przez kolejkę. `Reply-To: sekretariat@pro-noo-biotics.com` (v1 §0.12). Newsletter później (etap C). | Użytkownik, 17.11 |
| Baza | PostgreSQL 18 w osobnym kontenerze projektu `hcds-production` (ta sama wersja co sklep). Testy na SQLite w pamięci. | Plan |
| Sesje, cache, kolejka w produkcji | `database` (dziś obraz ma `array`, przez co sesje i limity nie przetrwałyby zapytania). | Przegląd |
| Panel Biura | Własny, w Blade, w tokenach z v1. Bez nowych zależności. | Plan |
| Drugi krok logowania Biura | Jednorazowy kod 6 cyfr e-mailem, wysyłany od razu (bez kolejki), plus polecenie `artisan` awaryjne. | Plan |
| Dwa konta na jeden e-mail | Bez drugiego konta. Formularz pokazuje ten sam sukces, a na adres idzie „masz już konto” (z limitem wysyłek). Nie zdradzamy obcym, czy adres jest w bazie. | Plan, do akceptacji Piotra |
| Potwierdzenie adresu | Logowanie działa od razu, ale propozycja kodu i każde zatwierdzenie przez Biuro wymagają potwierdzonego e-maila. Chroni przed kontem na cudzy adres. | Przegląd |
| Zapamiętaj mnie | Brak, i dla Partnera, i dla Biura (inaczej nie działa wylogowanie po bezczynności). | Przegląd |
| Stabilny adres | Warunek wdrożenia podglądu z prawdziwymi rejestracjami: nazwany tunel Cloudflare na subdomenie albo `hcds.pl` z `noindex`. Bez tego linki w e-mailach są błędne od pierwszego wdrożenia. | Do decyzji użytkownika |

## 2. Zakres

**W etapie B:**

1. Baza, migracje, kolejka i harmonogram (jeden kontener `worker` z `queue:work` i harmonogramem).
2. `POST` rejestracji (`HCDS_REJESTRACJA_ENDPOINT`) i listy oczekujących Akademii (`HCDS_LISTA_ENDPOINT`), z UTM (Z8).
3. Potwierdzenie adresu e-mail linkiem podpisanym.
4. Logowanie Partnera pod `/panel`, wylogowanie, wylogowanie po bezczynności, odzyskiwanie hasła, blokady.
5. Panel Partnera w wersji etapu B: propozycja kodu, stan kodu, identyfikator, dane do rozliczeń po uruchomieniu kodu, ustawienia konta. Karty etapu C z informacją „w przygotowaniu”.
6. Panel Biura pod `/biuro`: kolejka profili, kody, zadania, Partnerzy z UTM i eksport, lista oczekujących z eksportem, szablony e-maili, ustawienia, dziennik, eksport i usunięcie danych jednej osoby.
7. E-maile: Potwierdź adres, Twój kod działa, Popraw swój kod, Potrzebujemy uzupełnienia, Odzyskiwanie hasła, powiadomienie Biura o nowym profilu, kod logowania Biura, „masz już konto”.
8. Plik 03: wersja Regulaminu i wersja treści zgód zapisane przy koncie; teksty zgód w jednym pliku; widoczna data wersji na `/regulamin`; lista narzędzi i ciasteczek dla Piotra.
9. Zmiana `app.js`: błędy pól z serwera przy polach, komunikat przy limicie (429).
10. Wdrożenie podglądu po zgodzie użytkownika: PostgreSQL, worker, kopia bazy, nowy `deploy.sh`.

**Do decyzji (sekcja 9):** minimalne „Dokumenty programu” w Panelu (Regulamin PDF i Tabela Punktów tylko po zalogowaniu).

**Poza etapem B** (etap C albo osobne zadania): zamówienia, punkty, poziomy, zamknięcie miesiąca, prowizja, cashback, ranking, Biblioteka, Piątkowa Klinika, e-maile konsultacyjne, certyfikat, newsletter, API sklepu PNB, Polityka prywatności i Regulamin serwisu (teksty dostarczy Piotr).

## 3. Moduły

Układ jak w `app/Modules/Website` i w sklepie: `Domain`, `Application`, `Infrastructure`, `Presentation`.

| Moduł | Zawartość |
|:--|:--|
| `app/Modules/Partners` | Konto Partnera, rejestracja, potwierdzenie e-maila, logowanie, reset hasła, kod zniżkowy, identyfikator, dane do rozliczeń, ustawienia konta, widoki `/panel`. |
| `app/Modules/Office` | Konta Biura, logowanie z kodem e-mail, kolejka profili, zadania, Partnerzy, lista oczekujących, szablony, ustawienia, dziennik, eksporty. Widoki `/biuro`. |
| `app/Modules/Academy` | Zapis na listę oczekujących (osobna tabela, administrator PPBHC). |
| `app/Modules/SharedKernel` | Ustawienia w bazie, dziennik działań, szablony e-maili, interfejs `ShopCodes`, bezpieczny CSV, limity. |

Strony landingu zostają bez sesji (bez ciasteczek przed zgodą). Sesja i CSRF tylko w grupach `/panel` i `/biuro`.

## 4. Dane

| Tabela | Najważniejsze kolumny |
|:--|:--|
| `partners` | id, imie_nazwisko, email (unikalny; przycięty i małymi literami przed zapisem), password (bcrypt, najwyżej 72 bajty), zawod, profil_url, telefon, email_verified_at, profile_status (`nowy`, `dopytanie`, `zatwierdzony`, `odrzucony`, `zamkniety`), excluded, office_note, identifier (unikalny), identifier_number (unikalny), level (`registered_partner`), utm_source/medium/campaign/content, regulamin_version, regulamin_accepted_at, consents_version, apz_declared_at, data_consent_at, newsletter_consent_at, deletion_requested_at, timestamps |
| `partner_billing` | partner_id, nip, nazwa_firmy, adres_faktury, adres_wysylki |
| `discount_codes` | id, partner_id (nullable, `ON DELETE SET NULL`), code (unikalny w całej tabeli, na zawsze), kind (`pierwszy`, `zmiana`), status (`proponowany`, `do_poprawy`, `aktywny`, `wylaczony`, `odrzucony`), office_reason, shop_confirmed_at, approved_at, deactivated_at. Propozycje zmiany kodu też tu, więc jeden indeks pilnuje unikalności wszystkiego. |
| `identifier_counter` | prefix, last_number (wiersz blokowany przy nadawaniu) |
| `office_tasks` | id, type (`zaloz_kod_w_sklepie`, `wylacz_kod_w_sklepie`, `prosba_o_usuniecie`), subject, payload, done_at, done_by |
| `academy_waitlist` | id, email (unikalny), miasto, utm_*, consent_text_version, created_at, updated_at |
| `office_users` | id, name, email, password, role (`biuro`, `piotr`) |
| `office_login_codes` | office_user_id, code_hmac, expires_at, used_at, attempts |
| `settings` | key, value (json) |
| `email_templates` | key, subject, body, updated_by |
| `audit_log` | id, actor_type, actor_id, action, subject_type, subject_id, changes (json), created_at |
| `password_reset_tokens`, `sessions`, `jobs`, `failed_jobs`, `cache`, `cache_locks` | standard Laravel |

## 5. Zachowanie

### 5.1 Rejestracja (`POST /api/rejestracja`, plik 02 §2)

- JSON z formularza z v1, bez zmian pól i komunikatów; dochodzą `utm_*` (już wysyłane przez `app.js`).
- Walidacja jak w v1: wymagane pola, e-mail, hasło 8-72 bajty, `zawod` z sześciu opcji, `profil_url` http(s), trzy zgody `accepted`.
- Odpowiedź 422: `{"errors": {"pole": "kod"}}` z kodami `required`, `email`, `password`, `select`, `url`, `consent`. `app.js` mapuje je na istniejące `MESSAGES` i ustawia fokus na pierwszym błędnym polu. 429: nowy komunikat (do akceptacji Piotra).
- Ochrona antyspamowa (nie CSRF, bo endpoint nie korzysta z ciasteczek): ścisła zgodność `Origin` z `APP_URL` (brak nagłówka = odrzucenie), wymagany `Content-Type: application/json`, limit ciała 16 KB w Caddy dla `/api/*`, limity: 20 na IP na godzinę i 3 na adres e-mail na godzinę. Pułapkę `firma` wysyła teraz też `app.js`, a serwer odrzuca zgłoszenie po cichu (200).
- IP klienta: zaufany jest tylko kontener tunelu (stała podsieć compose), a nie cała 172.16.0.0/12; IPv6 liczone po /64.
- Zapis: konto `registered_partner`, `profile_status = nowy`, bez kodu; daty zgód; `regulamin_version` i `consents_version`; newsletter tylko gdy zaznaczony.
- Po zapisie (kolejka): „Potwierdź adres” (link podpisany, 48 h), powiadomienie Biura.
- Ten sam e-mail: bez nowego konta, 200, „masz już konto” (najwyżej 1 na 15 minut i 3 na dobę na adres).
- Komunikat sukcesu z v1 i Z1h.

### 5.2 Lista oczekujących Akademii (`POST /api/lista-akademii`)

- `email` wymagany, `miasto` z `resources/content/akademia.php` albo puste, `utm_*`, wersja tekstu informacji o administratorze.
- Ponowny zapis aktualizuje miasto. Osobna tabela i eksport (plik 03). Te same zabezpieczenia co rejestracja.
- Potwierdzenie zapisu e-mailem (double opt-in): do decyzji Piotra, sekcja 9.

### 5.3 Logowanie Partnera (plik 02 §3)

- `GET /panel` bez sesji: ekran logowania. Po zalogowaniu ekran startowy.
- Niepotwierdzony e-mail: baner z prośbą o potwierdzenie i przycisk „wyślij ponownie” (z limitem jak wyżej). Bez potwierdzenia nie da się zaproponować kodu.
- Link potwierdzający nie loguje. Linki budowane wyłącznie z `APP_URL` (`URL::forceRootUrl`), `trustHosts` w `bootstrap/app.php`.
- Blokady: 5 nieudanych prób na e-mail i IP, 10 na sam e-mail, potem 15 minut przerwy. Regeneracja sesji po zalogowaniu.
- Odzyskiwanie hasła: link 60 minut, jednorazowy, ta sama odpowiedź dla znanego i nieznanego adresu; po zmianie hasła wylogowanie z innych sesji.
- Sesja: 60 minut bezczynności, ciasteczko `__Host-hcds-session` (`Secure`, `HttpOnly`, `SameSite=Lax`).
- Tylko HTTPS: w produkcji przekierowanie na https dla `/panel*` i `/biuro*`; HSTS po przejściu na własną domenę.
- Nagłówki na `/panel*` i `/biuro*`: `X-Robots-Tag: noindex, nofollow`, `Cache-Control: no-store`, `X-Frame-Options: DENY`; `robots.txt` blokuje oba.
- Odrzucony, wykluczony albo zamknięty profil: logowanie działa, Panel pokazuje tylko informację i kontakt (do potwierdzenia przez Piotra).

### 5.4 Kod zniżkowy (plik 02 §4)

- Pierwsze wejście bez kodu i z potwierdzonym e-mailem: formularz „Wpisz kod dla pacjentów”.
- Reguły z ustawień: 4-16 znaków, `[A-Z0-9]`; wpis zamieniany na wielkie litery.
- Dostępność (`GET /panel/kod/sprawdz`, limit zapytań): kodu nie ma w `discount_codes` (żaden status i rodzaj), kod nie pasuje do `^{prefiks}\d+$` dla obecnego i dawnych prefiksów (T29), kodu nie ma na liście kodów sklepu.
- Lista kodów sklepu: adapter `ManualShopCodes` czyta listę wklejoną przez Biuro w ustawieniach (eksport z admina sklepu) z datą aktualizacji. Zastępcze T28 do czasu API.
- Partner poprawia propozycję, dopóki Biuro jej nie zatwierdzi.
- Po aktywacji: kod z „kopiuj” i instrukcją dla pacjenta; osobno identyfikator z dopiskiem o rankingu.
- Zmiana kodu: propozycja `kind = zmiana`; po zatwierdzeniu stary `wylaczony`, nowy `aktywny`, zadania „wyłącz stary kod w sklepie” i „załóż nowy”.
- Zamknięcie, wykluczenie albo usunięcie konta: aktywny kod `wylaczony` i zadanie „wyłącz w sklepie” (plik 02, wiersz 70).

### 5.5 Weryfikacja przez Biuro (plik 02 §4 i §15)

- Kolejka: profile `nowy` i `dopytanie`, najstarsze na górze; dane, link do profilu, UTM, kod, stan potwierdzenia e-maila.
- Profil: **zatwierdź** (tylko z potwierdzonym e-mailem; nadaje identyfikator), **odrzuć** (powód obowiązkowy, e-mail „Potrzebujemy uzupełnienia”), **dopytaj** (ten sam szablon), **notatka**, **wykluczenie**.
- Kod: **zatwierdź** (tworzy zadanie „załóż w sklepie”; kod jest `aktywny` dopiero po zaznaczeniu w zadaniu, że kod założono w sklepie z ustawieniem: 5% na wszystkie produkty i zestawy, bez produktów w promocji, nie łączy się z innymi kodami), **odeślij do poprawy** (powód, e-mail „Popraw swój kod”).
- Profil w porządku, kod do poprawy: identyfikator nadany, kod `do_poprawy`.
- Po aktywacji kodu: e-mail „Twój kod działa”; Panel prosi o NIP, dane do faktury i adres wysyłki.
- Identyfikator: `DB::transaction(..., 3)`, wiersz `identifier_counter` i wiersz Partnera z `lockForUpdate()`, warunek `identifier IS NULL`, numeracja od 1, bez sekwencji PostgreSQL. Unikalność kodu sprawdzana ponownie w transakcji zatwierdzenia, `UniqueConstraintViolationException` obsłużony komunikatem.
- Dziennik: każde działanie Biura (kto, kiedy, co), także eksporty i nieudane logowania.

### 5.6 Biuro: dostęp

- Konta zakłada `php artisan hcds:biuro-dodaj` (hasło wpisywane ukryte).
- Logowanie: hasło, potem kod 6 cyfr e-mailem (10 minut, jednorazowy, HMAC-SHA256, `hash_equals`, najwyżej 3 kody na 15 minut, blokada konta po 10 błędach łącznie). Sesja regenerowana po haśle i po kodzie. Bezczynność 30 minut.
- Awaryjnie `php artisan hcds:biuro-kod {email}` wypisuje kod, gdy poczta nie działa.
- Role `biuro` i `piotr`; w etapie B te same uprawnienia.

### 5.7 Szablony e-maili (plik 02 §16)

- Tabela `email_templates` z domyślnymi tekstami z `resources/content/emaile.php`, edytowalna w Biurze (temat, treść, znaczniki `{imie}`, `{kod}`, `{link}`, `{powod}`).
- Piotr napisze treści sam (plik 02, wiersz 296). Do tego czasu robocze teksty, oznaczone; nie wysyłamy ich prawdziwym osobom przed akceptacją.

### 5.8 Dane osobowe (plik 02 §17, plik 03)

- Tylko pola z §7 Regulaminu.
- Partner: zmiana hasła, danych, wycofanie newslettera, prośba o usunięcie konta (zadanie dla Biura).
- Biuro: eksport danych jednej osoby (JSON: konto, dane do rozliczeń, kody, zgody, wpisy na liście Akademii, wpisy dziennika) i usunięcie.
- Usunięcie: dane osobowe z `partners` i `partner_billing` usunięte; `discount_codes.partner_id` na null (kod zostaje zajęty); wyczyszczone `audit_log.changes` dotyczące osoby, `sessions`, `password_reset_tokens`, oczekujące `jobs` i `failed_jobs` z jej adresem; wpis na liście Akademii po tym samym adresie. Do decyzji Piotra, czy twarde usunięcie pasuje do §7 pkt 6 Regulaminu (okres przechowywania).
- Kopia bazy: codziennie z crona hosta (`docker exec ... pg_dump`), szyfrowana, rotacja 14 dni, kopia poza hostem, próba odtworzenia. Po odtworzeniu kopii ponowne zastosowanie usunięć z dziennika.
- Sprzątanie: niepotwierdzone konta po 30 dniach (do akceptacji), `auth:clear-resets`, `queue:prune-failed`, wygasłe kody Biura, adresy IP w dzienniku po 90 dniach.

### 5.9 Plik 03 na stronie

- Teksty czterech zgód z `rejestracja.blade.php` przenoszę do `resources/content/zgody.php` z numerem wersji (bez zmiany brzmienia). Przy koncie zapisuje się wersja.
- `/regulamin`: widoczna linia „Wersja 3 z 07.10.2026” poza treścią regulaminu, z tego samego ustawienia co `regulamin_version`.
- Miejsce pod formularzem rejestracji na zdanie o administratorze danych (tekst dostarczy Piotr).
- Lista narzędzi i ciasteczek dla Piotra (`docs/etap-b/narzedzia-i-ciasteczka.md`): `__Host-hcds-session` i `XSRF-TOKEN` (tylko Panel i Biuro, niezbędne), `localStorage` `hcds-consent`, `sessionStorage` `hcds-utm`, youtube-nocookie po kliknięciu, SMTP LH.pl, brak analityki.

## 6. Teksty interfejsu

Nowe teksty (ekran logowania, Panel, Biuro, e-maile, komunikat 429) w `resources/content/panel.php` i `resources/content/emaile.php`. Wszystkie do akceptacji Piotra. Kontrola `check-hcds.mjs` obejmie też te pliki (bez długich myślników, bez słowa „klub”).

## 7. Kolejność prac i sprawdzenia

| Nr | Zadanie | Sprawdzenie |
|:--|:--|:--|
| 0 | Etap A zapisany osobno w git, zanim zacznie się etap B (decyzja użytkownika). | `git status` czysty poza etapem B |
| 1 | Baza: konfiguracja `database.php`, `queue.php`, `mail.php`, migracje, SQLite w `phpunit.xml`, PostgreSQL i Mailpit w `docker-compose.yml`. | `php artisan migrate` lokalnie, `php artisan test` |
| 2 | SharedKernel: ustawienia, dziennik, szablony, bezpieczny CSV, `ShopCodes`. | testy jednostkowe CSV i ustawień |
| 3 | Rejestracja i lista Akademii: endpointy, ochrona, zapis, e-maile, zmiany w `app.js`, `zgody.php`. | T1, T2, T25, testy ochrony; formularz w przeglądarce |
| 4 | Logowanie Partnera, potwierdzenie e-maila, reset hasła, sesje, nagłówki. | testy logowania i blokad; przeglądarka |
| 5 | Panel Partnera: kod, identyfikator, dane do rozliczeń, ustawienia konta. | T28, T29, testy dostępu; przeglądarka |
| 6 | Biuro: logowanie z kodem, kolejka, kody, zadania, Partnerzy, lista Akademii, eksporty, szablony, ustawienia, dziennik, usuwanie danych. | T3 (część HCDS), testy Biura i usuwania; przeglądarka |
| 7 | `/regulamin` z datą wersji, lista narzędzi, `check-hcds.mjs`, `PagesTest` (`/panel` nie jest już 404). | `npm run check`, `php artisan test` |
| 8 | Przegląd całego diffu przez niezależnych recenzentów, poprawki. | raport z przeglądu |
| 9 | Wdrożenie podglądu (po zgodzie użytkownika i ze stałym adresem). | HTTP i przeglądarka na wskazanym adresie |

Testy: PHPUnit, SQLite w pamięci, `Mail::fake`, `Queue::fake`. Limity sprawdzane między osobnymi zapytaniami. Równoczesne nadawanie identyfikatorów: SQLite tego nie sprawdzi, więc jeden test ręczny na PostgreSQL przed wdrożeniem.

## 8. Wdrożenie (dopiero po zgodzie użytkownika)

- `docker-compose.production.yml`: wspólna kotwica `environment` dla `app` i `worker` (dziś do kontenera trafiają tylko zmienne z listy, więc `DB_*` i `MAIL_*` by nie doszły); `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION` = `database`; `postgres` 18 (wolumin, bez portu, `shared_buffers=64MB`, `max_connections=20`, ok. 256 MB); `worker` (`queue:work --max-jobs=200 --max-time=3600 --memory=96` plus harmonogram); stała podsieć, zaufany tylko adres tunelu.
- `deploy.sh`: `up -d --wait postgres`, kopia bazy, `compose run --rm app php artisan migrate --force`, `up -d --wait app worker`, `up -d tunnel`. Migracje nie w `entrypoint.sh`.
- Obraz: `pdo_pgsql`. Caddy: `request_body max_size 16KB` dla `/api/*`.
- `.env.production`: `APP_URL` (stały adres), `DB_*`, `MAIL_*`, adres Biura, `SESSION_SECURE_COOKIE=true`, endpointy.
- Poczta: SPF i DKIM domeny nadawcy, alert przy `failed_jobs`.
- Weryfikacja na wskazanym adresie przez HTTP i w przeglądarce.

## 9. Sprawy otwarte

| Sprawa | Kto decyduje | Na razie |
|:--|:--|:--|
| Stały adres podglądu (nazwany tunel albo `hcds.pl` z `noindex`) | Użytkownik, Piotr | Bez niego nie wdrażam rejestracji z prawdziwymi osobami. |
| Dane SMTP LH.pl i adres nadawcy | Użytkownik | Lokalnie Mailpit. |
| „Dokumenty programu” w etapie B: Regulamin PDF i Tabela Punktów tylko po zalogowaniu. Rejestracja obiecuje też od razu Bibliotekę i nagrania Piątkowej Kliniki (etap C). | Użytkownik, Piotr | Zalecam dodać minimalne „Dokumenty programu” do etapu B i zapytać Piotra o obietnicę Biblioteki. |
| Regulamin serwisu hcds.pl (link w rejestracji): czy blokuje start razem z Polityką prywatności | Piotr | Czeka. |
| Twarde usunięcie a §7 pkt 6 Regulaminu | Piotr | Twarde usunięcie danych osobowych, kod zostaje zajęty. |
| Double opt-in listy Akademii | Piotr | Pojedynczy zapis z wersją informacji. |
| Odrzucony albo wykluczony Partner: logowanie | Piotr | Loguje się i widzi tylko informację. |
| Dwa konta na jeden e-mail: cichy e-mail zamiast komunikatu | Piotr | Cichy e-mail. |
| Treści e-maili | Piotr | Robocze teksty, nie do prawdziwych osób. |
| Ustawienie kodu w sklepie: sklep nie zna dziś „produktu w promocji” (pytanie 6 Piotra) | Użytkownik | Biuro zakłada kod 5% na cały koszyk; wyłączenie promocji wymaga zmiany w sklepie. |
