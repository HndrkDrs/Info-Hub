/**
 * V2 Tile Defaults - Neue Kacheln und die Frage, ob eine Kachel schon Inhalt hat.
 * Grundlage ist die Typ-Definition aus TileBase::getEditorDefinition().
 */

/**
 * Daten einer frisch eingefügten Kachel.
 */
export function getStartData(type, typeDef) {
    return {
        title: 'Neue ' + (typeDef.name || type),
        ...JSON.parse(JSON.stringify(typeDef.defaultData || {}))
    };
}

/**
 * Baut eine neue Kachel aus der Typ-Definition, noch ohne id.
 *
 * @param {string|null} pageId Seite der Kachel, null = Startseite
 */
export function createDraftTile(type, typeDef, position, pageId) {
    const layout = typeDef.defaultLayout || { size: 'medium', style: 'card' };
    return {
        type,
        position,
        pageId,
        size: layout.size,
        style: layout.style,
        colorScheme: 'default',
        data: getStartData(type, typeDef)
    };
}

function isEmptyValue(value) {
    return value === undefined
        || value === null
        || (typeof value === 'string' && value.trim() === '')
        || (Array.isArray(value) && value.length === 0);
}

function isSameValue(a, b) {
    if (typeof a === 'boolean' || typeof b === 'boolean') {
        return Boolean(a) === Boolean(b);
    }
    return String(a) === String(b);
}

/**
 * Ob eine Kachel etwas enthält, das beim Löschen verloren ginge.
 *
 * Bewusst vorsichtig, weil Löschen sich nicht rückgängig machen lässt: Leer ist nur eine Kachel,
 * deren Werte alle leer sind oder noch den Startwerten entsprechen. Sichtbarkeit und Zeitplan
 * zählen als Inhalt.
 */
export function tileHasContent(tile, typeDef) {
    const schedule = tile.visibilitySchedule || {};
    if (!typeDef || tile.visible === false || schedule.showFrom || schedule.showUntil) {
        return true;
    }

    const startData = getStartData(tile.type, typeDef);
    const fieldMeta = typeDef.fieldMeta || {};

    return Object.entries(tile.data || {}).some(([fieldName, value]) => {
        if (isEmptyValue(value)) {
            return false;
        }
        const startValue = fieldName in startData ? startData[fieldName] : fieldMeta[fieldName]?.default;
        return !isSameValue(value, startValue);
    });
}
