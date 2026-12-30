<?php

declare(strict_types=1);

// Film dr. Kaczki w sekcji 4 (poprawki Piotra z 13.11.2026, plik 01, Z6).
// Plik: scripts/build-videos.sh (720p, około 1,4 Mb/s, 37,5 MB). Pusty 'src' zostawia nieaktywny przycisk.
// 'okladka': kadr z 81,5 s, Piotr patrzy w kamerę (scripts/build-images.mjs); null = sama zieleń.
// 'pionowy': nagranie jest pionowe (1080 x 1920), więc blok ma szerokość do 360 px.
return [
    'src' => '/video/hcds-film-piotr-kaczka.mp4',
    'okladka' => 'hcds-film-piotr-kaczka',
    'pionowy' => true,
    'alt' => 'Film: dr Piotr Kaczka mówi do dietetyków',
    // Podpis jest potrzebny, bo w nagraniu pada wcześniejsza nazwa programu. Zmieniasz go tylko tutaj.
    'podpis' => 'W nagraniu pada wcześniejsza nazwa programu. Dziś to PNB Premium Club.',
];
