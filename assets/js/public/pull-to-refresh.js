function initPullToRefresh() {
    const hasCoarsePointer = window.matchMedia('(pointer: coarse)').matches || (navigator.maxTouchPoints || 0) > 0;
    if (!hasCoarsePointer || window.self !== window.top) {
        return;
    }

    const params = new URLSearchParams(window.location.search);
    if (params.get('embedded') === 'true') {
        return;
    }

    const indicator = document.getElementById('pullRefreshIndicator');
    const pageRoot = document.getElementById('pageRoot');
    const label = indicator?.querySelector('.pull-refresh-indicator__label');
    if (!indicator || !pageRoot || !label) {
        return;
    }

    const threshold = 88;
    const maxPull = 132;
    const resistance = 0.58;
    const surfaceRatio = 0.42;
    let tracking = false;
    let startY = 0;
    let ready = false;
    let loading = false;

    const getScrollTop = () => Math.max(
        window.scrollY || 0,
        document.documentElement.scrollTop || 0,
        document.body.scrollTop || 0
    );

    const hasBlockingOverlay = () => document.querySelector('.lightbox.active, .iframe-modal.active, #legal-modal.active') !== null;

    const resetVisualState = () => {
        ready = false;
        indicator.classList.remove('is-visible', 'is-ready');
        if (!loading) {
            indicator.classList.remove('is-loading');
            label.textContent = 'Zum Neuladen ziehen';
        }
        indicator.style.setProperty('--pull-refresh-offset', '0px');
        pageRoot.style.setProperty('--pull-refresh-surface-offset', '0px');
    };

    const updateVisualState = (deltaY) => {
        const pulled = Math.min(maxPull, Math.max(0, deltaY * resistance));
        ready = pulled >= threshold;
        indicator.classList.add('is-visible');
        indicator.classList.toggle('is-ready', ready);
        indicator.style.setProperty('--pull-refresh-offset', `${pulled}px`);
        pageRoot.style.setProperty('--pull-refresh-surface-offset', `${Math.round(pulled * surfaceRatio)}px`);
        label.textContent = ready ? 'Loslassen zum Neuladen' : 'Zum Neuladen ziehen';
        return pulled;
    };

    const finishGesture = () => {
        if (!tracking) {
            return;
        }

        tracking = false;

        if (!ready || loading) {
            resetVisualState();
            return;
        }

        loading = true;
        indicator.classList.add('is-visible', 'is-loading');
        indicator.classList.remove('is-ready');
        indicator.style.setProperty('--pull-refresh-offset', '72px');
        pageRoot.style.setProperty('--pull-refresh-surface-offset', '24px');
        label.textContent = 'Lädt neu...';

        window.setTimeout(() => {
            window.location.reload();
        }, 120);
    };

    document.addEventListener('touchstart', (event) => {
        if (loading || hasBlockingOverlay()) {
            return;
        }

        if (event.touches.length !== 1 || getScrollTop() > 0) {
            return;
        }

        const target = event.target;
        if (target instanceof Element && target.closest('input, textarea, select, button, [contenteditable="true"]')) {
            return;
        }

        startY = event.touches[0].clientY;
        tracking = startY <= Math.max(120, window.innerHeight * 0.18);
        ready = false;

        if (tracking) {
            label.textContent = 'Zum Neuladen ziehen';
        }
    }, { passive: true });

    document.addEventListener('touchmove', (event) => {
        if (!tracking || loading) {
            return;
        }

        if (event.touches.length !== 1 || getScrollTop() > 0) {
            tracking = false;
            resetVisualState();
            return;
        }

        const deltaY = event.touches[0].clientY - startY;
        if (deltaY <= 0) {
            resetVisualState();
            return;
        }

        const pulled = updateVisualState(deltaY);
        if (pulled > 2) {
            event.preventDefault();
        }
    }, { passive: false });

    document.addEventListener('touchend', finishGesture, { passive: true });
    document.addEventListener('touchcancel', () => {
        tracking = false;
        if (!loading) {
            resetVisualState();
        }
    }, { passive: true });
}
