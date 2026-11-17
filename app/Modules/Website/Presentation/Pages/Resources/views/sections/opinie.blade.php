@php
    $opinie = (require resource_path('content/opinie.php'))['specjalisci'];
    $twarze = ['przanowska', 'kapinos', 'kucharski', 'bresinska-krawiec', 'rossudowska', 'zdunczyk', 'czernicka', 'piekarski', 'olszewska', 'oskroba-bunko', 'limanowska', 'ciapczynska'];
    // Plik nagrania wpisz w 'src' po przekodowaniu; pusty 'src' zostawia nieaktywny przycisk.
    $nagrania = [
        ['kapinos', 'Olga Kapinos', 'Olga Kapinos, dietetyk', ''],
        ['przanowska', 'Klaudia Przanowska', 'Klaudia Przanowska, dietetyk', ''],
        ['rossudowska', 'Paulina Rossudowska', 'Paulina Rossudowska, dietetyk', ''],
        [null, 'Elżbieta Baranowska', 'Elżbieta Baranowska, dietetyk', ''],
        ['olszewska', 'Ania Olszewska', 'Ania Olszewska, dietetyk', ''],
        ['piekarski', 'Maciej Piekarski', 'Maciej Piekarski, fizjoterapeuta', ''],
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
                @foreach ($nagrania as [$portret, $osoba, $podpis, $src])
                    <div class="hc-video" data-video data-src="{{ $src }}">
                        @if ($portret)
                            @include('website::partials.picture', ['name' => "hcds-portret-{$portret}", 'widths' => [480], 'sizes' => '290px', 'alt' => "Opinia wideo: {$osoba}", 'w' => 480, 'h' => 480, 'class' => 'hc-video-cover'])
                        @else
                            <span class="hc-video-initials" role="img" aria-label="Opinia wideo: {{ $osoba }}">EB</span>
                        @endif
                        <button class="play" type="button" aria-label="Odtwórz film: {{ $osoba }}" @disabled($src === '')><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4.5v15l13-7.5z"/></svg></button>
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
