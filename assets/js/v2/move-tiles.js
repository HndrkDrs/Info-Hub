import V2State from './state.js';
import V2Api from './api-client.js';
import { V2Canvas } from './canvas.js';
import { pageTitle } from './page-tree.js';
import { showToast } from './toast.js';

/**
 * V2 Move Tiles - Kacheln auf eine andere Seite verschieben (Kontextmenü, Ablegen auf einem Seitenlink).
 */

/**
 * Kacheln, die zusammen wandern: ein Abschnitt nimmt alle Kacheln bis zum nächsten Abschnitt mit.
 *
 * @returns {string[]} IDs in Reihenfolge der Seite
 */
export function movingTileIds(tileId) {
    const tiles = V2State.getTiles();
    const start = tiles.findIndex((tile) => tile.id === tileId);
    if (start === -1) return [];
    if (tiles[start].type !== 'section') return [tileId];

    const next = tiles.findIndex((tile, index) => index > start && tile.type === 'section');
    return tiles.slice(start, next === -1 ? undefined : next).map((tile) => tile.id);
}

/**
 * @param {string|null} pageId Zielseite, null = Startseite; die Kacheln landen dort am Ende
 */
export async function moveToPage(tileId, pageId) {
    const ids = movingTileIds(tileId);
    if (ids.length === 0) return;

    try {
        const result = await V2Api.moveTiles(ids, pageId);
        if (!result.success) {
            showToast('Verschieben fehlgeschlagen: ' + (result.error || 'Unbekannt'), 'error');
            return;
        }

        V2State.deselectAll();
        V2State.setDirty(true);
        showToast(`${ids.length === 1 ? 'Kachel' : `${ids.length} Kacheln`} nach „${pageTitle(pageId)}“ verschoben`, 'success');
        await V2Canvas.reloadAll();
    } catch (error) {
        console.error('[MoveTiles] move failed:', error);
        showToast('Verschieben fehlgeschlagen', 'error');
    }
}
