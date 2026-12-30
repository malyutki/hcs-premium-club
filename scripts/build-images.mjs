// Generuje warianty obrazów do public/img z resources/images/src. Bez filtrów i odbić: tylko kadr i skala.
import sharp from 'sharp';
import { mkdirSync } from 'node:fs';

const SRC = 'resources/images/src';
const OUT = 'public/img';
mkdirSync(OUT, { recursive: true });

// Kadr { left, top, width, height } dobrany do plików ze starej strony (pionowe, ok. 1500 x 2000 px).
// Po dostarczeniu oryginałów od Zbyszka podmień plik w resources/images/src i popraw kadr tutaj.
const portraits = ['przanowska', 'bresinska-krawiec', 'czernicka', 'oskroba-bunko', 'kapinos', 'rossudowska', 'kucharski', 'olszewska', 'limanowska', 'zdunczyk', 'piekarski', 'ciapczynska'];
const images = [
    { name: 'hcds-h01-hero', crop: { left: 0, top: 260, width: 1501, height: 1300 }, widths: [480, 960, 1440], q: 74 },
    { name: 'hcds-h04-przewodnik', crop: { left: 0, top: 180, width: 1280, height: 1600 }, widths: [480, 960, 1280] },
    { name: 'hcds-h08-akademia', crop: { left: 140, top: 340, width: 1200, height: 750 }, widths: [480, 960, 1200] },
    { name: 'hcds-h03a-okladka-katalog-produktow', widths: [240, 480] },
    { name: 'hcds-h03b-okladka-procedury-suplementacyjne', widths: [240, 480] },
    { name: 'hcds-h03c-okladka-suplementacja-w-dietoterapii', widths: [240, 480] },
    { name: 'hcds-h11-rozdzial-w-ksiazce', widths: [280, 560] },
    { name: 'hcds-h12-piotr-kaczka', crop: { left: 1000, top: 560, width: 1500, height: 1500 }, widths: [96, 192] },
    ...portraits.map((p) => ({ name: `hcds-portret-${p}`, widths: p === 'ciapczynska' ? [128, 300] : [128, 480] })),
    // Kadry z nagrań (poprawki z 13.11.2026, Z6 i Z7): scripts/build-videos.sh przekodowuje same nagrania.
    // Portret Elżbiety Baranowskiej to kadr z jej nagrania, w miejsce koła z inicjałami.
    { name: 'hcds-portret-baranowska', crop: { left: 0, top: 100, width: 1080, height: 1080 }, widths: [128, 480] },
    // Okładka filmu: kadr z 81,5 s, Piotr patrzy w kamerę. Film pionowy, więc bez kadrowania.
    { name: 'hcds-film-piotr-kaczka', widths: [360, 720] },
    // Okładki kafli 4:5. Kapinos kadrowana nad napisami wgranymi w nagranie.
    { name: 'hcds-opinia-kapinos', crop: { left: 430, top: 1180, width: 1300, height: 1625 }, widths: [320, 640] },
    { name: 'hcds-opinia-przanowska', crop: { left: 0, top: 200, width: 2160, height: 2700 }, widths: [320, 640] },
    { name: 'hcds-opinia-rossudowska', crop: { left: 0, top: 250, width: 1080, height: 1350 }, widths: [320, 640] },
    { name: 'hcds-opinia-baranowska', crop: { left: 0, top: 150, width: 1080, height: 1350 }, widths: [320, 640] },
    { name: 'hcds-opinia-olszewska', crop: { left: 0, top: 120, width: 768, height: 960 }, widths: [320, 640] },
    { name: 'hcds-opinia-piekarski', crop: { left: 0, top: 250, width: 1080, height: 1350 }, widths: [320, 640] },
];

for (const image of images) {
    for (const width of image.widths) {
        const base = () => {
            const pipeline = sharp(`${SRC}/${image.name}.jpg`).rotate();
            return (image.crop ? pipeline.extract(image.crop) : pipeline).resize({ width, withoutEnlargement: true });
        };
        await base().webp({ quality: image.q ?? 78, effort: 6 }).toFile(`${OUT}/${image.name}-${width}.webp`);
        await base().jpeg({ quality: image.q ?? 80, mozjpeg: true }).toFile(`${OUT}/${image.name}-${width}.jpg`);
    }
}

// apple-touch-icon.png ma znak programu i powstaje z scripts/apple-touch-icon.html (zrzut 180 x 180).
for (const [size, file] of [[32, 'favicon-32.png'], [512, 'favicon-512.png']]) {
    await sharp('public/favicon.svg', { density: 384 }).resize(size, size).png().toFile(`public/${file}`);
}
