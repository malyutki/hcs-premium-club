// Panel Partnera: pokaż hasło, kopiowanie kodu i sprawdzanie na żywo, czy kod dla pacjentów jest wolny.
// Bez skryptu formularze działają tak samo; serwer sprawdza kod jeszcze raz przy zapisie.
document.documentElement.classList.add('js');
// Znak dla skryptu w layout.blade.php, że panel.js działa (inaczej menu na telefonie zostaje rozwinięte).
window.hcPanelReady = true;

document.querySelectorAll('[data-password-toggle]').forEach((toggle) => {
    const input = toggle.parentElement.querySelector('input');
    toggle.addEventListener('click', () => {
        const visible = input.type === 'password';
        input.type = visible ? 'text' : 'password';
        toggle.setAttribute('aria-label', visible ? toggle.dataset.labelHide : toggle.dataset.labelShow);
        toggle.setAttribute('aria-pressed', String(visible));
        toggle.querySelector('[data-eye]').hidden = visible;
        toggle.querySelector('[data-eye-off]').hidden = !visible;
    });
});

document.querySelectorAll('[data-copy]').forEach((button) => {
    const status = button.parentElement.querySelector('[data-copy-status]');
    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(button.dataset.copy);
            if (status) status.textContent = button.dataset.copied;
        } catch {
            // Bez dostępu do schowka: zaznaczamy kod, żeby dało się go skopiować ręcznie.
            const value = button.closest('section')?.querySelector('[data-copy-value], .hc-panel-value');
            if (value) window.getSelection()?.selectAllChildren(value);
        }
    });
});

document.querySelectorAll('[data-code-check]').forEach((input) => {
    const status = document.getElementById(`${input.id}-stan`);
    const messages = JSON.parse(input.dataset.messages || '{}');
    let timer = 0;
    let controller = null;

    const show = (text, state) => {
        if (!status) return;
        status.textContent = text;
        if (state) status.dataset.state = state;
        else delete status.dataset.state;
    };

    const check = async () => {
        const code = input.value.trim().toUpperCase();
        controller?.abort();
        if (!code) {
            show('', null);
            return;
        }
        controller = new AbortController();
        show(messages.sprawdzam, null);
        try {
            const response = await fetch(`${input.dataset.url}?kod=${encodeURIComponent(code)}`, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
                signal: controller.signal,
            });
            if (response.status === 429) {
                show(messages.blad, 'bad');
                return;
            }
            const result = await response.json();
            if (result.wolny) show(messages.wolny, 'ok');
            else show(messages[result.powod] ?? messages.blad, 'bad');
        } catch (error) {
            if (error.name !== 'AbortError') show(messages.blad, 'bad');
        }
    };

    input.addEventListener('input', () => {
        // Wielkie litery od razu w polu, kursor zostaje na miejscu.
        const { selectionStart, selectionEnd } = input;
        const upper = input.value.toUpperCase();
        if (upper !== input.value) {
            input.value = upper;
            input.setSelectionRange(selectionStart, selectionEnd);
        }
        window.clearTimeout(timer);
        timer = window.setTimeout(check, 400);
    });
});

// Piątkowa Klinika: odtwarzacz youtube-nocookie dopiero po kliknięciu. Bez skryptu link otwiera nagranie w nowej karcie.
document.querySelectorAll('[data-video-src]').forEach((link) => {
    link.addEventListener('click', (event) => {
        // Klik z klawiszem (nowa karta) zostawiamy przeglądarce.
        if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        const box = link.closest('[data-player]');
        // Jedno nagranie naraz: wcześniej uruchomione wraca do przycisku.
        document.querySelectorAll('[data-player].is-playing').forEach((playing) => {
            playing.classList.remove('is-playing');
            playing.replaceChildren(...(playing.originalChildren || []));
        });
        box.originalChildren = [...box.childNodes];
        const frame = document.createElement('iframe');
        frame.src = link.dataset.videoSrc;
        frame.title = link.dataset.videoTitle;
        frame.allow = 'autoplay; encrypted-media; picture-in-picture; fullscreen';
        frame.allowFullscreen = true;
        frame.referrerPolicy = 'strict-origin';
        box.classList.add('is-playing');
        box.replaceChildren(frame);
        frame.focus({ preventScroll: true });
    });
});

// Biblioteka: filtr listy produktów w trakcie pisania. Ten sam algorytm co CatalogProduct::textMatches: każde słowo
// zapytania w nazwie albo tagach, bez polskich znaków i separatorów. Bez skryptu działa wyszukiwanie formularzem GET.
const librarySearch = document.querySelector('[data-library-search]');
if (librarySearch) {
    const items = [...document.querySelectorAll('[data-search]')];
    const count = document.querySelector('[data-library-count]');
    const empty = document.querySelector('[data-library-empty]');
    const clear = empty?.querySelector('a');
    const normalize = (text) => text.toLowerCase()
        .replace(/[ąćęłńóśźż]/g, (c) => ({ ą: 'a', ć: 'c', ę: 'e', ł: 'l', ń: 'n', ó: 'o', ś: 's', ź: 'z', ż: 'z' })[c])
        .replace(/[^a-z0-9]+/g, ' ').trim();
    const matches = (text, query) => {
        const compact = text.replaceAll(' ', '');
        return normalize(query).split(' ').filter(Boolean)
            .every((token) => text.includes(token) || compact.includes(token));
    };
    const filter = () => {
        let shown = 0;
        items.forEach((item) => {
            const match = matches(item.dataset.search, librarySearch.value);
            item.hidden = !match;
            if (match) shown += 1;
        });
        if (count) count.textContent = count.dataset.template.replace('{liczba}', String(shown));
        if (empty) empty.hidden = shown > 0;
        if (clear) clear.hidden = true;
    };
    let timer = 0;
    librarySearch.addEventListener('input', () => {
        window.clearTimeout(timer);
        timer = window.setTimeout(filter, 200);
    });
    // Enter albo "Szukaj": filtr na miejscu, bez przeładowania strony.
    document.querySelector('[data-library-form]')?.addEventListener('submit', (event) => {
        event.preventDefault();
        window.clearTimeout(timer);
        filter();
    });
}

// Formularze, które dopisują dane (korekta Biura, paczka cashback, faktura): drugie kliknięcie w trakcie wysyłki
// nie wysyła ich ponownie. Po powrocie przyciskiem Wstecz formularz znów działa.
document.querySelectorAll('form[data-submit-once]').forEach((form) => {
    form.addEventListener('submit', (event) => {
        if (form.dataset.submitting === '1') {
            event.preventDefault();
            return;
        }
        form.dataset.submitting = '1';
        form.querySelectorAll('button[type="submit"]').forEach((button) => button.setAttribute('aria-busy', 'true'));
    });
});

window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-submit-once]').forEach((form) => {
        delete form.dataset.submitting;
        form.querySelectorAll('button[aria-busy]').forEach((button) => button.removeAttribute('aria-busy'));
    });
});

// Menu Panelu na telefonie: zwinięte pod przyciskiem "Menu". Bez skryptu przycisk jest ukryty, a menu widoczne.
const menuToggle = document.querySelector('[data-menu-toggle]');
const menu = document.querySelector('[data-menu]');
if (menuToggle && menu) {
    const setOpen = (open) => {
        menuToggle.setAttribute('aria-expanded', String(open));
        menu.classList.toggle('is-open', open);
    };
    menuToggle.addEventListener('click', () => setOpen(menuToggle.getAttribute('aria-expanded') !== 'true'));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && menu.classList.contains('is-open')) {
            setOpen(false);
            menuToggle.focus();
        }
    });
}

// Cashback: suma wybranych produktów na żywo, po cenach z formularza. Saldo i ceny sprawdza jeszcze raz serwer.
const cashbackForm = document.querySelector('form[data-cashback]');
const cashbackSum = cashbackForm?.querySelector('[data-cashback-sum]');
if (cashbackForm && cashbackSum) {
    const balance = Number(cashbackForm.dataset.cashback);
    const inputs = [...cashbackForm.querySelectorAll('input[data-price]')];
    // Jak PanelFormat::money: "1 234,56 zł" ze spacją twardą.
    const money = (minor) => {
        const sign = minor < 0 ? '-' : '';
        const [whole, fraction] = (Math.abs(minor) / 100).toFixed(2).split('.');
        return `${sign}${whole.replace(/\B(?=(\d{3})+(?!\d))/g, ' ')},${fraction} zł`;
    };
    const update = () => {
        const total = inputs.reduce((sum, input) => {
            const quantity = Math.max(0, Math.floor(Number(input.value) || 0));
            return sum + quantity * Number(input.dataset.price);
        }, 0);
        const over = total > balance;
        cashbackSum.textContent = over
            ? cashbackSum.dataset.over.replace('{kwota}', money(total - balance))
            : cashbackSum.dataset.template.replace('{wybrane}', money(total)).replace('{saldo}', cashbackSum.dataset.balance);
        cashbackSum.classList.toggle('is-over', over);
    };
    inputs.forEach((input) => input.addEventListener('input', update));
    cashbackSum.hidden = false;
    update();
}
