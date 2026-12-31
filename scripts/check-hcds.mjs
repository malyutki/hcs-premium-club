#!/usr/bin/env node
// Kontrola z wytycznych, sekcja 20, punkty 1-5, na zbudowanej stronie, uzupełniona o poprawki z 13.11.2026 (plik 01, Z12)
// z 26.11.2026 (plik 06, rozdział „Kontrola”), z maila z 01.12.2026 (plik 07, zmiany warunków handlowych)
// i ze zmiany nazwy z 29.12.2026 (paczka Z18-Z34, rozdział „Kontrola”).
// Użycie: node scripts/check-hcds.mjs [adres] [plik wytycznych] [plik poprawek] [plik poprawek 06] [plik zmian 07] [plik zmiany nazwy 08]
import { readFileSync, readdirSync, existsSync } from 'node:fs';

const base = process.argv[2] ?? 'http://127.0.0.1:8123';
const guide = process.argv[3] ?? 'docs/sources/LANDING_HCDS/HCDS_wytyczne_Claude_Code_landing_v1.md';
const changes = process.argv[4] ?? 'docs/sources/HCDS_POPRAWKI_2026-11-13/PACZKA_DLA_MAURYCEGO_HCDS_FINAL/01_ZMIANY_NA_STRONIE.md';
const changes06 = process.argv[5] ?? 'docs/sources/HCDS_POPRAWKI_2026-11-26/PACZKA_DLA_MAURYCEGO_HCDS_Z13-Z17_FINAL/06_ZMIANY_NA_STRONIE_Z13-Z17.md';
const changes07 = process.argv[6] ?? 'docs/sources/HCDS_KODY_2026-12-01/07_ZMIANY_NA_STRONIE_2026-12-01.md';
const changes08 = process.argv[7] ?? 'docs/sources/PNB_PREMIUM_CLUB_2026-12-29/PACZKA_DLA_MAURYCEGO_PNB_PREMIUM_CLUB_Z18-Z34_FINAL/07_ZMIANA_NAZWY_Z18-Z34.md';
const pages = ['/', '/rejestracja', '/regulamin'];
const results = [];
const report = (name, ok, detail = '') => results.push({ name, ok, detail });

const fetchText = async (path) => (await fetch(base + path)).text();
const visible = (html) => html
    .replace(/<script[\s\S]*?<\/script>/g, ' ').replace(/<style[\s\S]*?<\/style>/g, ' ').replace(/<!--[\s\S]*?-->/g, ' ')
    .replace(/<\/(p|h\d|li|div|td|th|dd|dt|summary|a|button|span)>/g, (m) => (m === '</span>' || m === '</a>' ? m : `${m}\n`))
    .replace(/<[^>]+>/g, '')
    .replace(/&amp;/g, '&').replace(/&quot;/g, '"').replace(/&#039;/g, "'").replace(/&lt;/g, '<').replace(/&gt;/g, '>');
const attrs = (html) => [...html.matchAll(/\s(?:alt|title|aria-label|content)="([^"]*)"/g)].map((m) => m[1]).join('\n');
const norm = (text) => text.replace(/\s+/g, ' ').trim();
// Zmiana nazwy (Z18-Z34, 29.12.2026): wcześniejsze wytyczne mają starą nazwę i teksty sprzed zmiany, więc przed porównaniem
// dostają nowe. Akademia HCDS i cytaty zostają. Teksty MA BYĆ z paczki są sprawdzane osobno, znak w znak.
const renamed = (text) => (text.startsWith('„') ? text : text
    .replace(/HCDS · Holistic Clinical Dietetics Society/g, 'PNB Premium Club · program partnerski PRO-NOO-BIOTICS')
    .replace(/^Holistic Clinical Dietetics Society$/, 'Program partnerski PRO-NOO-BIOTICS')
    .replace('Podajesz dane i link do profilu zawodowego.', 'Podajesz dane i link do swojego profilu.')
    .replace('Po weryfikacji profilu przez biuro HCDS.', 'Po ocenie profilu przez Biuro PNB Premium Club.')
    .replace(/^Link do profilu zawodowego$/, 'Link do profilu')
    .replace(/\bbiuro HCDS\b/g, 'Biuro HCDS')
    .replace(/(?<!Akademi[aię] )\bHCDS\b(?!_)/g, 'PNB Premium Club'));

const html = Object.fromEntries(await Promise.all(pages.map(async (p) => [p, await fetchText(p)])));
const all = pages.map((p) => `${visible(html[p])}\n${attrs(html[p])}`).join('\n');
const page = norm(visible(html['/']));

// 1. Zakazane ciągi
const banned = [/[—–]/, /\bHCS\b/, /Holistic Clinical Society/, /klient/i, /kup teraz/i, /ostatnie miejsca/i, /tylko dziś/i, /lorem/i, /\[kolejne pozycje/, /propozycja/i, /FOTO-/, /PODGLAD/, /\[CZEKA\]/, /\[TEKST\]/, /pkt\./, /\d+(,\d)? pkt za/,
    /Klub/, /Basic/, /produkty z grupy A/, /szkolenia stacjonarne/, /przydziela Ci kod/, /poza zestawami/,
    // Plik 06 (26.11.2026), kontrola, punkt 1.
    /Trzy rzeczy w jednym miejscu/, /Ktoś, kogo możesz zapytać/, /Mniej papieru, więcej porządku/, /Doszkolenie online/, /wiedzę domykasz online/, /wchodzisz do Premium/, /superwizj/,
    /Gabinet, który zarabia/, /Kobieta 35\+ w gabinecie/, /Od wywiadu do decyzji/, /sztuczna inteligencja/i, /ChatGPT/, /Claude/, /Gemini/];
for (const pattern of banned) report(`zakazane ${pattern}`, !pattern.test(all), all.match(pattern)?.[0] ?? '');
// Paczka Z18-Z34, kontrola: zakazane ciągi w tekście, atrybutach i sekcji head (regulamin poza kontrolą nazwy, Z34).
const loginPages = { '/panel': await fetchText('/panel'), '/biuro': await fetchText('/biuro') };
const scopeOf = (h) => `${h.match(/<title>[^<]*<\/title>/)?.[0] ?? ''}\n${visible(h)}\n${attrs(h)}\n${[...h.matchAll(/\s(?:placeholder|href)="([^"]*)"/g)].map((m) => m[1]).join('\n')}\n${[...h.matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)].map((m) => m[1]).join('\n')}`;
const renamedPages = { '/': html['/'], '/rejestracja': html['/rejestracja'], ...loginPages };
const oldWords = [/Society/, /Certyfikat HCDS/, /biuro HCDS/i, /Panel Partnera HCDS/, /Narzędzia AI HCDS/, /profilu zawodowego/, /weryfikacji profilu/, /Dziś to HCDS/, /hcds\.pl/, /utm_source=hcds/, /HCDS[0-9]+/];
const oldHits = Object.entries(renamedPages).flatMap(([p, h]) => oldWords.filter((w) => w.test(scopeOf(h))).map((w) => `${p} ${w}`));
report('zakazane ciągi ze zmiany nazwy', oldHits.length === 0, oldHits.join(', '));
report('hcds.pl nie ma w kodzie wynikowym', !Object.values({ ...html, ...loginPages }).some((h) => h.includes('hcds.pl')));
const allowedOld = ['Akademia HCDS', 'Program HCDS łączy moją pasję', 'HCDS to dla mnie coś więcej niż program partnerski'];
const oldName = Object.entries(renamedPages).flatMap(([p, h]) => (p === '/' ? allowedOld : allowedOld.slice(0, 1))
    .reduce((text, ok) => text.replaceAll(ok, ''), scopeOf(h)).split('\n').filter((line) => /\bHCDS\b/.test(line)).map((line) => `${p}: ${norm(line)}`));
report('nazwa HCDS tylko w Akademii i dwóch opiniach', oldName.length === 0, [...new Set(oldName)].join(' | '));
const certificates = Object.entries(renamedPages).map(([p, h]) => [p, (scopeOf(h).match(/certyfikat/gi) ?? []).length]).filter(([p, n]) => n !== (p === '/' ? 1 : 0));
const sectionOf = (id) => (html['/'].split(`<section id="${id}"`)[1] ?? '').split('</section>')[0];
report('certyfikat tylko w „Znasz to?”', certificates.length === 0 && sectionOf('znasz-to').includes('<h3 class="hc-h3">Kolejny certyfikat, ten sam poniedziałek</h3>'), certificates.map(([p, n]) => `${p} ${n}`).join(', '));
const occurrences = (text) => page.split(text).length - 1;
[['Program partnerski PRO-NOO-BIOTICS', 2], ['· program partnerski PRO-NOO-BIOTICS ·', 1], ['Prowadzą: dr Piotr Kaczka i Marta Ciapczyńska.', 1], ['Dziś to PNB Premium Club.', 1], ['Narzędzia AI PNB Premium Club', 1]]
    .forEach(([text, expected]) => report(`liczba: ${text}`, occurrences(text) === expected, `${occurrences(text)}/${expected}`));
report('Narzędzia AI PNB Premium Club w Akademii', norm(visible(sectionOf('akademia'))).includes('Narzędzia AI PNB Premium Club'));
report('ocena profilu w pytaniach i FAQPage', html['/'].split('Po ocenie profilu przez Biuro PNB Premium Club.').length - 1 === 2);
report('Link do profilu w formularzach', ['/', '/rejestracja'].every((p) => html[p].includes('>Link do profilu</label>')));
report('zdanie nad regulaminem', norm(visible(html['/regulamin'])).includes('Program działa teraz pod nazwą PNB Premium Club (wcześniej HCDS).'));
const titles = { '/': 'PNB Premium Club - program dla dietetyków i specjalistów zdrowia | dr Piotr Kaczka', '/rejestracja': 'Załóż konto w PNB Premium Club', '/panel': 'Zaloguj się - Panel Partnera PNB Premium Club', '/biuro': 'Zaloguj się - Biuro PNB Premium Club' };
const badTitles = Object.entries(titles).filter(([p, title]) => !renamedPages[p].includes(`<title>${title}</title>`)).map(([p]) => p);
report('tytuły stron', badTitles.length === 0, badTitles.join(', '));
const site = 'https://premiumclub.pro-noo-biotics.com';
const badUrls = pages.filter((p) => { const url = `${site}${p}`.replace(/\/$/, ''); return !html[p].includes(`rel="canonical" href="${url}"`) || !html[p].includes(`property="og:url" content="${url}"`); });
report('canonical i og:url pod nowym adresem', badUrls.length === 0, badUrls.join(', '));
// Nazwa w konkretnych elementach, na każdej stronie osobno: tekst z innego miejsca albo z <title> nie wystarcza.
const inner = (h, from, open, close) => { const part = (h.split(from)[1] ?? '').match(new RegExp(`${open}([\\s\\S]*?)${close}`)); return part ? norm(visible(part[1])) : '(brak)'; };
const brand = 'PNB Premium Club'; const mark = `${brand}Program partnerski PRO-NOO-BIOTICS`;
const elements = [
    ...pages.flatMap((p) => [
        [`${p} znak w nagłówku`, inner(html[p], 'id="naglowek"', '<a class="hc-mark"[^>]*>', '</a>'), mark],
        [`${p} znak w stopce`, inner(html[p], 'id="stopka"', '<a class="hc-mark on-dark"[^>]*>', '</a>'), mark],
        [`${p} pierwsza kolumna stopki`, inner(html[p], 'id="stopka"', '<p class="hc-footer-h">', '</p>'), brand],
        [`${p} duży napis`, inner(html[p], 'id="stopka"', '<p class="hc-footer-giant" aria-hidden="true">', '</p>'), brand],
        [`${p} Akademia HCDS w stopce`, inner(html[p], 'id="stopka"', '<a href="/#akademia">', '</a>'), 'Akademia HCDS'],
        [`${p} og:site_name`, html[p].match(/property="og:site_name" content="([^"]*)"/)?.[1], brand],
        [`${p} og:image`, html[p].match(/property="og:image" content="([^"]*)"/)?.[1], `${site}/img/hcds-og.jpg`],
    ]),
    ['/ og:title', html['/'].match(/property="og:title" content="([^"]*)"/)?.[1], titles['/']],
    ['/ hero eyebrow', inner(html['/'], 'id="hero"', '<p class="hc-eyebrow[^"]*"[^>]*>', '</p>'), `${brand} · program partnerski PRO-NOO-BIOTICS · dla dietetyków i specjalistów zdrowia`],
    ['/ hero lead', inner(html['/'], 'id="hero"', '<p class="hc-lead[^"]*"[^>]*>', '</p>'), `${brand} to program dr. Piotra Kaczki. Dostajesz:`],
    ['/ dla kogo', inner(html['/'], 'id="dla-kogo"', '<h3 class="hc-h3">', '</h3>'), `${brand} jest dla Ciebie, jeśli`],
    ['/ karta Akademii', inner(html['/'], 'id="akademia"', '<p class="hc-eyebrow">', '</p>'), 'Akademia HCDS'],
    ['/ prowadzący pod tytułem Akademii', inner(html['/'], 'id="akademia"', 'z pacjentką jutro\\.</h3>\\s*<p class="hc-small">', '</p>'), 'Prowadzą: dr Piotr Kaczka i Marta Ciapczyńska.'],
    ['/ nagłówek formularza', inner(html['/'], 'hc-signup-card', '<h3 class="hc-h3">', '</h3>'), 'Załóż konto w PNB Premium Club'],
    ['/rejestracja nagłówek formularza', inner(html['/rejestracja'], 'hc-signup-card', '<h2 class="hc-h3">', '</h2>'), 'Załóż konto w PNB Premium Club'],
    ['/regulamin zdanie nad tytułem', inner(html['/regulamin'], '<main', '<p class="hc-small[^"]*">', '</p>\\s*<h1'), 'Program działa teraz pod nazwą PNB Premium Club (wcześniej HCDS). Poniższy regulamin obowiązuje do czasu publikacji wersji z nową nazwą.'],
    ['/panel znak', inner(loginPages['/panel'], '<header', '<a class="hc-mark"[^>]*>', '</a>'), `${brand}Panel Partnera`],
    ['/biuro znak', inner(loginPages['/biuro'], '<header', '<a class="hc-mark"[^>]*>', '</a>'), `${brand}Biuro PNB Premium Club`],
];
const wrongElements = elements.filter(([, actual, expected]) => actual !== expected).map(([name, actual]) => `${name}: ${actual}`);
report(`nazwa w elementach (${elements.length})`, wrongElements.length === 0, wrongElements.join(' | '));
const oldCount = { '/': 4, '/rejestracja': 1, '/panel': 0, '/biuro': 0 };
const badCount = Object.entries(oldCount).map(([p, n]) => [p, (visible(renamedPages[p]).match(/HCDS/g) ?? []).length, n]).filter(([, actual, n]) => actual !== n);
report('liczba wystąpień HCDS: karta Akademii, stopka, dwie opinie', badCount.length === 0, badCount.map(([p, actual, n]) => `${p} ${actual}/${n}`).join(', '));
const ld = [...html['/'].matchAll(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g)].map((m) => JSON.parse(m[1]));
report('Organization.url pod nowym adresem', ld.find((n) => n['@type'] === 'Organization')?.url === site, ld.find((n) => n['@type'] === 'Organization')?.url);
const questions = [...html['/'].split('id="pytania"')[1].split('</section>')[0].matchAll(/<summary>([\s\S]*?)<\/summary>([\s\S]*?)<\/details>/g)].map((m) => [m[1], m[2]].map((part) => norm(visible(part))));
const answers = ld.find((n) => n['@type'] === 'FAQPage')?.mainEntity ?? [];
const badFaq = questions.filter(([q, a], i) => norm(answers[i]?.name ?? '') !== q || norm(answers[i]?.acceptedAnswer.text ?? '') !== a).map(([q]) => q);
if (questions.length !== answers.length) badFaq.push(`${questions.length} pytań, ${answers.length} w FAQPage`);
report('FAQPage zgodne z pytaniami na stronie', badFaq.length === 0, badFaq.join(' | '));
const listLength = (section, title) => (html['/'].split(`id="${section}"`)[1].split(title)[1].split('<ul class="hc-dots">')[1].split('</ul>')[0].match(/<li>/g) ?? []).length;
report('4 punkty w „Zawsze masz kogo zapytać”', listLength('program', 'Zawsze masz kogo zapytać') === 4);
report('3 punkty w Active Specialist', listLength('warunki', 'Active Specialist') === 3);
// Teksty MA BYĆ Z21-Z31 i zdanie z Z34 znak w znak, bez sekcji head. Elementy, tytuły i adresy sprawdzają punkty wyżej.
if (existsSync(changes08)) {
    const body = Object.fromEntries(Object.entries({ ...html, ...loginPages }).map(([p, h]) => [p, norm(visible(h.replace(/<head>[\s\S]*?<\/head>/, '')))]));
    // Strona, na której blok ma być: rejestracja (Z29) w dwóch miejscach, ekrany logowania (Z31) i regulamin (Z34) osobno.
    const pagesFor = (heading) => (/Z29/.test(heading) ? ['/', '/rejestracja'] : /Z31a/.test(heading) ? ['/panel'] : /Z31b/.test(heading) ? ['/biuro'] : /Z34/.test(heading) ? ['/regulamin'] : ['/']);
    const texts = []; let block = null; let expected = false; let section = '';
    readFileSync(changes08, 'utf8').split('\n').forEach((line) => {
        if (line.startsWith('```')) { if (block !== null && expected && /^#+ Z(2[1-9]|3[014])/.test(section)) texts.push(...block.map((text) => [text, pagesFor(section)])); block = block === null ? [] : null; if (block === null) expected = false; return; }
        if (block !== null) { if (line.trim()) block.push(norm(line)); return; }
        if (/^#+ Z\d/.test(line)) section = line;
        if (/^MA BYĆ|dodaj jedną linię/.test(line)) expected = true;
        if (/^JEST|^Usuń/.test(line)) expected = false;
    });
    const absent = texts.flatMap(([text, where]) => where.filter((p) => !body[p].includes(text)).map((p) => `${p}: ${text}`));
    report(`teksty ze zmiany nazwy 1:1 (${texts.length})`, texts.length > 20 && absent.length === 0, absent.join(' | '));
} else {
    report('plik zmiany nazwy', false, `brak pliku ${changes08}`);
}
report('adres /klub tylko w przekierowaniu', !Object.values(html).some((h) => /href="\/klub/.test(h)));
// Z1j: słowo klub w kodzie strony tylko w regule przekierowania.
const sources = (dir) => readdirSync(dir, { withFileTypes: true }).flatMap((e) => (e.isDirectory() ? sources(`${dir}/${e.name}`) : [`${dir}/${e.name}`]));
const clubInCode = ['app', 'resources', 'routes', 'config'].flatMap(sources).filter((f) => !f.endsWith('.DS_Store'))
    .flatMap((f) => readFileSync(f, 'utf8').split('\n').map((line, i) => [f, i + 1, line]))
    .filter(([f, , line]) => /klub/i.test(line) && !(f.endsWith('Routes/web.php') && /Route::permanentRedirect\('\/klub', '\/panel'\)/.test(line)))
    .map(([f, n]) => `${f}:${n}`);
report('słowo klub w kodzie', clubInCode.length === 0, clubInCode.join(', '));
// Etap B: teksty Panelu, Biura, e-maili i zgód (plan etapu B, §6) bez długich myślników, w całości.
const stageBTexts = ['resources/content/panel.php', 'resources/content/biuro.php', 'resources/content/emaile.php', 'resources/content/zgody.php'];
const missingTexts = stageBTexts.filter((f) => !existsSync(f));
const dashInTexts = stageBTexts.filter((f) => existsSync(f))
    .flatMap((f) => readFileSync(f, 'utf8').split('\n').map((line, i) => [f, i + 1, line]))
    .filter(([, , line]) => /[\u2013\u2014]/.test(line)).map(([f, n]) => `${f}:${n}`);
report('długie myślniki w tekstach Panelu, Biura, e-maili i zgód', missingTexts.length === 0 && dashInTexts.length === 0, [...missingTexts.map((f) => `brak pliku ${f}`), ...dashInTexts].join(', '));
report('prosty cudzysłów w widocznym tekście', !pages.some((p) => visible(html[p]).includes('"')));
const phones = [...all.matchAll(/(?:\+48[\s-]?)?\b\d{3}[\s-]\d{3}[\s-]\d{3}\b/g)].map((m) => m[0]).filter((v) => !v.includes('531 198 828'));
report('jedyny numer telefonu', phones.length === 0, phones.join(', '));
const raw = Object.values(html).join('\n').replace(/<script type="application\/ld\+json">/g, '');
const emails = [...new Set([...raw.matchAll(/[\w.+-]+@[\w-]+\.[\w.-]*\w/g)].map((m) => m[0]))].filter((e) => e !== 'sekretariat@pro-noo-biotics.com' && !/\.(png|jpg|webp|woff2)$/.test(e));
report('jedyny adres e-mail', emails.length === 0, emails.join(', '));

// Kolory i czcionki w wynikowym CSS
const cssFile = readdirSync('public/build/assets').find((f) => f.endsWith('.css'));
const css = readFileSync(`public/build/assets/${cssFile}`, 'utf8');
const tokens = [...readFileSync('resources/css/tokens.css', 'utf8').matchAll(/#[0-9a-f]{3,8}\b/gi)].map((m) => m[0].toLowerCase());
const hexes = [...new Set([...css.matchAll(/#[0-9a-f]{3,8}\b/gi)].map((m) => m[0].toLowerCase()))].filter((c) => !tokens.includes(c) && c !== '#fff' && !/^#(0f3d33|0a2b24)[0-9a-f]{2}$|^#a9d3bf40$|^#0000$/.test(c)); // minifier zapisuje rgba(...) i transparent jako HEX
report('kolory HEX z palety', hexes.length === 0, hexes.join(', '));
const rgbas = [...new Set([...css.matchAll(/rgba?\([^)]*\)/g)].map((m) => m[0]))].filter((c) => !/^rgba\(15,\s?61,\s?51,/.test(c) && !/^rgba\(169,\s?211,\s?191,\s?\.25\)/.test(c));
report('kolory rgba z wytycznych', rgbas.length === 0, rgbas.join(', '));
const families = [...new Set([...css.matchAll(/font-family:([^;}]+)/g)].map((m) => m[1].trim()))];
const allowed = /^(var\(--hc-font-(display|text)\)|inherit|"?Fraunces"?|"?Plus Jakarta Sans"?)$/;
report('rodziny czcionek', families.every((f) => allowed.test(f)), families.filter((f) => !allowed.test(f)).join(', '));
const terra = [...css.matchAll(/([^{}]+)\{[^{}]*var\(--hc-terra[^)]*\)[^{}]*\}/g)].map((m) => m[1].trim()).filter((s) => !s.startsWith(':root') && !/hc-btn\.primary/.test(s));
report('terakota tylko na głównym przycisku', terra.length === 0, terra.join(', '));

// 2. Wymagane ciągi
const required = ['Jutro w gabinecie wiesz, co zrobić. I nie zostajesz z tym w pojedynkę.', 'Wiedzę podaną jako gotowe decyzje', 'Suplementację kliniczną PRO-NOO-BIOTICS z jawnymi warunkami współpracy', 'Narzędzia do pracy z pacjentem', 'Znasz to?', 'Kto jest po drugiej stronie.', 'Trzy kroki. Pierwszy zajmuje kilka minut.', 'Warunki współpracy. Jawne, zanim założysz konto.', 'Punkty PNB: liczy się plan dla pacjenta.', 'Co dochodzi w kolejnych miesiącach.', 'Mówią specjaliści, którzy pracują z dr. Kaczką.', 'Sprawdź, czy to miejsce dla Ciebie.', 'Pytania, które padają najczęściej.', 'Twoja wiedza jest gotowa. Brakuje systemu, który zamienia ją w decyzje.', 'PRO-NOO-BIOTICS to suplementy diety.', 'Suplementy diety.', 'suplement diety', '+48 531 198 828', 'sekretariat@pro-noo-biotics.com'];
const missing = required.filter((text) => !page.includes(text));
report('wymagane ciągi', missing.length === 0, missing.join(' | '));
const requiredChanges = ['Panel Partnera', 'Warsztaty stacjonarne', 'Ustalasz swój kod', 'poza tą pulą miejsc',
    // Plik 06, kontrola, punkt 2.
    'Nie musisz wiedzieć wszystkiego. Wystarczy, że wiesz, kogo zapytać.', 'Zawsze masz kogo zapytać', 'Narzędzia AI oparte na naszej wiedzy', 'Pytasz o przypadek. Odpowiada nasze doświadczenie.',
    'Pacjent wychodzi z planem. Ty kończysz dzień ze spokojną głową.', 'Teraz zamykamy tę wiedzę w narzędziach AI', 'Narzędzia AI PNB Premium Club', 'Nasze doświadczenie. Na jedno kliknięcie.',
    'Tego nie zrobi za Ciebie żadne narzędzie.', 'Czy narzędzia AI mają mnie zastąpić?', 'Narzędzia do pracy z pacjentem'];
const missingChanges = requiredChanges.filter((text) => !page.includes(text));
report('wymagane ciągi z poprawek', missingChanges.length === 0, missingChanges.join(' | '));
// Plik 07 (01.12.2026): pacjent ma stałą zniżkę kwotową, „5%” zniżki i grupy A/B znikają ze strony.
report('bez 5% zniżki dla pacjenta', !/5% mniej|5% zniżki|grup[aąy] [AB]\b/.test(page), page.match(/5% mniej|5% zniżki|grup[aąy] [AB]\b/)?.[0] ?? '');
const times = (text) => page.split(text).length - 1;
report('W przygotowaniu co najmniej 4 razy', times('W przygotowaniu') >= 4, `${times('W przygotowaniu')}`);
report('Wkrótce dokładnie raz', times('Wkrótce') === 1, `${times('Wkrótce')}`);
report('Decyzję zawsze podejmujesz Ty co najmniej 2 razy', times('Decyzję zawsze podejmujesz Ty') >= 2, `${times('Decyzję zawsze podejmujesz Ty')}`);
report('dostają zaproszenie jako pierwsze 2 razy', times('dostają zaproszenie jako pierwsze') === 2, `${times('dostają zaproszenie jako pierwsze')}`);

// Każdy tekst z wytycznych znak w znak (bloki bez języka i komórki tabel z treścią)
// Poprawki z 13.11.2026: bloki po JEST wypadają z kontroli v1, bloki po MA BYĆ (i blok filmu) muszą być na stronie znak w znak.
const superseded = new Set();
const replacements = [];
// Bloki po JEST wypadają z kontroli, pozostałe bloki muszą być na stronie znak w znak.
// W pliku 06 dopiski w nawiasach kwadratowych i etykiety pól (Tytuł:, Opis:...) są dla wykonawcy, a drzewo z „Gdzie w kodzie” nie jest tekstem strony.
const parseChanges = (file, annotated) => {
    const out = { old: [], fresh: [] };
    let mode = 'nowy'; let inside = false; let heading = '';
    const strip = (line) => (annotated
        ? line.replace(/(\s+\[[^\]]*\])+\s*$/, '').replace(/^(Tytuł|Opis|Link|Tekst, akapit \d+|Mały tekst pod listą \([^)]*\)): /, '')
        : line);
    readFileSync(file, 'utf8').split('\n').forEach((line) => {
        if (line.startsWith('```')) { inside = !inside; return; }
        if (inside) {
            if (annotated && /Gdzie w kodzie/.test(heading)) return;
            if (annotated) [...line.matchAll(/było: ([^\]]+)\]/g)].forEach((m) => out.old.push(m[1]));
            if (!line.trim() || (annotated && /^Punkty:$/.test(line.trim()))) return;
            (mode === 'jest' ? out.old : out.fresh).push(strip(line));
            return;
        }
        if (line.startsWith('#')) heading = line;
        if (/^(#|\*\*)/.test(line)) mode = 'nowy';
        if (/\bJEST\b/.test(line)) { mode = 'jest'; [...line.matchAll(/`([^`]+)`/g)].forEach((m) => out.old.push(m[1])); }
        if (/MA BYĆ/.test(line)) mode = 'ma';
    });
    return out;
};
const cleanLine = (s) => norm(s.replace(/^(- |\d\. )/, '').replace(/\*\*/g, '').replace(/^(Nadtytuł|Znaczek): /, ''));
let parsed06 = { old: [], fresh: [] };
if (existsSync(changes06)) parsed06 = parseChanges(changes06, true);
else report('plik poprawek 06', false, `brak pliku ${changes06}`);
// Z13c: karta „Narzędzia do pracy z pacjentem” znika w całości (jej punkty przechodzą do innych kart, nadtytuł zostaje w hero).
parsed06.old.push('Mniej papieru, więcej porządku');
let parsed07 = { old: [], fresh: [] };
if (existsSync(changes07)) parsed07 = parseChanges(changes07, false);
else report('plik zmian 07', false, `brak pliku ${changes07}`);
const old07 = new Set(parsed07.old.map(cleanLine));
const old06 = new Set([...parsed06.old, ...parsed07.old].map(cleanLine));
if (existsSync(changes)) {
    const parsed = parseChanges(changes, false);
    parsed.old.forEach((line) => superseded.add(line));
    // Teksty z 13.11, które plik 06 zastępuje (JEST w pliku 06), wypadają z kontroli 1:1.
    parsed.fresh.filter((line) => !old06.has(cleanLine(line.replace(/^\[(.+)\]$/, '$1')))).forEach((line) => replacements.push(line));
} else {
    report('plik poprawek', false, `brak pliku ${changes}`);
}
parsed06.old.forEach((line) => superseded.add(line));
parsed06.fresh.filter((line) => !old07.has(cleanLine(line))).forEach((line) => replacements.push(line));
parsed07.old.forEach((line) => superseded.add(line));
parsed07.fresh.forEach((line) => replacements.push(line));
// Z22c i Z25 (29.12.2026): certyfikat znika z programu.
const removed08 = ['Certyfikat HCDS do gabinetu (od poziomu Active Specialist).', 'Certyfikat HCDS do gabinetu'];
removed08.forEach((line) => superseded.add(line));

if (existsSync(guide)) {
    const lines = readFileSync(guide, 'utf8').split('\n');
    const start = lines.findIndex((l) => l.startsWith('## 6. Sekcja 0'));
    const end = lines.findIndex((l) => l.startsWith('## 20. Kontrola'));
    const blocks = [];
    let inside = false; let language = '';
    lines.slice(start, end).forEach((line) => {
        if (line.startsWith('```')) { if (!inside) language = line.slice(3); inside = !inside; return; }
        if (inside && language === '') blocks.push(line);
    });
    const rows = lines.slice(start, end).filter((l) => l.startsWith('| ') && !l.startsWith('|---'));
    const cells = rows.flatMap((r) => r.slice(1, -1).split('|').map((c) => c.trim())).filter((c) => c && !/^(#|Etykieta|Tytuł|Tekst|Liczba|Źródło|Ikona|Co|Kwota|Wartość|Link|Plik|Okładka|Podpis|Numer|Typ|Sytuacja|Uwagi|Wymagane|tak|nie)\b/.test(c));
    const clean = (s) => renamed(norm(s.replace(/^(- |\d\. )/, '').replace(/\*\*/g, '').replace(/^(Nadtytuł|Znaczek): /, '')));
    const landing = norm(visible(html['/']) + ' ' + visible(html['/rejestracja']));
    const script = readFileSync('resources/js/app.js', 'utf8');
    const old = new Set([...superseded].map(clean));
    const fresh = replacements.map((l) => clean(l.replace(/^\[(.+)\]$/, '$1'))).filter((t) => t && !t.startsWith('okładka filmu') && !removed08.some((line) => t === clean(line)));
    const notApplied = fresh.filter((t) => !landing.includes(t) && !script.includes(t));
    report(`teksty z poprawek 1:1 (${fresh.length})`, notApplied.length === 0, notApplied.join(' | '));
    const lost = [...blocks.map(clean), ...cells.filter((c) => !c.includes('`') && !c.startsWith('http') && !c.startsWith('/') && c.length > 12).map(clean)]
        .filter((text) => text && !old.has(text) && !landing.includes(text) && !script.includes(text));
    // Etykiety w odwrotnych apostrofach: przyciski, zgody, pola, komunikaty.
    const ticks = lines.slice(start, end).flatMap((l) => [...l.matchAll(/`([^`]+)`/g)].map((m) => m[1]))
        .filter((t) => /^[\p{Lu}\p{Ll}+]/u.test(t) && /[\s\p{L}]{3}/u.test(t) && !/[=_]|^(h\d|hc-|hcds|http|tel:|mailto|button|text|email|password|select|url|tel|details|summary|aria|role|name|type|for|id|sr-only|https|POST|HCDS_|KROK|Esc|position|env|bottom|top|IntersectionObserver|localStorage|scroll-snap|disabled|circle-alert|.+\.mp4|autocomplete)/.test(t));
    const technical = /^(object-|linear-gradient|rgba|width$|height$|alt$|prefers-|clipboard-list|wallet|shopping-bag|scale|message-circle|graduation-cap|file-text|monitor|W przygotowaniu\.$|Akademia HCDS · kurs · w przygotowaniu|ASSETY|FAQPage)/;
    const lostTicks = [...new Set(ticks)].filter((t) => !technical.test(t) && !old.has(clean(t)) && !landing.includes(renamed(norm(t))) && !script.includes(t));
    report(`etykiety z wytycznych 1:1 (${new Set(ticks).size})`, lostTicks.length === 0, lostTicks.join(' | '));
    // Etykiety techniczne z tabel opisu oraz zdanie, które wytyczne każą zastąpić znaczkiem.
    const notCopy = ['Nurivo Diet: zaawansowane narzędzie do wspierania decyzji dietetyka i zarządzania danymi klinicznymi. W przygotowaniu.', 'Przyciemnienie', 'Karta z cytatem', 'Pasek dowodów', 'Opis (mały tekst)', 'puste pole wymagane', 'błędny e-mail', 'za krótkie hasło', 'niezaznaczona zgoda wymagana', 'sukces: nagłówek', 'sukces: tekst', 'kadr z nagrania'];
    const real = lost.filter((t) => !notCopy.includes(t) && !/^(po lewej, szerokość|prawy dolny róg, 32 px)/.test(t));
    report(`teksty z wytycznych 1:1 (${blocks.length} wierszy, ${cells.length} komórek)`, real.length === 0, real.join(' | '));
    const source = readFileSync('resources/content/regulamin.md', 'utf8').replace(/<!--[\s\S]*?-->/, '');
    const legal = norm(visible(html['/regulamin']));
    const legalLost = source.split('\n').map((l) => norm(l.replace(/^#+ /, '').replace(/^\s*(\d+\.|[a-z]\.|-) /, '').replace(/\*\*/g, ''))).filter((l) => l && !l.startsWith('|') && !legal.includes(l));
    report('regulamin 1:1', legalLost.length === 0, legalLost.slice(0, 5).join(' | '));
} else {
    report('teksty z wytycznych 1:1', false, `brak pliku ${guide}`);
}

// 3. Liczby elementów
const main = html['/'].split('<main')[1].split('</main>')[0];
const count = (source, pattern) => (source.match(pattern) ?? []).length;
const counts = [
    ['<h1>', count(html['/'], /<h1[\s>]/g), 1], ['<h2> w main', count(main, /<h2[\s>]/g), 11], ['.hc-level', count(main, /class="hc-level"/g), 4],
    ['<details>', count(main, /<details/g), 11], ['.hc-opinion', count(main, /class="hc-opinion"/g), 13], ['kafle wideo', count(main, /class="hc-video"/g), 6],
    ['karty w sekcji 2', count(main.split('id="znasz-to"')[1].split('id="program"')[0], /class="hc-card"/g), 6],
];
// Plik 06, kontrola, punkt 3.
const faq = JSON.parse(html['/'].match(/<script type="application\/ld\+json">([\s\S]*?)<\/script>/g).map((m) => m.replace(/<\/?script[^>]*>/g, '')).find((j) => j.includes('FAQPage')) ?? '{}');
const faqPage = (faq['@graph'] ?? [faq]).find((n) => n['@type'] === 'FAQPage');
counts.push(['pozycje FAQPage', faqPage?.mainEntity?.length ?? 0, 11]);
const akademia = main.split('id="akademia"')[1].split('id="opinie"')[0];
counts.push(['.hc-card.hc-soon w #akademia', count(akademia, /class="hc-card hc-soon"/g), 3]);
counts.forEach(([name, actual, expected]) => report(`liczba: ${name}`, actual === expected, `${actual}/${expected}`));
const railTitles = [...main.split('hc-rail-track')[1].split('hc-program-line')[0].matchAll(/<h3 class="hc-h3">([^<]+)<\/h3>/g)].map((m) => m[1]);
report('karty programu w kolejności', railTitles.join(' | ') === 'Zawsze masz kogo zapytać | Pytasz o przypadek. Odpowiada nasze doświadczenie. | Rekomendacja z uzasadnieniem', railTitles.join(' | '));
const academyCard = norm(visible(akademia.split('hc-soon-col')[0]));
report('karta Akademii bez Premium i doszkolenia', !/Premium|Doszkolenie online/.test(academyCard));

// 4. Linki do profili
const profiles = ['https://wszuie.pl/uczelnia/wladze-uczelni/', 'https://www.ur.edu.pl/pl/pracownik/strony-pracownicze/maria-czernicka', 'https://ciapczynska.dobrydietetyk.pl/', 'https://przanowska.dobrydietetyk.pl/', 'https://oskroba.dobrydietetyk.pl/', 'https://baranowska.dobrydietetyk.pl/', 'https://kapinos.dobrydietetyk.pl/', 'https://rossudowska.dobrydietetyk.pl/', 'https://kucharski.dobrydietetyk.pl/', 'https://www.znanylekarz.pl/anna-olszewska-11/dietetyk/gliwice', 'https://limanowska-fitdietetyk.pl/', 'https://zdunczyk.dobrydietetyk.pl/', 'https://mcentrumfizjoterapia.pl/'];
const badProfiles = profiles.filter((url) => count(html['/'], new RegExp(`href="${url.replace(/[.*+?^${}()|[\]\\/]/g, '\\$&')}" target="_blank" rel="noopener"`, 'g')) !== 1);
report('13 linków do profili', badProfiles.length === 0, badProfiles.join(', '));

// 5. Pozostałe linki
const anchors = ['naglowek', 'hero', 'znasz-to', 'program', 'przewodnik', 'jak-zaczac', 'warunki', 'punkty', 'akademia', 'opinie', 'dla-kogo', 'pytania', 'rejestracja', 'stopka'];
const noAnchor = anchors.filter((id) => !html['/'].includes(`id="${id}"`));
report('kotwice', noAnchor.length === 0, noAnchor.join(', '));
const hrefs = [...new Set(Object.values(html).flatMap((h) => [...h.matchAll(/href="([^"]+)"/g)].map((m) => m[1].replace(/&amp;/g, '&'))))];
const partner = hrefs.filter((h) => /ppbhc\.com|nurivo\.pl|pro-noo-biotics\.com/.test(h) && !h.startsWith('mailto:') && !h.startsWith(site));
const noUtm = partner.filter((h) => !h.includes('utm_source=premiumclub') || !h.includes('utm_campaign=pkvertex'));
report(`UTM (${partner.length} linków)`, noUtm.length === 0, noUtm.join(', '));
const internal = hrefs.filter((h) => h.startsWith('/') && !h.startsWith('//') && !/\.(css|js|svg|png|woff2|jpg)$/.test(h) && !h.startsWith('/build')).map((h) => h.split('#')[0] || '/');
const broken = [];
for (const path of new Set(internal)) {
    if (['/panel', '/polityka-prywatnosci'].includes(path)) continue;
    const { status } = await fetch(base + path);
    if (status !== 200) broken.push(`${path} ${status}`);
}
report('linki wewnętrzne 200', broken.length === 0, broken.join(', '));
const external = [...html['/'].matchAll(/<a\s[^>]*href="(https?:[^"]+)"[^>]*>/g)].filter((m) => !m[0].includes('target="_blank" rel="noopener"'));
report('zewnętrzne w nowej karcie', external.length === 0, external.map((m) => m[1]).join(', '));
report('noindex w wersji roboczej', pages.every((p) => html[p].includes('content="noindex, nofollow"')));

const failed = results.filter((r) => !r.ok);
results.forEach((r) => console.log(`${r.ok ? 'OK  ' : 'BLAD'} ${r.name}${r.detail ? `: ${r.detail}` : ''}`));
console.log(`\n${results.length - failed.length}/${results.length} OK`);
process.exit(failed.length ? 1 : 0);
