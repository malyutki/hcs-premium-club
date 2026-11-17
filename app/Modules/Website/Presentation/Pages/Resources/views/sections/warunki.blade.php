@php
    $levels = [
        ['Poziom 0', 'Registered Partner', ['brak', '10%', '7,5%', '0%', 'bez limitu'], ['Panel Partnera z kodem dla pacjentów', 'Biblioteka Wiedzy i Przypadków: karty produktów, ulotki, karty kliniczne', 'Piątkowa Klinika PNB i nagrania archiwalne', 'Materiały dla pacjenta', 'Newsletter']],
        ['Poziom 1', 'Active Specialist', ['100 pkt', '12%', '10%', '5%', 'bez limitu'], ['Wszystko z poziomu 0', 'Certyfikat HCDS do gabinetu', 'Baza „Trudne Przypadki”: wyszukiwarka odpowiedzi', '1 e-mail konsultacyjny w miesiącu']],
        ['Poziom 2', 'Clinical Expert', ['400 pkt i 3 500 zł netto', '15%', '12%', '20%', '25 w Polsce'], ['Wszystko z poziomu 1', '4 e-maile konsultacyjne w miesiącu', 'Zaproszenia na wyjazdy integracyjne połączone ze szkoleniami', 'Udział w nagrodach dla liderów rankingu', 'Miesiąc Ochronny']],
        ['Poziom 3', 'Elite Authority', ['1 000 pkt i 10 000 zł netto', '20%', '15%', '50%', '5 w Polsce'], ['Wszystko z poziomu 2', '12 e-maili konsultacyjnych w miesiącu', 'Mastermind z dr. Kaczką', '„Czerwona linia”: telefon i priorytet na WhatsApp', 'Strefa VIP na wyjazdach', 'Promocje Flash i testowanie nowości przed premierą', 'Wsparcie marki osobistej', 'Cashback wysyłany na koszt PNB']],
    ];
    $labels = ['Wymóg miesięczny', 'Prowizja, grupa A', 'Prowizja, grupa B', 'Cashback', 'Liczba miejsc'];
    $how = [
        ['Prowizja', 'Liczona od wartości netto zamówień złożonych z Twoim kodem. Rozliczenie raz w miesiącu, na podstawie Twojej faktury.'],
        ['Cashback', 'Produkty PNB o wartości równej procentowi Twojej faktury prowizyjnej netto. Sam wybierasz, co przychodzi w paczce. Pojedyncze shoty nie wchodzą do podstawy, liczą się kuracje po 30 sztuk. Koszt wysyłki paczki pokrywa partner, a na poziomie Elite Authority pokrywa go PNB.'],
        ['Niższa cena dla pacjenta', 'Z Twoim kodem pacjent płaci w sklepie PNB 5% mniej za wszystkie produkty. Ma powód, żeby zamówić u Ciebie.'],
    ];
    $example = [
        ['Cena w sklepie PNB', '134,00 zł'],
        ['Cena dla pacjenta z Twoim kodem', '127,30 zł'],
        ['Twoja prowizja jako Registered Partner (10%)', '10,35 zł'],
        ['Twoja prowizja jako Elite Authority (20%)', '20,70 zł'],
        ['Cashback Elite Authority w produktach (50%)', '10,35 zł'],
    ];
@endphp
<section id="warunki" class="hc-section">
    <div class="hc-container">
        <div class="hc-head" data-reveal>
            <h2 class="hc-h2">Warunki współpracy. Jawne, zanim założysz konto.</h2>
            <p class="hc-lead">Zaczynasz jako Registered Partner, bez wymagań. Poziom na dany miesiąc wynika z Twojej pracy w miesiącu poprzednim.</p>
        </div>
        <div class="hc-path" data-bar-hide data-reveal-group data-reveal-step="130" data-draw>
            @foreach ($levels as $index => [$level, $name, $values, $benefits])
                <article class="hc-level" data-reveal>
                    <p class="lv">{{ $level }}</p>
                    <h3 class="nm">{{ $name }}</h3>
                    <dl>
                        @foreach ($labels as $i => $label)
                            <dt>{{ $label }}</dt>
                            <dd>{{ $values[$i] }}</dd>
                        @endforeach
                    </dl>
                    <ul class="hc-dots">
                        @foreach ($benefits as $benefit)
                            <li>{{ $benefit }}</li>
                        @endforeach
                    </ul>
                    @if ($index === 0)
                        <!-- kolejne pozycje: do uzupełnienia -->
                    @endif
                </article>
            @endforeach
        </div>
        <p class="hc-small hc-path-note" data-reveal>Grupa B: wszystkie shoty, D3+K2 CHAGA, MyKEFIR Starter. Grupa A: pozostałe produkty. Suplementy diety. Gdy wymogi poziomu spełni więcej osób, niż jest miejsc, decyduje ranking punktowy. Terminy wyjazdów, spotkań Mastermind i nagród podajemy uczestnikom na bieżąco.</p>
        <div class="hc-grid-3 hc-how" data-reveal-group>
            @foreach ($how as [$title, $text])
                <article class="hc-card" data-reveal>
                    <h3 class="hc-h3">{{ $title }}</h3>
                    <p class="hc-body">{{ $text }}</p>
                </article>
            @endforeach
        </div>
        <div class="hc-example" data-reveal>
            <h3 class="hc-h3">Przykład: jedno opakowanie D3+K2 CHAGA FORTE (suplement diety)</h3>
            <table>
                <thead>
                    <tr><th scope="col">Co</th><th scope="col">Kwota</th></tr>
                </thead>
                <tbody>
                    @foreach ($example as [$what, $amount])
                        <tr><td>{{ $what }}</td><td>{{ $amount }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</section>
