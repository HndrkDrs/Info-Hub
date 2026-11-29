let legalModalTrigger = null;

function getLegalModalFocusable(modal) {
    return Array.from(modal.querySelectorAll('button, [href], input, select, textarea, [tabindex]:not([tabindex="-1"])'))
        .filter((element) => !element.hasAttribute('disabled') && element.getAttribute('aria-hidden') !== 'true');
}

function trapLegalModalFocus(event, modal) {
    const focusable = getLegalModalFocusable(modal);
    if (focusable.length === 0) {
        return;
    }

    const first = focusable[0];
    const last = focusable[focusable.length - 1];

    if (event.shiftKey && document.activeElement === first) {
        last.focus();
        event.preventDefault();
        return;
    }

    if (!event.shiftKey && document.activeElement === last) {
        first.focus();
        event.preventDefault();
    }
}

function initLegalModal() {
    const modal = document.getElementById('legal-modal');
    if (!modal || modal.dataset.initialized === 'true') {
        return;
    }

    modal.dataset.initialized = 'true';
    modal.addEventListener('click', (event) => {
        const closeTrigger = event.target.closest('[data-legal-modal-close]');
        if (closeTrigger) {
            event.preventDefault();
            closeLegalModal();
            return;
        }

        if (event.target === modal) {
            closeLegalModal();
        }
    });

    document.addEventListener('click', (event) => {
        const trigger = event.target.closest('.site-footer__legal-button[data-legal-key]');
        if (!trigger) {
            return;
        }

        handleLegalRouteClick(event, trigger.dataset.legalKey || '', trigger);
    });

    document.addEventListener('keydown', (event) => {
        if (!modal.classList.contains('active')) {
            return;
        }

        if (event.key === 'Escape') {
            event.preventDefault();
            closeLegalModal();
            return;
        }

        if (event.key === 'Tab') {
            trapLegalModalFocus(event, modal);
        }
    });

    window.addEventListener('popstate', syncLegalRouteFromLocation);
}

function normalizeLegalRoutePath(pathname) {
    const normalized = String(pathname || '/').replace(/\/+$/, '') || '/';
    return normalized.toLowerCase();
}

function getLegalRouteTypeFromLocation(pathname) {
    const normalized = normalizeLegalRoutePath(pathname);
    if (normalized === '/impressum') {
        return 'imprint';
    }

    if (normalized === '/datenschutz') {
        return 'privacy';
    }

    return null;
}

function getLegalRoutePath(type) {
    return type === 'privacy' ? '/datenschutz' : '/impressum';
}

function getLegalHomePath() {
    return '/' + window.location.search + window.location.hash;
}

function getLegalRouteUrl(type) {
    return getLegalRoutePath(type) + window.location.search + window.location.hash;
}

function getLegalRouteEntry(type) {
    return document.querySelector('.site-footer__legal-button[data-legal-key="' + type + '"]');
}

function handleLegalRouteClick(event, type, trigger) {
    const entry = getLegalRouteEntry(type) || trigger;
    if (!entry) {
        return true;
    }

    if (entry.dataset.legalMode !== 'text') {
        return true;
    }

    if (event) {
        event.preventDefault();
        event.stopPropagation();
    }

    const targetUrl = getLegalRouteUrl(type);
    if (normalizeLegalRoutePath(window.location.pathname) !== getLegalRoutePath(type)) {
        window.history.pushState({}, '', targetUrl);
    }

    openLegalModal(type, trigger || entry);
    return false;
}

function syncLegalRouteFromLocation() {
    const routeType = getLegalRouteTypeFromLocation(window.location.pathname);
    const modal = document.getElementById('legal-modal');

    if (!routeType) {
        closeLegalModal({ preserveRoute: true });
        return;
    }

    const entry = getLegalRouteEntry(routeType);
    if (!entry) {
        window.history.replaceState({}, '', getLegalHomePath());
        if (modal && modal.classList.contains('active')) {
            closeLegalModal({ preserveRoute: true });
        }
        return;
    }

    if (entry.dataset.legalMode === 'link') {
        const target = entry.dataset.legalTarget || '';
        if (target) {
            window.location.assign(target);
            return;
        }

        window.history.replaceState({}, '', getLegalHomePath());
        return;
    }

    if (entry.dataset.legalMode === 'text') {
        openLegalModal(routeType, entry);
    }
}

function openLegalModal(type, trigger) {
    const modal = document.getElementById('legal-modal');
    const body = document.getElementById('legal-modal-body');
    const title = document.getElementById('legal-modal-title');
    const template = document.getElementById('legal-template-' + type);
    if (!modal || !body || !title || !template) {
        return;
    }

    legalModalTrigger = trigger || document.activeElement;
    title.textContent = template.dataset.legalTitle || (type === 'privacy' ? 'Datenschutz' : 'Impressum');
    body.innerHTML = template.innerHTML;

    modal.classList.add('active');
    modal.setAttribute('aria-hidden', 'false');
    document.body.classList.add('legal-modal-open');

    const closeButton = modal.querySelector('.legal-modal__close');
    if (closeButton) {
        closeButton.focus();
    }
}

function closeLegalModal(options) {
    const modal = document.getElementById('legal-modal');
    const body = document.getElementById('legal-modal-body');
    if (!modal || !modal.classList.contains('active')) {
        return;
    }

    modal.classList.remove('active');
    modal.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('legal-modal-open');

    if (body) {
        body.innerHTML = '';
    }

    if (!options || options.preserveRoute !== true) {
        const routeType = getLegalRouteTypeFromLocation(window.location.pathname);
        if (routeType) {
            window.history.replaceState({}, '', getLegalHomePath());
        }
    }

    if (legalModalTrigger && typeof legalModalTrigger.focus === 'function') {
        legalModalTrigger.focus();
    }

    legalModalTrigger = null;
}

(function() {
    const onReady = () => {
        initLegalModal();
        syncLegalRouteFromLocation();
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', onReady);
        return;
    }

    onReady();
})();
