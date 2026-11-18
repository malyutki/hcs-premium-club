// Klasa powstaje tutaj, a nie w HTML: gdy skrypt się nie załaduje, treść zostaje widoczna.
document.documentElement.classList.add('js');

const once = (selector, callback) => document.querySelectorAll(selector).forEach(callback);

// Źródło wejścia z reklamy: parametry UTM z adresu trzymamy przez całą wizytę (karta przeglądarki)
// i wysyłamy razem z rejestracją i zapisem na listę oczekujących. Nowe parametry w adresie zastępują stare.
const UTM_KEY = 'hcds-utm';
const UTM_FIELDS = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content'];
const entryParams = new URLSearchParams(window.location.search);
const entryUtm = Object.fromEntries(UTM_FIELDS.filter((key) => entryParams.get(key)).map((key) => [key, entryParams.get(key).slice(0, 200)]));
const storedUtm = () => {
    try {
        return JSON.parse(sessionStorage.getItem(UTM_KEY) ?? '{}');
    } catch {
        return {};
    }
};
try {
    if (Object.keys(entryUtm).length) sessionStorage.setItem(UTM_KEY, JSON.stringify(entryUtm));
} catch {
    // Przeglądarka bez sessionStorage: parametry zostają tylko w tym widoku.
}
const visitUtm = () => (Object.keys(entryUtm).length ? entryUtm : storedUtm());

// Nagłówek: linia po przewinięciu.
const header = document.querySelector('[data-header]');
const updateHeader = () => header?.classList.toggle('is-stuck', window.scrollY > 4);
window.addEventListener('scroll', updateHeader, { passive: true });
updateHeader();

// Dolny pasek na telefonie: znika przy formularzu, kartach poziomów i otwartym menu.
const bar = document.querySelector('[data-bar]');
const covering = new Set();
let menuOpen = false;
const consent = document.querySelector('[data-consent]');
const updateBar = () => {
    const hidden = menuOpen || covering.size > 0;
    bar?.classList.toggle('is-hidden', hidden);
    consent?.classList.toggle('on-empty-bar', hidden);
};
const barObserver = new IntersectionObserver((entries) => {
    entries.forEach(({ target, isIntersecting }) => (isIntersecting ? covering.add(target) : covering.delete(target)));
    updateBar();
});
once('[data-bar-hide]', (element) => barObserver.observe(element));

// Menu na telefonie.
const toggle = document.querySelector('[data-menu-toggle]');
const menu = document.querySelector('[data-menu]');
const setMenu = (open) => {
    menuOpen = open;
    menu.hidden = !open;
    toggle.setAttribute('aria-expanded', String(open));
    toggle.querySelector('[data-menu-open]').hidden = open;
    toggle.querySelector('[data-menu-close]').hidden = !open;
    updateBar();
};
toggle?.addEventListener('click', () => setMenu(!menuOpen));
window.matchMedia('(min-width: 900px)').addEventListener('change', ({ matches }) => {
    if (matches && menuOpen) setMenu(false);
});
menu?.addEventListener('click', (event) => {
    if (event.target.closest('a')) setMenu(false);
});
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && menuOpen) {
        setMenu(false);
        toggle.focus();
    }
});

// Pojawianie się przy przewijaniu, raz; elementy w grupie startują kolejno.
once('[data-reveal-group]', (group) => {
    const step = Number(group.dataset.revealStep);
    [...group.querySelectorAll('[data-reveal]')].forEach((element, index) => element.style.setProperty('--hc-delay', `${step ? index * step : (index % 3) * 70}ms`));
});
const revealObserver = new IntersectionObserver((entries, observer) => {
    entries.filter(({ isIntersecting }) => isIntersecting).forEach(({ target }) => {
        target.classList.add('is-in');
        observer.unobserve(target);
        // Po wejściu oddajemy transform stanom najechania.
        window.setTimeout(() => {
            target.removeAttribute('data-reveal');
            target.classList.remove('is-in');
        }, 1200);
    });
}, { rootMargin: '0px 0px -6% 0px' });
once('[data-reveal]', (element) => revealObserver.observe(element));

// Linie, okładki i zdjęcia: stan końcowy włącza się raz, gdy element wejdzie na ekran.
const drawObserver = new IntersectionObserver((entries, observer) => {
    entries.filter(({ isIntersecting }) => isIntersecting).forEach(({ target }) => {
        target.classList.add('is-drawn');
        observer.unobserve(target);
    });
}, { rootMargin: '0px 0px -18% 0px' });
once('[data-draw]', (element) => drawObserver.observe(element));

// „Jeśli rozpoznajesz choć dwie”: kartę da się zaznaczyć. Bez skryptu przełącznika nie ma, karty są zwykłym tekstem.
const gapLine = document.querySelector('[data-gap-line]');
const pickCards = [...document.querySelectorAll('[data-pick]')];
const updatePicks = () => gapLine?.classList.toggle('is-lit', pickCards.filter((card) => card.classList.contains('is-picked')).length >= 2);
pickCards.forEach((card) => {
    const tick = document.createElement('button');
    tick.type = 'button';
    tick.className = 'hc-tick';
    tick.setAttribute('aria-pressed', 'false');
    tick.setAttribute('aria-label', card.querySelector('h3').textContent);
    tick.innerHTML = '<span><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span>';
    card.append(tick);
    card.classList.add('is-pickable');
    const flip = () => {
        const picked = card.classList.toggle('is-picked');
        tick.setAttribute('aria-pressed', String(picked));
        updatePicks();
    };
    // Klik w dowolnym miejscu karty, ale zaznaczanie tekstu myszą niczego nie przełącza.
    tick.addEventListener('click', (event) => {
        event.stopPropagation();
        flip();
    });
    card.addEventListener('click', (event) => {
        const selection = window.getSelection();
        const selectedHere = !selection.isCollapsed && card.contains(selection.anchorNode);
        if (event.detail < 2 && !selectedHere) flip();
    });
});

// Hero żyje do czasu filmu z etapu 4: trzy ujęcia z przenikaniem i twarze w zdaniu. Pauza zatrzymuje oba ruchy.
const heroMedia = document.querySelector('[data-hero-media]');
const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches || navigator.connection?.saveData === true;
if (heroMedia && !calm) {
    const hero = heroMedia.closest('.hc-hero');
    const set = (name, widths) => widths.map((width) => `/img/${name}-${width}.webp ${width}w`).join(', ');
    const shots = [heroMedia.querySelector('img')];
    const drifts = [
        [{ transform: 'scale(1.1)' }, { transform: 'scale(1)' }],
        [{ transform: 'scale(1) translateX(1.5%)' }, { transform: 'scale(1.1) translateX(-1.5%)' }],
        [{ transform: 'scale(1.12)' }, { transform: 'scale(1.02)' }],
    ];
    let active = 0;
    let drift = shots[0].animate(drifts[0], { duration: 9000, easing: 'linear', fill: 'forwards' });
    let userPaused = false;
    let onScreen = true;
    let calmNow = false;
    const running = () => !userPaused && !calmNow && onScreen && !document.hidden;
    window.matchMedia('(prefers-reduced-motion: reduce)').addEventListener('change', ({ matches }) => {
        calmNow = matches;
        if (matches) drift.pause();
    });

    const nextShot = () => {
        if (!running() || shots.length < 2) return;
        const previous = shots[active];
        active = (active + 1) % shots.length;
        const shot = shots[active];
        heroMedia.append(shot.closest('picture') ?? shot);
        shot.classList.add('hc-shot');
        shot.getAnimations().forEach((animation) => animation.cancel());
        drift = shot.animate(drifts[active], { duration: 9000, easing: 'linear', fill: 'forwards' });
        shot.animate([{ opacity: 0 }, { opacity: 1 }], { duration: 1600, easing: 'ease' });
        window.setTimeout(() => previous.getAnimations().forEach((animation) => animation.cancel()), 1700);
    };

    const slot = document.querySelector('[data-faces]');
    const faces = ['przanowska', 'kapinos', 'kucharski', 'rossudowska', 'bresinska-krawiec', 'zdunczyk', 'czernicka', 'piekarski', 'olszewska', 'oskroba-bunko', 'limanowska', 'ciapczynska'];
    const slotImages = [...(slot?.querySelectorAll('img') ?? [])];
    let slotIndex = 0;
    const nextFace = () => {
        if (!running() || !slotImages.length) return;
        const shown = slotImages.map((image) => image.getAttribute('src'));
        const free = faces.map((face) => `/img/hcds-portret-${face}-128.jpg`).filter((src) => !shown.includes(src));
        const src = free[Math.floor(Math.random() * free.length)];
        const image = slotImages[slotIndex];
        slotIndex = (slotIndex + 1) % slotImages.length;
        const loader = new Image();
        loader.onload = () => {
            image.classList.add('is-out');
            window.setTimeout(() => {
                image.src = src;
                image.classList.remove('is-out');
            }, 260);
        };
        loader.src = src;
    };

    const pause = document.createElement('button');
    pause.type = 'button';
    pause.className = 'hc-pause';
    pause.setAttribute('aria-label', 'Zatrzymaj film');
    const pauseIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="6" y="4" width="4" height="16" rx="1"/><rect x="14" y="4" width="4" height="16" rx="1"/></svg>';
    const playIcon = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4.5v15l13-7.5z"/></svg>';
    pause.innerHTML = pauseIcon;
    pause.addEventListener('click', () => {
        userPaused = !userPaused;
        pause.setAttribute('aria-label', userPaused ? 'Odtwórz film' : 'Zatrzymaj film');
        pause.innerHTML = userPaused ? playIcon : pauseIcon;
        if (userPaused) drift.pause();
        else if (drift.playState !== 'finished') drift.play();
    });
    hero.append(pause);

    new IntersectionObserver(([entry]) => {
        onScreen = entry.isIntersecting;
    }).observe(hero);

    // Kolejne ujęcia ładują się dopiero po wczytaniu strony: pierwsze zdjęcie zostaje najszybszym elementem.
    const loadShots = () => {
        [['hcds-h04-przewodnik', [960, 1280], '60% 22%'], ['hcds-h08-akademia', [960, 1200], '30% 40%']].forEach(([name, widths, position]) => {
            const image = new Image();
            image.alt = '';
            image.sizes = '(max-width: 640px) 100vw, 62vw';
            image.srcset = set(name, widths);
            image.style.objectPosition = position;
            image.decode().then(() => shots.push(image)).catch(() => {});
        });
    };
    if (document.readyState === 'complete') window.setTimeout(loadShots, 1200);
    else window.addEventListener('load', () => window.setTimeout(loadShots, 1200), { once: true });
    window.setInterval(nextShot, 6500);
    window.setInterval(nextFace, 2200);
}

// Opinie: każda karta dostaje tyle rzędów siatki, ile ma wysokości, więc kolumny nie zostawiają dziur.
const masonry = document.querySelector('[data-masonry]');
if (masonry) {
    const layout = () => {
        const columns = window.getComputedStyle(masonry).gridTemplateColumns.split(' ').length;
        masonry.classList.toggle('is-masonry', columns > 1);
        [...masonry.children].forEach((card) => {
            card.style.gridRowEnd = columns > 1 ? `span ${Math.ceil((card.offsetHeight + 24) / 4)}` : '';
        });
    };
    new ResizeObserver(layout).observe(masonry);
    document.fonts?.ready.then(layout);
}

// Film w sekcji 4 (plik z naszego serwera) i kafle opinii (YouTube, tak jak w PK Vertex).
// Nic nie ładuje się przed kliknięciem. Start jednego nagrania zatrzymuje albo usuwa pozostałe.
const row = document.querySelector('[data-video-row]');
let activeYoutube = null;
const stopYoutube = (restoreFocus = false) => {
    if (!activeYoutube) return;
    const { frame, play, stop } = activeYoutube;
    frame.remove();
    play.hidden = false;
    stop.hidden = true;
    activeYoutube = null;
    if (restoreFocus) play.focus({ preventScroll: true });
};
const pauseFiles = (except) => document.querySelectorAll('video').forEach((other) => other !== except && other.pause());

once('[data-video]', (tile) => {
    const play = tile.querySelector('.play');
    play.addEventListener('click', () => {
        const source = tile.dataset.src;
        if (!source) return;
        const video = document.createElement('video');
        video.controls = true;
        video.playsInline = true;
        video.preload = 'none';
        video.src = source;
        video.addEventListener('play', () => {
            pauseFiles(video);
            stopYoutube();
        });
        tile.append(video);
        play.remove();
        video.focus();
        video.play();
    });
});

once('[data-youtube]', (tile) => {
    const play = tile.querySelector('[data-youtube-play]');
    const stop = tile.querySelector('[data-youtube-stop]');
    play.addEventListener('click', (event) => {
        // Klik z klawiszem (nowa karta) zostawiamy przeglądarce.
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        stopYoutube();
        pauseFiles();
        const frame = document.createElement('iframe');
        frame.src = `https://www.youtube-nocookie.com/embed/${tile.dataset.youtube}?autoplay=1&rel=0&playsinline=1`;
        frame.title = tile.dataset.youtubeTitle;
        frame.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
        frame.allowFullscreen = true;
        frame.referrerPolicy = 'strict-origin';
        play.hidden = true;
        stop.hidden = false;
        tile.append(frame);
        activeYoutube = { frame, play, stop };
        frame.focus({ preventScroll: true });
    });
    stop.addEventListener('click', () => stopYoutube(true));
});
const scrollRow = (direction) => {
    const tile = row.querySelector('[data-video]');
    const calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    row.scrollBy({ left: direction * (tile.offsetWidth + 24), behavior: calm ? 'auto' : 'smooth' });
};
document.querySelector('[data-video-prev]')?.addEventListener('click', () => scrollRow(-1));
document.querySelector('[data-video-next]')?.addEventListener('click', () => scrollRow(1));

// Formularze. Hasło nie trafia do localStorage ani do logów.
const MESSAGES = {
    required: 'Uzupełnij to pole.',
    email: 'Wpisz poprawny adres e-mail.',
    password: 'Hasło ma mieć co najmniej 8 znaków.',
    password_max: 'Hasło może mieć najwyżej 72 znaki (bez polskich znaków).',
    select: 'Wybierz zawód z listy.',
    url: 'Wklej pełny adres profilu, np. https://instagram.com/twojprofil.',
    consent: 'Zaznacz to pole, żeby założyć konto.',
    server: 'Nie udało się założyć konta. Spróbuj jeszcze raz albo zadzwoń: +48 531 198 828.',
    serverList: 'Nie udało się zapisać. Spróbuj jeszcze raz albo zadzwoń: +48 531 198 828.',
    limit: 'Za dużo prób. Odczekaj chwilę i spróbuj ponownie.',
};
// Kody błędów pól z serwera (odpowiedź 422: {"errors": {"pole": "kod"}}).
const FIELD_CODES = ['required', 'email', 'password', 'password_max', 'select', 'url', 'consent'];
const ALERT_ICON = '<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/></svg>';

const isUrl = (value) => {
    try {
        const { protocol, hostname } = new URL(value);
        return ['http:', 'https:'].includes(protocol) && hostname.includes('.');
    } catch {
        return false;
    }
};

const problem = (input) => {
    const value = input.value.trim();
    if (input.type === 'checkbox') return input.required && !input.checked ? MESSAGES.consent : '';
    if (input.tagName === 'SELECT') return input.required && !value ? MESSAGES.select : '';
    if (input.required && !value) return MESSAGES.required;
    if (!value) return '';
    if (input.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(value)) return MESSAGES.email;
    if (input.name === 'haslo' && input.value.length < 8) return MESSAGES.password;
    if (input.name === 'haslo' && new TextEncoder().encode(input.value).length > 72) return MESSAGES.password_max;
    if (input.type === 'url' && !isUrl(value)) return MESSAGES.url;
    return '';
};

const showProblem = (input, message) => {
    const error = document.getElementById(`${input.id}-blad`);
    if (!error) return;
    const hint = input.getAttribute('aria-describedby')?.split(' ').filter((id) => id !== error.id) ?? [];
    if (message) {
        error.innerHTML = `${ALERT_ICON}<span></span>`;
        error.querySelector('span').textContent = message;
        error.hidden = false;
        input.setAttribute('aria-invalid', 'true');
        input.setAttribute('aria-describedby', [...hint, error.id].join(' '));
    } else {
        error.hidden = true;
        error.textContent = '';
        input.removeAttribute('aria-invalid');
        if (hint.length) input.setAttribute('aria-describedby', hint.join(' '));
        else input.removeAttribute('aria-describedby');
    }
};

const fieldsOf = (form) => [...form.querySelectorAll('input[id], select[id]')];

// Pułapka firma jedzie razem z danymi: serwer odrzuca takie zgłoszenie po cichu.
const send = async (form, endpoint) => {
    const payload = { ...Object.fromEntries(new FormData(form)), ...visitUtm() };
    const response = await fetch(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(payload),
    });
    if (response.ok) return;
    const failure = new Error('rejected');
    if (response.status === 429) failure.limit = true;
    if (response.status === 422) failure.fields = (await response.json().catch(() => null))?.errors;
    throw failure;
};

// Błędy pól z serwera przy polach, z komunikatami z v1. Zwraca false, gdy któregoś błędu nie da się pokazać przy polu.
const showServerProblems = (form, fields) => {
    if (!fields || typeof fields !== 'object') return false;
    const names = Object.keys(fields);
    const shown = fieldsOf(form).filter((input) => {
        const code = fields[input.name];
        if (!FIELD_CODES.includes(code) || !document.getElementById(`${input.id}-blad`)) return false;
        showProblem(input, MESSAGES[code]);
        return true;
    });
    shown[0]?.focus();
    return names.length > 0 && shown.length === names.length;
};

const showFormError = (element, message) => {
    element.innerHTML = `${ALERT_ICON}<span></span>`;
    element.querySelector('span').textContent = message;
    element.hidden = false;
};

const wireForm = (form, { failure, success }) => {
    let sending = false;
    form.noValidate = true;
    fieldsOf(form).forEach((input) => {
        input.addEventListener('blur', () => showProblem(input, problem(input)));
        input.addEventListener('change', () => input.getAttribute('aria-invalid') && showProblem(input, problem(input)));
    });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (sending) return;
        const formError = form.querySelector('[data-form-error]');
        formError.hidden = true;
        const invalid = fieldsOf(form).filter((input) => {
            const message = problem(input);
            showProblem(input, message);
            return message;
        });
        if (invalid.length) {
            invalid[0].focus();
            return;
        }
        const endpoint = form.dataset.endpoint;
        const submit = form.querySelector('[type="submit"]');
        // Bez atrybutu disabled: fokus zostaje na przycisku, także po błędzie serwera.
        sending = true;
        submit.setAttribute('aria-busy', 'true');
        try {
            // Pusty adres: wersja robocza bez zapisu danych.
            if (endpoint) await send(form, endpoint);
            success();
        } catch (error) {
            sending = false;
            submit.removeAttribute('aria-busy');
            if (error.fields && showServerProblems(form, error.fields)) return;
            showFormError(formError, error.limit ? MESSAGES.limit : failure);
        }
    });
};

once('[data-signup-form]', (form) => {
    const box = form.closest('[data-form-box]');
    wireForm(form, {
        failure: MESSAGES.server,
        success: () => {
            const heading = box.querySelector('h2,h3');
            const tag = heading.tagName.toLowerCase();
            box.innerHTML = `<div class="hc-form-done" role="status"><${tag} class="hc-h3" tabindex="-1">Konto założone.</${tag}><p class="hc-body">Sprawdź skrzynkę: wysłaliśmy potwierdzenie i link do Panelu Partnera.</p></div>`;
            box.querySelector(tag).focus();
        },
    });
    const toggle = form.querySelector('[data-password-toggle]');
    const password = form.elements.haslo;
    toggle.addEventListener('click', () => {
        const visible = password.type === 'password';
        password.type = visible ? 'text' : 'password';
        toggle.setAttribute('aria-label', visible ? 'Ukryj hasło' : 'Pokaż hasło');
        toggle.setAttribute('aria-pressed', String(visible));
        toggle.querySelector('[data-eye]').hidden = visible;
        toggle.querySelector('[data-eye-off]').hidden = !visible;
    });
});

once('[data-waitlist-form]', (form) => {
    const box = form.closest('[data-form-box]');
    wireForm(form, {
        failure: MESSAGES.serverList,
        success: () => {
            box.innerHTML = '<p class="hc-success" role="status" tabindex="-1">Zapisane. Napiszemy, gdy ogłosimy terminy i miasta.</p>';
            box.querySelector('p').focus();
        },
    });
});

// Baner zgód: ten sam mechanizm co na ppbhc.com. Pokazujemy go za hero, żeby nie zasłaniał pierwszego ekranu.
const CONSENT_KEY = 'hcds-consent';
const hero = document.getElementById('hero');
if (consent && !localStorage.getItem(CONSENT_KEY)) {
    if (hero) {
        const heroObserver = new IntersectionObserver(([entry], observer) => {
            if (!entry.isIntersecting) {
                consent.hidden = false;
                observer.disconnect();
            }
        });
        heroObserver.observe(hero);
    } else {
        consent.hidden = false;
    }
    consent.addEventListener('click', (event) => {
        const choice = event.target.closest('[data-consent-choice]')?.dataset.consentChoice;
        if (!choice) return;
        localStorage.setItem(CONSENT_KEY, choice);
        consent.hidden = true;
    });
}
