// Klasa powstaje tutaj, a nie w HTML: gdy skrypt się nie załaduje, treść zostaje widoczna.
document.documentElement.classList.add('js');

const once = (selector, callback) => document.querySelectorAll(selector).forEach(callback);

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
    [...group.querySelectorAll('[data-reveal]')].forEach((element, index) => element.style.setProperty('--hc-delay', `${(index % 3) * 70}ms`));
});
const revealObserver = new IntersectionObserver((entries, observer) => {
    entries.filter(({ isIntersecting }) => isIntersecting).forEach(({ target }) => {
        target.classList.add('is-in');
        observer.unobserve(target);
        // Po wejściu oddajemy transform stanom najechania.
        window.setTimeout(() => {
            target.removeAttribute('data-reveal');
            target.classList.remove('is-in');
        }, 700);
    });
}, { rootMargin: '0px 0px -6% 0px' });
once('[data-reveal]', (element) => revealObserver.observe(element));

// Kafle wideo: nagranie ładuje się dopiero po kliknięciu, start jednego zatrzymuje pozostałe.
const row = document.querySelector('[data-video-row]');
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
        video.addEventListener('play', () => row.querySelectorAll('video').forEach((other) => other !== video && other.pause()));
        tile.append(video);
        play.remove();
        video.focus();
        video.play();
    });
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
    select: 'Wybierz zawód z listy.',
    url: 'Wklej pełny adres profilu, np. https://instagram.com/twojprofil.',
    consent: 'Zaznacz to pole, żeby założyć konto.',
    server: 'Nie udało się założyć konta. Spróbuj jeszcze raz albo zadzwoń: +48 531 198 828.',
    serverList: 'Nie udało się zapisać. Spróbuj jeszcze raz albo zadzwoń: +48 531 198 828.',
};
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

const send = async (form, endpoint) => {
    const payload = Object.fromEntries(new FormData(form));
    delete payload.firma;
    const response = await fetch(endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify(payload),
    });
    if (!response.ok) throw new Error('rejected');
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
        const trapped = form.elements.firma?.value;
        const endpoint = form.dataset.endpoint;
        const submit = form.querySelector('[type="submit"]');
        // Bez atrybutu disabled: fokus zostaje na przycisku, także po błędzie serwera.
        sending = true;
        submit.setAttribute('aria-busy', 'true');
        try {
            // Pułapka na boty: zgłoszenie odrzucamy po cichu. Pusty adres: wersja robocza bez zapisu danych.
            if (!trapped && endpoint) await send(form, endpoint);
            success();
        } catch {
            sending = false;
            submit.removeAttribute('aria-busy');
            showFormError(formError, failure);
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
            box.innerHTML = `<div class="hc-form-done" role="status"><${tag} class="hc-h3" tabindex="-1">Konto założone.</${tag}><p class="hc-body">Sprawdź skrzynkę: wysłaliśmy potwierdzenie i link do Klubu HCDS.</p></div>`;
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
            box.innerHTML = '<p class="hc-success" role="status" tabindex="-1">Zapisane. Napiszemy, gdy kurs ruszy.</p>';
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
