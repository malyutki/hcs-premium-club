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
const updateBar = () => bar?.classList.toggle('is-hidden', menuOpen || covering.size > 0);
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
