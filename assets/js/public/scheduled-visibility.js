// ===== ZEITGESTEUERTE SICHTBARKEIT =====
function initScheduledVisibility() {
    const scheduledTiles = document.querySelectorAll('[data-show-from], [data-show-until]');

    if (scheduledTiles.length === 0) return;

    function updateVisibility() {
        const now = new Date();

        scheduledTiles.forEach(tile => {
            const showFrom = tile.dataset.showFrom ? new Date(tile.dataset.showFrom) : null;
            const showUntil = tile.dataset.showUntil ? new Date(tile.dataset.showUntil) : null;

            // Prüfen ob sichtbar sein sollte
            const afterStart = !showFrom || now >= showFrom;
            const beforeEnd = !showUntil || now <= showUntil;
            const shouldShow = afterStart && beforeEnd;

            tile.style.display = shouldShow ? '' : 'none';
        });
    }

    // Initial ausführen
    updateVisibility();

    // Jede Minute aktualisieren (reicht für Minuten-genaue Steuerung)
    setInterval(updateVisibility, 60000);
}

// Zeitsteuerung beim Laden initialisieren
document.addEventListener('DOMContentLoaded', initScheduledVisibility);
