(() => {
  const body = document.body;
  const main = document.querySelector('main');
  const footer = document.querySelector('[data-footer]');
  const menuButton = document.querySelector('[data-menu-button]');
  const navigation = document.querySelector('[data-nav]');
  const hero = document.querySelector('.profile-hero');
  const finalCta = document.querySelector('.final-cta');
  const mobileTestBar = document.querySelector('[data-mobile-test-bar]');
  const mobileTestLink = mobileTestBar?.querySelector('a');
  let updateMobileBar = null;

  const setPageInert = (value) => {
    if (main) main.inert = value;
    if (footer) footer.inert = value;
    if (mobileTestBar) {
      if (value) {
        mobileTestBar.classList.remove('is-visible');
        mobileTestBar.setAttribute('aria-hidden', 'true');
        mobileTestBar.inert = true;
        if (mobileTestLink) mobileTestLink.tabIndex = -1;
      } else if (updateMobileBar) {
        updateMobileBar();
      } else {
        mobileTestBar.inert = mobileTestBar.getAttribute('aria-hidden') === 'true';
      }
    }
  };

  const closeMenu = ({ returnFocus = false } = {}) => {
    if (!menuButton || !navigation) return;
    menuButton.setAttribute('aria-expanded', 'false');
    menuButton.setAttribute('aria-label', 'Otwórz menu');
    navigation.classList.remove('is-open');
    body.classList.remove('menu-open');
    setPageInert(false);
    if (returnFocus) menuButton.focus({ preventScroll: true });
  };

  if (menuButton && navigation) {
    menuButton.addEventListener('click', () => {
      const shouldOpen = menuButton.getAttribute('aria-expanded') !== 'true';
      menuButton.setAttribute('aria-expanded', String(shouldOpen));
      menuButton.setAttribute('aria-label', shouldOpen ? 'Zamknij menu' : 'Otwórz menu');
      navigation.classList.toggle('is-open', shouldOpen);
      body.classList.toggle('menu-open', shouldOpen);
      setPageInert(shouldOpen);
    });

    navigation.addEventListener('click', (event) => {
      if (event.target.closest('a')) closeMenu();
    });

    document.addEventListener('keydown', (event) => {
      const isOpen = menuButton.getAttribute('aria-expanded') === 'true';
      if (!isOpen) return;

      if (event.key === 'Escape') {
        closeMenu({ returnFocus: true });
        return;
      }

      if (event.key !== 'Tab') return;
      const focusable = [menuButton, ...navigation.querySelectorAll('a[href]')];
      const first = focusable[0];
      const last = focusable[focusable.length - 1];
      const active = document.activeElement;

      if (event.shiftKey && active === first) {
        event.preventDefault();
        last.focus({ preventScroll: true });
      } else if (!event.shiftKey && active === last) {
        event.preventDefault();
        first.focus({ preventScroll: true });
      } else if (!focusable.includes(active)) {
        event.preventDefault();
        first.focus({ preventScroll: true });
      }
    });

    const desktopQuery = window.matchMedia('(min-width: 1024px)');
    desktopQuery.addEventListener('change', (event) => {
      if (event.matches) closeMenu();
    });
  }

  const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const revealItems = document.querySelectorAll('.proof-rail, .profile-section > .container, .final-cta > .container');

  revealItems.forEach((item) => item.classList.add('reveal'));
  if (!reducedMotion && 'IntersectionObserver' in window) {
    document.documentElement.classList.add('motion-ready');
    const revealObserver = new IntersectionObserver((entries, observer) => {
      entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        entry.target.classList.add('is-visible');
        observer.unobserve(entry.target);
      });
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 });
    revealItems.forEach((item) => revealObserver.observe(item));
  } else {
    revealItems.forEach((item) => item.classList.add('is-visible'));
  }

  if (mobileTestBar && hero && finalCta && 'IntersectionObserver' in window) {
    const mobileQuery = window.matchMedia('(max-width: 767px)');
    let heroPassed = false;
    let finalVisible = false;

    mobileTestBar.hidden = false;

    updateMobileBar = () => {
      const visible = mobileQuery.matches && heroPassed && !finalVisible && !body.classList.contains('menu-open');
      mobileTestBar.classList.toggle('is-visible', visible);
      mobileTestBar.setAttribute('aria-hidden', String(!visible));
      mobileTestBar.inert = !visible;
      if (mobileTestLink) mobileTestLink.tabIndex = visible ? 0 : -1;
    };

    new IntersectionObserver(([entry]) => {
      heroPassed = !entry.isIntersecting && entry.boundingClientRect.bottom < 0;
      updateMobileBar();
    }, { threshold: 0 }).observe(hero);

    new IntersectionObserver(([entry]) => {
      finalVisible = entry.isIntersecting;
      updateMobileBar();
    }, { threshold: 0.05 }).observe(finalCta);

    mobileQuery.addEventListener('change', updateMobileBar);
    updateMobileBar();
  }

  document.querySelectorAll('[data-year]').forEach((year) => {
    year.textContent = String(new Date().getFullYear());
  });
})();
