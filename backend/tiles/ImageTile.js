/* ImageTile JavaScript - Lightbox Funktionalität */

// Der Container (ImageTile::getPageMarkup()) existiert nur auf der Seite, nicht im Editor-Canvas

function openLightbox(src) {
    const lightbox = document.getElementById('lightbox');
    if (!lightbox) return;

    document.getElementById('lightbox-img').src = src;
    lightbox.classList.add('active');
    document.body.style.overflow = 'hidden';
}

function closeLightbox() {
    const lightbox = document.getElementById('lightbox');
    if (!lightbox?.classList.contains('active')) return;

    lightbox.classList.remove('active');
    document.body.style.overflow = '';
}

// Event-Delegation für data-lightbox-src Elemente (statt inline onclick)
document.addEventListener('click', (e) => {
    const closeTrigger = e.target.closest('[data-lightbox-close]');
    if (closeTrigger || e.target.id === 'lightbox') {
        e.preventDefault();
        closeLightbox();
        return;
    }

    const trigger = e.target.closest('[data-lightbox-src]');
    if (trigger) {
        openLightbox(trigger.dataset.lightboxSrc);
    }
});

// Keyboard-Support: Enter/Space öffnet Lightbox
document.addEventListener('keydown', (e) => {
    if ((e.key === 'Enter' || e.key === ' ') && document.getElementById('lightbox')) {
        const closeTrigger = e.target.closest('[data-lightbox-close]');
        if (closeTrigger) {
            e.preventDefault();
            closeLightbox();
            return;
        }

        const trigger = e.target.closest('[data-lightbox-src]');
        if (trigger) {
            e.preventDefault();
            openLightbox(trigger.dataset.lightboxSrc);
        }
    }
});

// Escape-Taste schließt Lightbox
document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        closeLightbox();
    }
});
