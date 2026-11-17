@php
    $cards = [
        ['Co punktujemy najwyżej', 'Najwięcej punktów dają produkty, od których zaczyna się dobra dietoterapia: profilaktyka i uzupełnianie niedoborów. To najbardziej newralgiczna część pracy z pacjentem, dlatego ją premiujemy.'],
        ['Co wynika z punktów', 'Suma punktów z miesiąca wyznacza Twój poziom w programie, a z nim prowizję, cashback i kolejne formy wsparcia. Każdy miesiąc zaczynasz od zera, więc każdy jest nową szansą.'],
        ['Jak powstaje ranking', 'Z punktów wszystkich uczestników powstaje ranking. Sprawdzasz go w Panelu Partnera, a raz w tygodniu dostajesz e-mailem swoje miejsce. Każdy występuje w rankingu pod identyfikatorem, bez imienia i nazwiska, więc tylko Ty wiesz, które miejsce jest Twoje. W rankingu widać punkty z bieżącego miesiąca i od początku roku. Wiesz, gdzie jesteś i ile brakuje Ci do kolejnego poziomu. Ranking rozstrzyga też o miejscach na poziomach Clinical Expert i Elite Authority.'],
    ];
@endphp
<section id="punkty" class="hc-section hc-bg-sand">
    <div class="hc-container">
        <div class="hc-head" data-reveal>
            <h2 class="hc-h2">Punkty PNB: liczy się plan dla pacjenta.</h2>
            <p class="hc-lead">Każdy produkt, który rekomendujesz pacjentowi, ma przypisaną wartość punktową. Punkty zbierasz z zamówień złożonych z Twoim kodem.</p>
        </div>
        <div class="hc-grid-3" data-reveal-group>
            @foreach ($cards as [$title, $text])
                <article class="hc-card" data-reveal>
                    <h3 class="hc-h3">{{ $title }}</h3>
                    <p class="hc-body">{{ $text }}</p>
                </article>
            @endforeach
        </div>
        <div class="hc-grid-2 hc-points-split">
            <div class="hc-rules" data-reveal>
                <h3 class="hc-h3">Dwie zasady, które działają na Twoją korzyść</h3>
                <ul class="hc-dots">
                    <li>@copy('**Miesiąc Ochronny.** Na poziomach Clinical Expert i Elite Authority słabszy miesiąc nie zabiera statusu. Spadek następuje dopiero po dwóch takich miesiącach z rzędu.')</li>
                    <li>@copy('**Komplet gabinetowy.** Po trzech kolejnych miesiącach powyżej poziomu Registered Partner dostajesz imienny egzemplarz.')</li>
                </ul>
                <p class="hc-body">Dzięki temu mały gabinet, który pracuje z pacjentem głęboko, może być w rankingu wyżej niż duży.</p>
                <p class="hc-small">Szczegółową punktację produktów dostajesz po założeniu konta, w załączniku do regulaminu.</p>
            </div>
            <article class="hc-card" data-reveal>
                <p class="hc-eyebrow">Panel Partnera</p>
                <h3 class="hc-h3">Twoje konto. Wszystko w jednym miejscu.</h3>
                <p class="hc-body">Po zalogowaniu sprawdzasz swój poziom, punkty z bieżącego miesiąca, prowizję i miejsce w rankingu. W Panelu czekają też: Twój kod dla pacjentów, Biblioteka Wiedzy i Przypadków, nagrania Piątkowej Kliniki PNB, a od poziomu Active Specialist baza „Trudne Przypadki”.</p>
            </article>
        </div>
    </div>
</section>
