// URL-Parameter auswerten für Embedding und Styles
function applyUrlParams() {
    const params = new URLSearchParams(window.location.search);

    // ?embedded=true - Header und Footer ausblenden
    if (params.get('embedded') === 'true') {
        const header = document.querySelector('.site-header');
        const nav = document.querySelector('.site-nav');
        const footer = document.querySelector('.site-footer');
        if (header) header.style.display = 'none';
        if (nav) nav.style.display = 'none';
        if (footer) footer.style.display = 'none';
        document.body.style.minHeight = 'auto';
    }

    // ?style=clean - Transparenter Hintergrund
    if (params.get('style')?.includes('clean')) {
        document.body.style.backgroundColor = 'transparent';
        document.documentElement.style.backgroundColor = 'transparent';
    }

    // ?style=minimalbox - Tiles mit weißem Hintergrund und dunklem Text
    if (params.get('style')?.includes('minimalbox')) {
        document.querySelectorAll('.tile').forEach(tile => {
            tile.style.backgroundColor = 'white';
            tile.style.color = '#333333';
            // ALLE Text-Elemente auf dunkel setzen
            tile.querySelectorAll('h3, h4, p, span, a, label, .tile-description, .tile-caption').forEach(el => {
                el.style.color = '#333333';
            });
        });
    }
}

const _bgColorCache = new Map();

function extractImageUrl(backgroundImageValue) {
    if (!backgroundImageValue || backgroundImageValue === 'none') {
        return null;
    }

    const match = backgroundImageValue.match(/url\(["']?(.*?)["']?\)/i);
    return match ? match[1] : null;
}

function getAverageHexColor(src) {
    if (!src) {
        return Promise.resolve(null);
    }

    if (_bgColorCache.has(src)) {
        return Promise.resolve(_bgColorCache.get(src));
    }

    return new Promise((resolve) => {
        const img = new Image();
        img.decoding = 'async';
        img.crossOrigin = 'anonymous';

        img.onload = () => {
            try {
                const canvas = document.createElement('canvas');
                canvas.width = 24;
                canvas.height = 24;
                const ctx = canvas.getContext('2d', { willReadFrequently: true });
                if (!ctx) {
                    _bgColorCache.set(src, null);
                    resolve(null);
                    return;
                }

                ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
                const { data } = ctx.getImageData(0, 0, canvas.width, canvas.height);

                let r = 0;
                let g = 0;
                let b = 0;
                let w = 0;

                for (let i = 0; i < data.length; i += 4) {
                    const alpha = data[i + 3] / 255;
                    if (alpha <= 0) continue;
                    r += data[i] * alpha;
                    g += data[i + 1] * alpha;
                    b += data[i + 2] * alpha;
                    w += alpha;
                }

                const hex = w > 0
                    ? '#' + [r / w, g / w, b / w]
                        .map((v) => Math.max(0, Math.min(255, Math.round(v))).toString(16).padStart(2, '0'))
                        .join('')
                    : null;

                _bgColorCache.set(src, hex);
                resolve(hex);
            } catch (err) {
                _bgColorCache.set(src, null);
                resolve(null);
            }
        };

        img.onerror = () => {
            _bgColorCache.set(src, null);
            resolve(null);
        };

        img.src = src;
    });
}

function initBackgroundFallbackColors() {
    const narrowMedia = document.querySelector('.page-shell__backdrop-media');
    const narrowBackdrop = document.querySelector('.page-shell__backdrop');

    if (narrowMedia && narrowBackdrop) {
        const narrowImage = extractImageUrl(getComputedStyle(narrowMedia).backgroundImage);
        if (narrowImage) {
            getAverageHexColor(narrowImage).then((hex) => {
                if (!hex) return;
                narrowBackdrop.style.setProperty('--narrow-backdrop-fallback', hex);
                narrowMedia.style.setProperty('--narrow-backdrop-fallback', hex);
            });
        }
    }

    // Bilder noch nicht geoeffneter Unterseiten erst laden, wenn die Seite angezeigt wird
    const sectionBackgrounds = Array.from(document.querySelectorAll('.page-section__background'));
    applySectionFallbackColors(sectionBackgrounds.filter((bgEl) => !bgEl.closest('.site-page:not(.is-active)')));
    document.addEventListener('infohub:pagechange', (event) => {
        applySectionFallbackColors(event.detail.page.querySelectorAll('.page-section__background'));
    });
}

function applySectionFallbackColors(sectionBackgrounds) {
    sectionBackgrounds.forEach((bgEl) => {
        const imageUrl = extractImageUrl(getComputedStyle(bgEl).backgroundImage);
        if (!imageUrl) return;

        getAverageHexColor(imageUrl).then((hex) => {
            if (!hex) return;
            const section = bgEl.closest('.page-section');
            if (section) {
                section.style.setProperty('--section-background-color', hex);
            }
        });
    });
}

function initHeaderReveal() {
    document.querySelectorAll('.header-image.has-placeholder').forEach(container => {
        const mainImage = container.querySelector('.header-image-main');
        if (!mainImage) return;

        const markLoaded = () => container.classList.add('is-loaded');

        if (mainImage.complete && mainImage.naturalWidth > 0) {
            markLoaded();
            return;
        }

        mainImage.addEventListener('load', markLoaded, { once: true });
        mainImage.addEventListener('error', markLoaded, { once: true });
    });
}

function initEntranceMotion() {
    const root = document.documentElement;

    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        root.classList.remove('page-enter');
        root.classList.add('page-ready');
        return;
    }

    requestAnimationFrame(() => {
        requestAnimationFrame(() => {
            root.classList.remove('page-enter');
            root.classList.add('page-ready');
        });
    });
}

function getParallaxViewportHeight() {
    return window.innerHeight || document.documentElement.clientHeight || 0;
}

function formatParallaxOffset(offset) {
    return String(Math.round(offset * 1000) / 1000) + 'px';
}

function initNarrowParallax() {
    const backdrop = document.querySelector('.page-shell__backdrop.has-motion');
    if (!backdrop || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    let frameRequested = false;

    const measure = () => {
        const viewportHeight = getParallaxViewportHeight();
        const motionFactor = Number.parseFloat(getComputedStyle(backdrop).getPropertyValue('--narrow-motion-factor')) || 0;
        const minHeight = viewportHeight * 1.12;
        const maxHeight = backdrop.offsetHeight + (viewportHeight * 0.12);
        const height = minHeight + ((1 - motionFactor) * Math.max(0, maxHeight - minHeight));
        const top = -(height * 0.06);

        backdrop.style.setProperty('--narrow-motion-height', String(height) + 'px');
        backdrop.style.setProperty('--narrow-motion-top', String(top) + 'px');

        if (motionFactor <= 0) {
            backdrop.style.setProperty('--narrow-parallax-offset', '0px');
        }
    };

    const update = () => {
        frameRequested = false;
        const rect = backdrop.getBoundingClientRect();
        const motionFactor = Number.parseFloat(getComputedStyle(backdrop).getPropertyValue('--narrow-motion-factor')) || 0;

        if (motionFactor <= 0) {
            backdrop.style.setProperty('--narrow-parallax-offset', '0px');
            return;
        }

        backdrop.style.setProperty('--narrow-parallax-offset', formatParallaxOffset((-rect.top) * motionFactor));
    };

    const requestUpdate = () => {
        if (frameRequested) {
            return;
        }
        frameRequested = true;
        requestAnimationFrame(update);
    };

    const refresh = () => {
        measure();
        requestUpdate();
    };

    refresh();
    window.addEventListener('scroll', requestUpdate, { passive: true });
    window.addEventListener('resize', refresh);

    if ('ResizeObserver' in window) {
        const resizeObserver = new ResizeObserver(refresh);
        resizeObserver.observe(backdrop);
    }
}

function initSectionParallax() {
    const sections = Array.from(document.querySelectorAll('.page-section--bg-motion'));
    if (sections.length === 0 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }

    let frameRequested = false;

    const measure = () => {
        const viewportHeight = getParallaxViewportHeight();

        sections.forEach((section) => {
            const motionFactor = Number.parseFloat(getComputedStyle(section).getPropertyValue('--section-motion-factor')) || 0;
            const minHeight = viewportHeight * 1.12;
            const maxHeight = section.offsetHeight + (viewportHeight * 0.12);
            const height = minHeight + ((1 - motionFactor) * Math.max(0, maxHeight - minHeight));
            const top = -(height * 0.06);

            section.style.setProperty('--section-motion-height', String(height) + 'px');
            section.style.setProperty('--section-motion-top', String(top) + 'px');

            if (motionFactor <= 0) {
                section.style.setProperty('--section-parallax-offset', '0px');
            }
        });
    };

    const update = () => {
        frameRequested = false;
        const viewportHeight = getParallaxViewportHeight();

        sections.forEach((section) => {
            const rect = section.getBoundingClientRect();
            const motionFactor = Number.parseFloat(getComputedStyle(section).getPropertyValue('--section-motion-factor')) || 0;

            if (motionFactor <= 0) {
                section.style.setProperty('--section-parallax-offset', '0px');
                return;
            }

            if (rect.bottom < 0 || rect.top > viewportHeight) {
                return;
            }

            section.style.setProperty('--section-parallax-offset', formatParallaxOffset((-rect.top) * motionFactor));
        });
    };

    const requestUpdate = () => {
        if (frameRequested) {
            return;
        }
        frameRequested = true;
        requestAnimationFrame(update);
    };

    const refresh = () => {
        measure();
        requestUpdate();
    };

    refresh();
    window.addEventListener('scroll', requestUpdate, { passive: true });
    window.addEventListener('resize', refresh);

    if ('ResizeObserver' in window) {
        const resizeObserver = new ResizeObserver(refresh);
        sections.forEach((section) => resizeObserver.observe(section));
    }
}

// Bei Seitenladung ausführen
document.addEventListener('DOMContentLoaded', () => {
    initHeaderReveal();
    initEntranceMotion();
    initBackgroundFallbackColors();
    initNarrowParallax();
    initSectionParallax();
    initPullToRefresh();
    applyUrlParams();
    // Kontrast NUR berechnen wenn NICHT minimalbox
    const params = new URLSearchParams(window.location.search);
    if (!params.get('style')?.includes('minimalbox')) {
        adjustTextContrast();
    }
});
