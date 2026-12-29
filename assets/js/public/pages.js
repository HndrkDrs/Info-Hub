// ===== UNTERSEITEN =====
// Zeigt genau eine .site-page an, gesteuert ueber die Adresse "#/slug". Markup: backend/core/SiteLayout.php
(function() {
    const pages = Array.from(document.querySelectorAll('.site-page'));
    if (pages.length === 0) return;

    const root = document.documentElement;
    const nav = document.querySelector('.site-nav');
    const siteTitle = document.title;
    const home = pages.find((page) => page.dataset.pageId === '');
    const byId = new Map(pages.map((page) => [page.dataset.pageId, page]));
    let current = home;
    let scrollTimer = null;

    // Der Browser wuerde die Scrollposition wiederherstellen, bevor die richtige Seite sichtbar ist
    history.scrollRestoration = 'manual';

    // === Zeitsteuerung ===

    function isScheduledNow(page) {
        const now = new Date();
        const { pageShowFrom, pageShowUntil } = page.dataset;
        return (!pageShowFrom || now >= new Date(pageShowFrom)) && (!pageShowUntil || now <= new Date(pageShowUntil));
    }

    function isAvailable(page) {
        for (let candidate = page; candidate; candidate = byId.get(candidate.dataset.pageParent)) {
            if (!isScheduledNow(candidate)) return false;
            if (!candidate.dataset.pageParent) return true;
        }
        return true;
    }

    function updateAvailability() {
        pages.forEach((page) => {
            page.hidden = !isAvailable(page);
        });
        document.querySelectorAll('[data-nav-page]').forEach((item) => {
            item.hidden = byId.get(item.dataset.navPage)?.hidden === true;
        });
        // Links in Kacheln, deren Ziel gerade nicht sichtbar ist. Eigene Klasse statt style.display,
        // das gehoert der Zeitsteuerung der Kacheln (scheduled-visibility.js)
        document.querySelectorAll('.tile a[href^="#/"]').forEach((link) => {
            const target = pages.find((page) => page.dataset.pageSlug === link.getAttribute('href').slice(2));
            const unavailable = target?.hidden === true;
            (link.closest('.tile-pagelink') || link).classList.toggle('is-target-unavailable', unavailable);
            link.tabIndex = unavailable ? -1 : 0;
        });
    }

    // === Adresse ===

    function pageFromLocation() {
        const slug = location.hash.startsWith('#/') ? location.hash.slice(2).replace(/\/+$/, '') : '';
        const page = pages.find((candidate) => candidate.dataset.pageSlug === slug);
        return page && !page.hidden ? page : home;
    }

    function urlWithHash(hash) {
        // Ueber die volle Adresse: Ein <base>-Element (Backup-Vorschau) wuerde "#/..." umlenken
        const url = new URL(location.href);
        url.hash = hash;
        return url.href;
    }

    function rememberScroll() {
        clearTimeout(scrollTimer);
        history.replaceState({ ...history.state, scrollY: window.scrollY }, '');
    }

    // === Anzeige ===

    function show(page, { scrollY = 0, focus = false } = {}) {
        const changed = page !== current;
        current = page;

        pages.forEach((candidate) => candidate.classList.toggle('is-active', candidate === page));
        root.classList.toggle('is-subpage', page !== home);
        document.title = page === home ? siteTitle : page.dataset.pageTitle + ' – ' + siteTitle;
        document.querySelectorAll('.site-nav__item').forEach((item) => {
            const link = item.querySelector('.site-nav__link');
            if (item.dataset.navPage === page.dataset.pageId) {
                link.setAttribute('aria-current', 'page');
            } else {
                link.removeAttribute('aria-current');
            }
        });

        closeMenu();
        if (changed) {
            closeLightbox();
            closeIframeModal();
            document.dispatchEvent(new CustomEvent('infohub:pagechange', { detail: { page } }));
            // Parallax misst in ausgeblendeten Seiten die Hoehe 0
            window.dispatchEvent(new Event('resize'));
        }
        window.scrollTo({ top: scrollY, behavior: 'instant' });
        if (focus) {
            (page.querySelector('.site-page__title') || page).focus({ preventScroll: true });
        }
    }

    function syncWithLocation() {
        const page = pageFromLocation();
        if (page !== current) {
            show(page, { scrollY: history.state?.scrollY || 0, focus: true });
        }
    }

    // === Menue ===

    function closeSubmenus(except) {
        document.querySelectorAll('.site-nav__expand[aria-expanded="true"]').forEach((button) => {
            if (!except || !button.parentElement.contains(except)) {
                button.setAttribute('aria-expanded', 'false');
            }
        });
    }

    function closeMenu() {
        closeSubmenus();
        nav?.classList.remove('is-open');
        nav?.querySelector('.site-nav__toggle')?.setAttribute('aria-expanded', 'false');
    }

    document.addEventListener('click', (event) => {
        const toggle = event.target.closest('.site-nav__toggle');
        if (toggle) {
            const open = nav.classList.toggle('is-open');
            toggle.setAttribute('aria-expanded', String(open));
            return;
        }

        const expand = event.target.closest('.site-nav__expand');
        if (expand) {
            const open = expand.getAttribute('aria-expanded') === 'true';
            closeSubmenus(expand);
            expand.setAttribute('aria-expanded', String(!open));
            return;
        }

        const link = event.target.closest('a[href^="#/"]');
        if (!link) {
            if (!event.target.closest('.site-nav')) closeMenu();
            return;
        }
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;

        event.preventDefault();
        rememberScroll();
        const url = urlWithHash(link.getAttribute('href'));
        if (url !== location.href) {
            history.pushState({}, '', url);
        }
        show(pageFromLocation(), { focus: true });
    });

    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        const expanded = event.target.closest?.('.site-nav__item')?.querySelector(':scope > .site-nav__expand[aria-expanded="true"]')
            || event.target.closest?.('.site-nav__sub')?.previousElementSibling;
        if (expanded) {
            closeSubmenus(expanded);
            expanded.setAttribute('aria-expanded', 'false');
            expanded.focus();
        } else if (nav?.classList.contains('is-open')) {
            closeMenu();
            nav.querySelector('.site-nav__toggle').focus();
        }
    });

    // === Start ===

    window.addEventListener('popstate', syncWithLocation);
    window.addEventListener('hashchange', syncWithLocation);
    window.addEventListener('scroll', () => {
        clearTimeout(scrollTimer);
        scrollTimer = setTimeout(rememberScroll, 200);
    }, { passive: true });

    updateAvailability();
    const initialScroll = history.state?.scrollY || 0;
    show(pageFromLocation(), { scrollY: initialScroll });
    // Bilder ohne feste Hoehe verschieben die Seite noch bis zum load-Ereignis
    window.addEventListener('load', () => {
        if (initialScroll > 0) window.scrollTo({ top: initialScroll, behavior: 'instant' });
    }, { once: true });

    setInterval(() => {
        updateAvailability();
        if (current.hidden) {
            history.replaceState({}, '', urlWithHash('#/'));
            show(home, { focus: true });
        }
    }, 60000);
})();
