@php
    $pytania = require resource_path('content/pytania.php');
    $kolumny = [array_slice($pytania, 0, 6, true), array_slice($pytania, 6, null, true)];
@endphp
<section id="pytania" class="hc-section hc-bg-sand">
    <div class="hc-container">
        <div class="hc-head" data-reveal>
            <h2 class="hc-h2">Pytania, które padają najczęściej.</h2>
        </div>
        <div class="hc-faq-cols" data-reveal>
            @foreach ($kolumny as $kolumna)
                <div>
                    @foreach ($kolumna as $index => [$pytanie, $odpowiedz])
                        <details class="hc-faq">
                            <summary>{{ $pytanie }}@icon('chevron-down')</summary>
                            @if ($index === 3)
                                <div class="hc-faq-media">
                                    <p>{!! str_replace('ppbhc.com', '<a href="https://ppbhc.com/?utm_source=premiumclub&amp;utm_medium=faq&amp;utm_campaign=pkvertex" target="_blank" rel="noopener">ppbhc.com</a>', e($odpowiedz)) !!}</p>
                                    @include('website::partials.picture', ['name' => 'hcds-h11-rozdzial-w-ksiazce', 'widths' => [280, 560], 'sizes' => '(max-width: 640px) 100vw, 240px', 'alt' => 'Rozdział autorstwa dr. Piotra Kaczki w podręczniku akademickim', 'w' => 560, 'h' => 315])
                                </div>
                            @else
                                <p>{{ $odpowiedz }}</p>
                            @endif
                        </details>
                    @endforeach
                </div>
            @endforeach
        </div>
    </div>
</section>
