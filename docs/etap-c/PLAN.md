# Etap C: Panel Partnera

Plan z 01.12.2026, wersja 2 (po niezależnym przeglądzie planu: 5 uwag blokujących, 8 ważnych, 9 drobnych, wszystkie naniesione poniżej). Źródła, od najważniejszego:

1. Mail Piotra z 01.12.2026 „HCDS - NA JUŻ: trzy kody zniżkowe…”, punkty 2 i 3.8, oraz arkusze `docs/sources/HCDS_KODY_2026-12-01/*.xlsx`. Przy różnicy z plikiem 02 obowiązuje mail i arkusz „Produkty”.
2. Plik 02 specyfikacji (`docs/sources/HCDS_POPRAWKI_2026-11-13/.../02_PANEL_PARTNERA_SPECYFIKACJA.md`), rozdziały 5-16 i 18.
3. Plik 00 (kolejność prac, stałe reguły) i plik 05 (treści do Panelu).
4. Plan etapu B (`docs/etap-b/PLAN.md`) i obecny kod.

## 1. Co zmienia mail z 01.12 względem pliku 02

| Plik 02 | Obowiązuje od 01.12 |
|:--|:--|
| Kod daje 5% na wszystko | Zniżka kwotowa za sztukę: 0,39 zł na shocie, 0,90 zł na innym produkcie, 0 zł na zestawie. Zestaw z kodem nadal przypisuje zamówienie do Partnera. Działa w sklepie od 01.12 (typ kodu `per_unit`). |
| Prowizja według grupy A albo B i poziomu | Stawka przypisana do produktu i poziomu (arkusz „Produkty”, kolumny J-M). Grup A i B nie ma. |
| „Moja prowizja” z podziałem na A i B | Sama suma. |
| Zestawienie miesięczne: wartość netto w grupie A i B | Zestawienie bez grup: pozycje, wartość netto, prowizja, suma. |
| T4, T26, T31, T33 | Przeliczone w sekcji 6. |

Punkty za produkty: bez zmian względem pliku 02 (zgodne z arkuszem).

## 2. Zakres i kolejność

Kolejność Piotra z pliku 00: Biblioteka i Piątkowa Klinika, potem punkty i poziomy, prowizja i ranking, na końcu e-maile konsultacyjne, certyfikat i newsletter.

| Nr | Część | Zależy od |
|:--|:--|:--|
| C1 | Trwały dysk plików na podglądzie (dziś kontener `app` nie ma wolumenu: wgrane Dokumenty programu znikają przy wdrożeniu). | nic |
| C2 | Biblioteka Wiedzy i Przypadków: produkty, cztery rodzaje plików, wyszukiwarka po nazwie i tagach problemów, „Dokumenty programu” jako zakładka. Biuro dodaje i podmienia pliki. | C1 |
| C3 | Piątkowa Klinika PNB: najbliższe spotkanie (temat, data, link z ustawień), archiwum odcinków, odtwarzacz youtube-nocookie ładowany po kliknięciu. Biuro dodaje odcinek w minutę. 9 odcinków z pliku 05 na start (bez adresów nagrań, dopóki Piotr ich nie poda). | nic |
| C4 | Katalog pozycji sklepu w ustawieniach Biura: 22 produkty (slug sklepu, nazwa, shot tak/nie, VAT, punkty za sztukę, stawki prowizji dla 4 poziomów) i zestawy (slug wariantu, składniki z ilością, gratis). Dane startowe z arkusza i z pliku 02. | nic |
| C5 | Zamówienia ze sklepu: endpoint w `pronoobiotics` i synchronizacja w HCDS (sekcja 4). | C4, wdrożenie sklepu |
| C6 | Naliczanie punktów i prowizji na pozycję, zwroty, miesiące (sekcja 5). | C4, C5 |
| C7 | Zamknięcie miesiąca: ranking, poziomy, limity 5 i 25, Miesiąc Ochronny, remisy, podgląd i zatwierdzenie w Biurze, ręczna zmiana poziomu z powodem, historia, komplet gabinetowy. | C6 |
| C8 | Panel: ekran startowy (poziom, punkty, brakujące punkty, prognoza, prowizja, miejsce, skróty), zakładka Ranking (miesiąc i rok, tylko identyfikatory), Zamówienia i prowizja (zestawienie miesięczne, faktura do wgrania), Cashback (wartość, wybór produktów, zadanie dla Biura), karta Trudne Przypadki. | C6, C7 |
| C9 | Biuro: Zamówienia (podgląd, korekty), Zamknięcie miesiąca, Rozliczenia (prowizja, cashback, faktury przyjęta i opłacona, CSV), Treści (Biblioteka, Klinika), zadania (komplety, paczki cashback, e-maile konsultacyjne). | C2-C8 |
| C10 | E-maile konsultacyjne (limit 1, 4, 12 w miesiącu, przypomnienie o danych pacjenta, pole wyboru, załączniki, skrzynka z ustawień, historia, zamykanie przez Biuro). | C7 |
| C11 | E-maile systemowe etapu C jako szablony robocze: ranking tygodniowy, poziom na miesiąc, Miesiąc Ochronny, zestawienie prowizji, komplet gabinetowy. Harmonogram w workerze. | C7 |
| C12 | Certyfikat: karta „w przygotowaniu” od poziomu 1 do czasu wzoru graficznego. Newsletter: zgoda już jest w ustawieniach konta; wysyłka i synchronizacja czekają na wybór narzędzia (pytanie 1 Piotra). | wzór, decyzja |

Poza etapem C: Trudne Przypadki (tylko karta), automatyczne zakładanie kodów w sklepie z Panelu (decyzja z 17.11: ręcznie przez Biuro).

**Iteracje.** Kody działają od 01.12, więc pierwsze zamknięcie miesiąca wypada 01.01.2027.

| Iteracja | Części | Termin |
|:--|:--|:--|
| 1 | C1-C3, karta Trudne Przypadki (jest od etapu B), Biblioteka korzysta z istniejących „Dokumentów programu” (`ProgramDocumentSlot`) zamiast budować je od nowa. | teraz |
| 2 | C4-C6: katalog, PR sklepu (rabat na pozycji i endpoint), synchronizacja, księga, podgląd zamówień w Biurze. | przed końcem grudnia |
| 3 | C7-C9: zamknięcie miesiąca, Panel z punktami, rankingiem i prowizją, rozliczenia. | zrobione 02.12.2026 (podgląd); pierwsze prawdziwe zamknięcie 01.01.2027 |
| 4 | C10-C12: czekają na treści, skrzynkę i wzór od Piotra. | później |

## 3. Dane (nowe tabele)

| Tabela | Najważniejsze kolumny |
|:--|:--|
| `catalog_products` | id, shop_slug (unikalny), name, is_shot, vat_rate_bp, price_minor (cena katalogowa brutto do podziału ceny zestawu, z `price_valid_from`), points_tenths, rate_bp_registered, rate_bp_active, rate_bp_clinical, rate_bp_elite (setne części procentu: 13,65% = 1365), active |
| `catalog_bundles` | id, shop_reference (unikalny, `slug-zestawu:start|recommended|full`, jak `order_items.reference` w sklepie), name, variant (`start` = „Zaczynam”, `recommended` = „Realna zmiana”, `full` = „Pełna ścieżka”) |
| `catalog_bundle_items` | bundle_id, product_id, quantity (shoty w zestawach: 30), is_gift |
| `library_items` | id, product_id, kind (`karta_produktu`, `karta_kliniczna`, `zalecenia`, `ulotka`), path, original_name, version_label, uploaded_by; unikalne (product_id, kind) |
| `library_tags` | product_id, tag (problem, np. „tarczyca”) |
| `clinic_episodes` | id, number, title, held_on, video_id (YouTube, nullable), published |
| `shop_orders` | id, shop_order_id (unikalny), discount_code_id (kod HCDS), partner_id (nullable: kod bez konta), placed_at, paid_at, refunded_at, cancelled_at, synced_at. Bez kopii surowej odpowiedzi. |
| `shop_order_lines` | id, shop_order_id, shop_line_id (unikalny), kind (`product`, `bundle`), reference, quantity, gross_minor, discount_minor |
| `partner_ledger` | id, partner_id, shop_order_line_id (nullable), month (`YYYY-MM`), product_id (składnik albo produkt), points_tenths, net_minor, cashback_eligible_net_minor, d3_packages, reason (`order`, `refund`, `correction`, `late`), created_by; unikalne (shop_order_line_id, product_id, reason); shop_order_id (korekta Biura przy zamówieniu), rate_month (miesiąc poziomu do stawki), rate_bp_registered/active/clinical/elite (stawki produktu zamrożone w chwili zapisu: zmiana katalogu działa od następnego zamówienia, zwrot kopiuje stawki naliczenia), operation_token (jednorazowy token formularza korekty). Same fakty, prowizja liczona ze stawek na wpisie. |
| `partner_months` | partner_id, month, level (jedyne źródło poziomu; `partners.level` to tylko kopia), protected (Miesiąc Ochronny), level_source (`auto`, `office`), points_tenths, net_minor, d3_packages, rank, commission_minor i cashback_minor (ustalone przy zamknięciu), closed_at |
| `month_closings` | month, status (`podglad`, `zatwierdzony`), computed_at, approved_by, ties (json) |
| `level_history` | partner_id, month, from_level, to_level, reason, actor |
| `commission_invoices` | partner_id (nullable po usunięciu konta), partner_month_id (unikalny: jedna faktura na rozliczenie miesiąca), month, amount_minor (kwota do faktury w chwili wgrania), path, original_name, status (`wgrana`, `do_poprawy`, `przyjeta`, `oplacona`), office_note, daty i osoby decyzji |
| `cashback_requests` | partner_id, value_minor, items (json: produkt, ilość, cena katalogowa brutto), status (`zlozona`, `wyslana`, `odrzucona`), office_note, operation_token (jednorazowy token formularza) |
| `consultations` | partner_id, subject, body, attachments (json), confirmed_no_personal_data_at, status (`wyslana`, `zamknieta`), month |

Kody: `discount_codes` dostaje stan `sklep_bez_konta` i `partner_id = null` dla kodów, które Biuro założyło w sklepie przed kontem HCDS (MIRELLA, ZDROWOMYSLE, PODSTAWYPODSTAW). Takie kody od razu idą do synchronizacji. Akcja Biura „powiąż istniejący kod z Partnerem” pomija sprawdzenie zajętości (T28) i przenosi zamówienia na konto.

**Tabela punktów nie trafia do repozytorium** (repozytorium jest publiczne, a Piotr zastrzegł, że tabela jest tylko w Panelu). Dane startowe katalogu ładuje polecenie `php artisan hcds:katalog-import` z pliku CSV poza gitem (`docs/sources/`, bez nowej zależności do xlsx), a potem Biuro zmienia je w ustawieniach. Stawki prowizji są publiczne (Regulamin v4, § 3). Testy logiki na wartościach fikcyjnych. Testy T5-T7, T26, T33 i T36 na prawdziwych wartościach czytają z pliku spoza gitu i dane wejściowe, i oczekiwane wyniki; bez pliku są pomijane. Test `CatalogSecrecyTest` porównuje pliki repozytorium z katalogiem spoza gitu i blokuje prawdziwe wartości punktów. W tym planie nie ma wartości punktów.

Usunięcie konta (RODO) nie kasuje księgi, zamówień ani faktur: klucze obce bez kaskady, dane osobowe usunięte, wpisy księgowe pod pseudonimem przez okres wymagany dla rozliczeń.

Kwoty w groszach (int). Punkty w dziesiątych (int), bo są punkty ułamkowe. Stawki w setnych procentu (int). Miesiące liczone w strefie `Europe/Warsaw`.

Księga (`partner_ledger`) jest jedynym źródłem sum: każde zamówienie, zwrot i korekta Biura to osobny wpis, nic się nie nadpisuje. Sumy miesięcy i ranking liczą się z księgi.

## 4. Zamówienia ze sklepu

Założenia z rozmowy z użytkownikiem (01.12): osobne bazy, HCDS czyta tylko przez wąski endpoint sklepu, bez danych klienta (bez imienia, adresu, e-maila, telefonu).

**Co sklep ma dziś (rozpoznanie `pronoobiotics` z 01.12):**

- Zamówienie: `paid_at` (ustawiane przy potwierdzeniu płatności Przelewy24 albo ręcznie przez admina), `status` (`paid`, `confirmed`, `cancelled`, `refunded`…), `payment_status` (`paid`, `refunded`, `payment_returned_review`…), `is_test`. Anulowanie ma datę w `order_cancellations.created_at`, zwrot płatności w `payment_status_changed_at`. Zwroty są tylko całych zamówień, bez zwrotów pozycji.
- Kod: `orders.discount_code` (wielkie litery) i `discount_code_id`, jeden łączny `discount_minor`.
- Pozycja: `reference` (slug produktu albo `slug-zestawu:start|recommended|full`), `type` (`product`, `bundle`), `quantity`, `line_total_minor` (brutto). Zestaw to jedna pozycja; składniki zapisane tylko nazwą, bez slugu i ceny.
- Sklep nie zna VAT ani cen netto i nie ma promocji (cen promocyjnych); „promocje” w sklepie to kody.
- Brak API zamówień i brak punktów w sklepie.

**Zmiana w sklepie (osobny PR w `pronoobiotics`):**

1. Dokładny rabat na pozycji: kolumna `order_items.discount_minor` zapisywana dla kodów `per_unit` (poprawka z przeglądu Codex 01.12, w toku). Bez niej netto pozycji trzeba by odtwarzać z bieżących kwot kodu.
2. Endpoint `GET /api/hcds/orders?since=…&codes[]=…` (zrobione 01.12, branch `claude/hcds-partner-orders-api`):
   - Uwierzytelnienie: nagłówek `Authorization: Bearer` z sekretem z `HCDS_API_TOKEN` (co najmniej 32 znaki, porównanie w stałym czasie). Bez sekretu adres nie istnieje (404). Limit 60 zapytań na minutę także dla błędnych tokenów.
   - Zakres z zapisu w zamówieniu, nie z edytowalnego kodu: kod zamówienia z listy `codes[]` i rabat zapisany na pozycjach (kody `per_unit`); tylko `is_test = false` i opłacone.
   - Zwraca zamówienia opłacone, anulowane albo zwrócone w oknie `[since, until]`: identyfikator, kod, `code_id`, rabat zamówienia, `placed_at`, `paid_at`, `cancelled_at`, `refunded_at`, pozycje (`reference`, `type`, `quantity`, `line_total_minor`, `discount_minor`). Bez danych klienta, adresu, dostawy i płatności.
   - Kompletność: odpowiedź ma `as_of` (czas sklepu). Kolejne strony tej samej synchronizacji idą z `until = as_of` i `after = next_after` (stronicowanie po niezmiennym id zamówienia). Następna synchronizacja zaczyna od `as_of` minus 24 godziny.
3. Testy: uwierzytelnienie, zakres kodów, brak danych osobowych w odpowiedzi (lista dozwolonych pól), zamówienia testowe pominięte, anulowanie i zwrot.

**Synchronizacja w HCDS:**

- Zadanie w harmonogramie co 15 minut (`hcds:zamowienia-synchronizuj`, kontener `scheduler`, `withoutOverlapping`) od kursora `as_of` ostatniej udanej synchronizacji, z zakładką 24 godzin; zapis idempotentny po identyfikatorze zamówienia i pozycji. Przed zamknięciem miesiąca pełne uzgodnienie miesiąca ze sklepem.
- Kody: aktywne, wyłączone i `sklep_bez_konta` z `discount_codes` (wyłączony kod też, bo zamówienie mogło przyjść przed wyłączeniem). Zamówienie przypisuje się do Partnera, który miał kod w chwili złożenia zamówienia (`placed_at`; przy pobraniu kod był użyty przed zapłatą). Konto zamknięte albo wykluczone: zamówienie zapisane, bez naliczeń (do potwierdzenia przez Piotra).
- Zamówienie opłacone: `paid_at` ustawione. Za pobraniem: liczy się dopiero, gdy sklep oznaczy je jako opłacone. `payment_returned_review` to nie jest zwrot.
- Zawsze dwa wpisy: plus w miesiącu opłacenia i minus w miesiącu anulowania albo zwrotu (plik 02, rozdział 5), także gdy synchronizacja zobaczy oba zdarzenia naraz. Wpis do miesiąca, który jest już zamknięty, trafia do bieżącego miesiąca z powodem `late` (do potwierdzenia przez Piotra).
- Biuro widzi zamówienia przypisane do kodów i może dodać korektę z powodem (wpis w księdze i dzienniku).
- Skład zestawu i VAT pochodzą z katalogu HCDS (C4), po kluczu `slug-zestawu:wariant`. Pozycja, której katalog nie zna, trafia do zadania Biura „nieznana pozycja” i nie daje punktów, dopóki Biuro jej nie uzupełni (plik 02: „napisz do mnie”).
- Trzy pierwsze dietetyczki mają kody w sklepie, ale nie mają jeszcze kont HCDS. Zamówienia z ich kodami zapisują się od razu, a przypisują do konta, gdy Biuro powiąże kod z Partnerem (zatwierdzenie istniejącego kodu sklepu przy profilu).

## 5. Naliczanie

Na pozycję zamówienia opłaconego z aktywnym kodem Partnera:

Księga trzyma fakty (punkty, netto, podstawę cashbacku). Prowizja i cashback liczą się przy zamknięciu miesiąca, według poziomu z `partner_months` po zatwierdzeniu (także po ręcznej zmianie poziomu). W trakcie miesiąca Panel pokazuje prowizję „wstępną” według bieżącego poziomu.

- **Produkt:** punkty = ilość × punkty produktu. Netto = (brutto pozycji - rabat pozycji ze sklepu) / (1 + VAT produktu), na całej pozycji, zaokrąglone do grosza (połówki w górę). Sklep nie zna VAT; VAT bierze HCDS z katalogu. Prowizja = netto × stawka produktu dla poziomu, zaokrąglona do grosza.
- **Produkt w promocji w zamówieniu z kodem:** bez zniżki, punkty i prowizja od ceny promocyjnej netto (stała reguła z pliku 00).
- **Zestaw:** punkty = suma punktów płatnych składników (gratis 0). Cena zestawu po zniżce (dziś bez zniżki) dzielona między płatne składniki proporcjonalnie do ceny katalogowej brutto × ilość, metodą największej reszty (części sumują się do ceny zestawu). Potem każda część na netto według VAT składnika (zaokrąglenie do grosza), potem prowizja według stawki składnika (zaokrąglenie do grosza). Sprawdzone na T33: 422,97 i 126,03 brutto, 402,83 i 102,46 netto, 36,25 + 10,76 = 47,01 zł. Ta sama metoda z 5% i grupami A i B daje dawne 38,43 zł z pliku 02.
- **Zwrot albo anulowanie:** wpis ujemny w księdze w miesiącu zwrotu, z tymi samymi faktami co wpis zamówienia; prowizja cofa się według stawki, z którą była naliczona.
- **Cashback** za miesiąc = procent poziomu × suma prowizji bez prowizji od shotów kupionych pojedynczo. Z jednej pozycji shotów do podstawy wchodzi tyle sztuk, ile mieści pełnych trzydziestek (45 shotów: 30/45 prowizji pozycji). Shoty w zestawach to pełne kuracje.
- **Stawka poziomu:** poziom Partnera w miesiącu opłacenia (z `partner_months`, a przed pierwszym zamknięciem Registered Partner).

## 5a. Zamknięcie miesiąca

1. Uzgodnienie miesiąca ze sklepem (pełna lista zamówień miesiąca), potem sumy z księgi: punkty, netto, opakowania D3+K2 CHAGA i FORTE.
2. Miesiąc Ochronny dostaje osoba, która ma Clinical Expert albo Elite Authority, nie spełniła progu swojego poziomu i nie była w Miesiącu Ochronnym w poprzednim miesiącu. Zachowuje poziom i nie wchodzi do limitów 5 i 25 (T15, T16, T30, T35).
3. Ranking pozostałych: punkty malejąco, potem netto, potem opakowania D3+K2. Do ręcznej decyzji tylko pełny remis na granicy limitu 5 albo 25 między osobami, które spełniają próg (T14); pozostałe remisy dzielą miejsce.
4. Elite Authority: najwyżej 5 osób spełniających próg; nadmiarowe spełniające próg Elite Authority do Clinical Expert (T13).
5. Clinical Expert: najwyżej 25 osób (z punktu 4 i spełniające próg); nadmiarowe do Active Specialist (T10-T12).
6. Active Specialist: co najmniej 100 punktów. Reszta: Registered Partner.
7. Wynik zapisuje się jako podgląd 1. dnia miesiąca po nocnej synchronizacji. Bez remisów na granicy stosuje się automatycznie (T20); z remisem czeka na decyzję w Biurze. E-maile o poziomie dopiero po zastosowaniu.
8. Każda zmiana poziomu (automatyczna i ręczna z obowiązkowym powodem) w `level_history` i w dzienniku. Komplet gabinetowy: trzeci miesiąc z rzędu powyżej Registered Partner tworzy zadanie Biura (T17).
9. Prowizja i cashback miesiąca ustalone z księgi według poziomów miesiąca opłacenia.

## 6. Przypadki testowe przeliczone (mail 01.12)

| Nr | Oczekiwany wynik |
|:--|:--|
| T4 | Kod Partnera z poziomu 0 i z poziomu 3: ta sama zniżka, 0,39 zł na każdym shocie i 0,90 zł na każdym innym produkcie, 0 zł na zestawie. Sprawdzone w sklepie 01.12. |
| T26 | Z02 „Realna zmiana” i 1 PURE OMEGA-3 CARE z kodem: zniżka 0 zł na zestawie i 0,90 zł na OMEGA-3. Punkty: suma punktów LIPID CARE, LIVER CARE i OMEGA-3 z tabeli punktów (wynik jak w pliku 02). Prowizja od LIPID CARE i LIVER CARE (części ceny zestawu) i od OMEGA-3, każda według stawki produktu. |
| T31 | Produkt w promocji i produkt w cenie regularnej z kodem: zniżka kwotowa tylko na produkt regularny. Produkt w promocji daje punkty i prowizję od ceny promocyjnej netto według swojej stawki. Dymek w sklepie. |
| T33 | Z08 „Realna zmiana” za 549 zł, Registered Partner: punkty jak w pliku 02, 36,25 zł od shotów (9%) i 10,76 zł od D3+K2 CHAGA FORTE (10,5%), razem 47,01 zł. |
| T8, T9 | Do zastąpienia przykładami na produktach (grup już nie ma). Propozycja: z kodem 10 × LIVER CARE i 30 shotów, netto 1 547,22 i 417,14 zł. Active Specialist: 211,20 + 48,81 = 260,01 zł; Registered Partner 200,00 zł; Clinical Expert 320,00 zł; Elite Authority 400,01 zł. Do potwierdzenia przez Piotra. |

Pozostałe przypadki bez zmian w wyniku. Przypisanie do części planu:

| Część | Przypadki |
|:--|:--|
| C2, C3 | T24 (każdy rodzaj pliku Biblioteki), T22 (karta Trudne Przypadki, już jest) |
| C4-C6 | T5-T7, T19, T26, T27, T33, T36 |
| C7 | T10-T17, T20, T30, T35 |
| C8 | T21 (surowa odpowiedź serwera: tylko identyfikatory, punkty, poziomy i flaga „to Ty”) |
| C10 | T23 |
| Odłożone | T31, T32, T34 (sklep nie ma promocji), T4 (sprawdzone w sklepie), T1-T3, T25, T28, T29 (etap B) |

## 7. Sprawy do Piotra

| Sprawa | Na razie przyjmuję |
|:--|:--|
| Sklep nie ma promocji (cen promocyjnych). Reguła „produkt w promocji daje punkty i prowizję” i dymek z pliku 02, rozdział 5, nie mają dziś do czego się odnieść. | Bez obsługi promocji. Gdy sklep dostanie ceny promocyjne, dochodzi pole w API i wiersz w naliczaniu. |
| Dymek „Kod rabatowy nie łączy się z promocjami…” w sklepie. | Do decyzji, czy pokazać go już teraz przy zatwierdzeniu kodu (sklep PNB). |
| Zamówienia za pobraniem liczą się dopiero po oznaczeniu jako opłacone w sklepie. | Tak. |
| T8 i T9 opierały się na grupach A i B. | Nowe przykłady na produktach do potwierdzenia. |
| Wzór certyfikatu, narzędzie do newslettera, adresy nagrań Piątkowej Kliniki, skrzynka e-maili konsultacyjnych, treści e-maili, instrukcja faktury prowizyjnej. | Miejsca gotowe, treści robocze albo puste. |
| Zatwierdzanie zamknięcia miesiąca: kto zatwierdza (Biuro czy Piotr). | Bez remisów na granicy automatycznie; remisy rozstrzyga Piotr w Biurze. |
| Elite Authority spełnia próg, ale jest szósta w rankingu: Miesiąc Ochronny czy Clinical Expert. | Clinical Expert (próg spełniony, więc nie wchodzi w Miesiąc Ochronny). |
| Komplet gabinetowy: jednorazowo czy co trzy miesiące. | Jednorazowo. |
| Punkty trzech dietetyczek sprzed założenia konta HCDS: czy liczą się do rankingu i poziomu. | Tak, od 01.12. |
| Wpis po zwrocie do zamkniętego miesiąca. | Do bieżącego miesiąca, powód „po zamknięciu”. |
| Cashback: saldo „do wykorzystania” (kiedy przybywa, czy wygasa), wysyłka płacona przez Partnera poza Elite Authority, miesiąc z ujemną prowizją po zwrotach. | Cashback miesiąca trafia do salda po przyjęciu faktury za ten miesiąc, bez wygasania. Miesiąc bez kwoty do faktury (prowizja 0 albo zjedzona przez zwroty): cashback od razu w saldzie. Ujemny cashback zmniejsza saldo od razu. |
| Ujemna prowizja miesiąca (zwroty po zamknięciu). | Przechodzi na kolejne miesiące i pomniejsza kwotę do faktury (Panel i Biuro pokazują kwotę po odjęciu, CSV ma kolumnę „Do faktury”). |
| Instrukcja wystawienia faktury prowizyjnej (dane odbiorcy, termin płatności). | Tekst roboczy w Panelu: „Dane odbiorcy faktury i termin płatności przekaże Biuro HCDS”. |
| E-maile programu: poziom na miesiąc, zestawienie prowizji, ranking tygodniowy, komplet gabinetowy. | Szablony robocze w Biurze, wysyłka domyślnie wyłączona; Biuro włącza ją w Ustawieniach po akceptacji treści. |
| Konto zamknięte albo wykluczone a zamówienia na jego kod. | Zapisane bez naliczeń. |

## 7a. Odłożone po przeglądzie iteracji 3

| Sprawa | Dlaczego później |
|:--|:--|
| E-maile zamknięcia kolejkowane w transakcji zamknięcia (outbox). | E-maile programu są wyłączone do akceptacji treści; outbox w iteracji 4. |
| Dane do faktury w CSV z chwili wystawienia faktury (dziś bieżące dane Partnera). | Faktura PDF ma dane z chwili wystawienia; do ustalenia z księgowością. |
| Jedna korekta Biura z punktami i prowizją dla różnych produktów. | Dziś dwie korekty zamiast jednej mieszanej. |
| Reguła netto dla poziomu Active Specialist (sprzed iteracji 3). | Do potwierdzenia przez Piotra. |
| Prognoza poziomu przy nierozstrzygniętym remisie. | Prognoza jest opisana jako wstępna. |
| Drobne sprawy z przeglądu (P3): ułamkowe ilości w formularzu cashbacku, linia granicy Clinical w rankingu przy osobach chronionych, podpowiedzi i etykiety w Katalogu. | Bez wpływu na kwoty; w kolejnej iteracji. |

Dodatkowy przegląd po wdrożeniu na podgląd (03.12.2026, recenzenci i Codex): poprawione wyszukiwanie zamówień w Biurze na PostgreSQL, cashback przy zwrocie zamówienia z innego miesiąca (procent poziomu miesiąca opłacenia), miesiąc w przycisku eksportu CSV, przyciski bez wariantu i tekst karty prowizji. Odłożone:

| Sprawa | Dlaczego później |
|:--|:--|
| Usunięcie danych osoby: nazwa pliku faktury i powód korekty Biura zostają; eksport danych osoby bez faktur i paczek cashback. | Iteracja 4, razem z przeglądem eksportu danych osoby. |
| Korekta Biura: cofnięcie po bieżącej stawce katalogu, produkt bez stawek, opakowania D3 w korekcie. | Rzadkie; do ustalenia razem z korektą wielu produktów. |
| Synchronizacja: stawki pobierane osobno od ceny i punktów (zmiana katalogu w trakcie partii); przepełnienie sumy punktów przy skrajnych wartościach katalogu. | Brzegowe; w iteracji 4. |
| Paczka cashback: cena zmieniona między otwarciem formularza a wysłaniem; wniosek w trakcie zamykania konta; formularz bez tokenu operacji; lista ograniczona do 50 paczek. | Saldo i blokada konta chronią przed wydaniem ponad saldo; w iteracji 4. |
| Faktura usuniętego konta odsyłana do poprawy. | Brzegowe; w iteracji 4. |
| Ranking tygodniowy: znacznik tygodnia przed kolejką odbiorców; wyścig z usunięciem danych. | E-maile programu są wyłączone (razem z outboxem). |
| Eksport CSV Partnerów bierze filtry wyświetlanej listy, nie zmienione bez "Filtruj"; odstępy w zawiniętym przycisku eksportu na telefonie. | P3. |
| Testy na PostgreSQL: dwa testy Biura używają wyzwalaczy SQLite. | Pełny przebieg na PostgreSQL: 396 z 398; do przepisania przy okazji. |

## 8. Wdrożenie

- Sklep PNB: osobny PR, CI, wdrożenie na produkcję dopiero po zgodzie użytkownika. Ten sam sekret pod dwiema nazwami: `HCDS_API_TOKEN` w `.env.production` sklepu oraz `HCDS_SHOP_API_TOKEN` i `HCDS_SHOP_API_URL` (adres https sklepu) w `.env.production` HCDS. Po zmianie: ponowne uruchomienie kontenerów HCDS (deploy) i sprawdzenie `php artisan schedule:list` oraz przesunięcia kursora po pierwszej synchronizacji.
- HCDS: podgląd przez `scripts/production/deploy.sh`; nowy wolumin `private-files`. Na hcds.pl nic bez zgody Piotra.
- Kopie: plików z woluminu `private-files` razem z kopią bazy.

## 9. Bezpieczeństwo i prywatność

- Klinika: bez okładek z `i.ytimg.com` (zapytanie do Google przed kliknięciem); odtwarzacz youtube-nocookie dopiero po kliknięciu.
- Biblioteka: pobieranie tylko przez kontroler po zalogowaniu, nie dla kont zablokowanych; `Cache-Control: no-store`, `nosniff`, pobranie jako załącznik.
- E-maile konsultacyjne: załączniki mogą zawierać treści medyczne. Limity typu i rozmiaru, poza dziennikiem, usuwane po wysyłce.
- Ranking (T21): odpowiedź z identyfikatorami, punktami, poziomami i flagą „to Ty”, bez id Partnera; osoby zamknięte i wykluczone poza rankingiem.
- Endpoint sklepu: `Cache-Control: no-store`, nagłówek `Authorization` poza logami, procedura wymiany sekretu.
