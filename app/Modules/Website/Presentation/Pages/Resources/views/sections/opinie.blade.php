@php
    $opinie = (require resource_path('content/opinie.php'))['specjalisci'];
    $twarze = ['przanowska', 'kapinos', 'kucharski', 'bresinska-krawiec', 'rossudowska', 'zdunczyk', 'czernicka', 'piekarski', 'olszewska', 'oskroba-bunko', 'limanowska', 'ciapczynska'];
    // Nagrania z YouTube'a, osadzane tak jak w PK Vertex: lokalna okładka (kadr z oryginalnego nagrania),
    // odtwarzacz youtube-nocookie.com dopiero po kliknięciu, bez JavaScriptu zwykły link do YouTube'a.
    $nagrania = [
        ['kapinos', 'p5sLQUqs6CE', 'Olga Kapinos', 'Olga Kapinos, dietetyk'],
        ['przanowska', 'vB2RUttgmwQ', 'Klaudia Przanowska', 'Klaudia Przanowska, dietetyk'],
        ['rossudowska', 'tiWN9SzpJDY', 'Paulina Rossudowska', 'Paulina Rossudowska, dietetyk'],
        ['baranowska', 'XZZN80KVAog', 'Elżbieta Baranowska', 'Elżbieta Baranowska, dietetyk'],
        ['olszewska', 'hKM2RLVU_84', 'Ania Olszewska', 'Ania Olszewska, dietetyk'],
        ['piekarski', 'uyo8ggUF3N8', 'Maciej Piekarski', 'Maciej Piekarski, fizjoterapeuta'],
    ];
@endphp
<section id="opinie" class="hc-section hc-bg-mint">
    <div class="hc-faces" aria-hidden="true">
        @foreach ([$twarze, array_reverse($twarze)] as $rzad)
            <div class="hc-faces-row">
                @foreach ([...$rzad, ...$rzad, ...$rzad] as $twarz)
                    <img src="/img/hcds-portret-{{ $twarz }}-128.jpg" width="128" height="128" alt="" loading="lazy">
                @endforeach
            </div>
        @endforeach
    </div>
    <div class="hc-container">
        <div class="hc-head" data-reveal>
            <h2 class="hc-h2">Mówią specjaliści, którzy pracują z dr. Kaczką.</h2>
            <p class="hc-lead">@copy('Dietetycy i fizjoterapeuta o współpracy z dr. Piotrem Kaczką i o pracy z PRO-NOO-BIOTICS. Imię, nazwisko i twarz przy każdej opinii.')</p>
        </div>
        <div class="hc-videos" data-reveal>
            <div class="hc-video-row" data-video-row>
                @foreach ($nagrania as [$slug, $youtube, $osoba, $podpis])
                    <div class="hc-video" data-youtube="{{ $youtube }}" data-youtube-title="Opinia wideo: {{ $osoba }}">
                        @include('website::partials.picture', ['name' => "hcds-opinia-{$slug}", 'widths' => [320, 640], 'sizes' => '290px', 'alt' => "Opinia wideo: {$osoba}", 'w' => 640, 'h' => 800, 'class' => 'hc-video-cover'])
                        <a class="play" href="https://www.youtube.com/watch?v={{ $youtube }}" target="_blank" rel="noopener" aria-label="Odtwórz film: {{ $osoba }}. Połączenie z YouTube" data-youtube-play><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4.5v15l13-7.5z"/></svg></a>
                        <button class="hc-video-stop" type="button" aria-label="Zatrzymaj film: {{ $osoba }}" data-youtube-stop hidden>@icon('x')</button>
                        <span class="lab">{{ $podpis }}</span>
                    </div>
                @endforeach
            </div>
            <div class="hc-video-arrows">
                <button type="button" aria-label="Poprzednie nagrania" data-video-prev>@icon('arrow-left')</button>
                <button type="button" aria-label="Następne nagrania" data-video-next>@icon('arrow-right')</button>
            </div>
        </div>
        <div class="hc-opinions" data-reveal-group data-masonry>
            @foreach ($opinie as $opinia)
                @include('website::partials.opinion', ['opinia' => $opinia])
            @endforeach
        </div>
    </div>
</section>
