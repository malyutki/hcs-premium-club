// Panel Partnera: pokaż hasło, kopiowanie kodu i sprawdzanie na żywo, czy kod dla pacjentów jest wolny.
// Bez skryptu formularze działają tak samo; serwer sprawdza kod jeszcze raz przy zapisie.
document.documentElement.classList.add('js');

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
            const value = button.closest('section')?.querySelector('.hc-panel-value');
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
