import V2State from './state.js';

/**
 * V2 Page Tree - Nachschlagen im Seitenbaum. Ohne DOM und ohne Server, Grundlage ist V2State.
 */

export const HOME_LABEL = 'Start';

/** Wert eines Linkziels "Startseite", siehe PageService::HOME_TARGET */
const HOME_TARGET = 'start';

/**
 * @param {string|null|undefined} id
 */
export function getPage(id) {
    return V2State.getPages().find((page) => page.id === id) || null;
}

export function pageTitle(id) {
    return getPage(id)?.title || HOME_LABEL;
}

/**
 * Übergeordnete Seiten, oberste zuerst.
 */
export function ancestorsOf(page) {
    const ancestors = [];
    for (let parent = getPage(page?.parentId); parent; parent = getPage(parent.parentId)) {
        ancestors.unshift(parent);
    }
    return ancestors;
}

export function descendantsOf(id) {
    return V2State.getPages().filter((page) => ancestorsOf(page).some((ancestor) => ancestor.id === id));
}

/**
 * Unterseiten einer Seite in ihrer Reihenfolge, null = oberste Ebene.
 */
export function siblingsOf(parentId) {
    return V2State.getPages().filter((page) => (page.parentId || null) === (parentId || null));
}

/**
 * Ob die Seite auf der Website landet: Eine ausgeblendete Seite nimmt ihre Unterseiten mit.
 */
export function isPublished(page) {
    return [...ancestorsOf(page), page].every((candidate) => candidate.visible !== false);
}

/**
 * Auswahl für Felder vom Typ "page" (TileBase::getFieldMeta()).
 *
 * @returns {Array<{value: string, title: string, depth: number}>}
 */
export function getPageTargets() {
    return [
        { value: HOME_TARGET, title: HOME_LABEL, depth: 0 },
        ...V2State.getPages().map((page) => ({ value: page.id, title: page.title, depth: ancestorsOf(page).length }))
    ];
}

/**
 * Seite, auf die ein Seitenlink führt: { id } mit id null für die Startseite, null ohne gültiges Ziel.
 */
export function pageLinkTarget(tile) {
    if (tile?.type !== 'pagelink') return null;
    if (tile.data?.page === HOME_TARGET) return { id: null };
    const page = getPage(tile.data?.page);
    return page ? { id: page.id } : null;
}

/**
 * Veröffentlichte Kacheln, die über ein Feld vom Typ "page" auf eine der Seiten verweisen.
 *
 * @param {string[]} pageIds
 */
export function linksToPages(pageIds) {
    const types = V2State.getTileTypes();
    return V2State.getAllTiles().filter((tile) => {
        const fields = Object.entries(types[tile.type]?.fieldMeta || {}).filter(([, meta]) => meta.type === 'page');
        return tile.visible !== false && fields.some(([name]) => pageIds.includes(tile.data?.[name]));
    });
}
