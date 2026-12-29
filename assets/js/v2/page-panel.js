import V2State from './state.js';
import V2ContextMenu from './context-menu.js';
import { HOME_LABEL, ancestorsOf, descendantsOf, getPage, isPublished, linksToPages, siblingsOf } from './page-tree.js';

/**
 * V2 Page Panel - Seitenbaum in der Seitenleiste: Anzeige und Sortieren.
 *
 * Ziehen auf die Mitte einer Seite macht zur Unterseite, auf den Rand sortiert davor oder dahinter.
 * Für Tastatur und Handy gibt es Knöpfe. Klicks auf die Knöpfe behandelt pages.js.
 */

/**
 * @param {HTMLElement} listEl
 * @param {(id: string, parentId: string|null, index: number) => void} onMove index: Platz unter den Geschwistern
 */
export function createPagePanel(listEl, onMove) {
    let draggedId = null;

    listEl.addEventListener('dragstart', (event) => {
        const row = event.target.closest('.v2-page-tree__item[draggable="true"]');
        if (!row) return;
        draggedId = row.dataset.treePage;
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', draggedId);
        row.classList.add('v2-dragging');
    });
    listEl.addEventListener('dragover', (event) => {
        clearMarks();
        const drop = findDrop(event);
        if (!drop) return;
        event.preventDefault();
        event.dataTransfer.dropEffect = 'move';
        drop.row.classList.add(`v2-page-drop-${drop.place}`);
    });
    listEl.addEventListener('drop', (event) => {
        const drop = findDrop(event);
        clearMarks();
        if (!drop) return;
        event.preventDefault();
        onMove(draggedId, drop.parentId, drop.index);
    });
    listEl.addEventListener('dragleave', clearMarks);
    listEl.addEventListener('dragend', () => {
        clearMarks();
        listEl.querySelector('.v2-dragging')?.classList.remove('v2-dragging');
        draggedId = null;
    });

    function clearMarks() {
        listEl.querySelectorAll('[class*="v2-page-drop-"]').forEach((row) => {
            row.classList.remove('v2-page-drop-before', 'v2-page-drop-after', 'v2-page-drop-inside');
        });
    }

    /**
     * Wohin die gezogene Seite an dieser Stelle käme, null = hier nicht ablegbar.
     */
    function findDrop(event) {
        const row = event.target.closest?.('.v2-page-tree__item');
        if (!draggedId || !row) return null;

        const targetId = row.dataset.treePage;
        if (targetId === draggedId || descendantsOf(draggedId).some((page) => page.id === targetId)) return null;
        // Startzeile: oberste Ebene, ganz vorn
        if (targetId === '') return { row, place: 'after', parentId: null, index: 0 };

        const target = getPage(targetId);
        const rect = row.getBoundingClientRect();
        const share = (event.clientY - rect.top) / rect.height;
        const othersIn = (parentId) => siblingsOf(parentId).filter((page) => page.id !== draggedId);
        if (share >= 0.25 && share <= 0.75) {
            return { row, place: 'inside', parentId: targetId, index: othersIn(targetId).length };
        }

        const place = share < 0.25 ? 'before' : 'after';
        const targetIndex = othersIn(target.parentId).findIndex((page) => page.id === targetId);
        return { row, place, parentId: target.parentId || null, index: targetIndex + (place === 'after' ? 1 : 0) };
    }

    function render() {
        const focused = listEl.contains(document.activeElement) ? document.activeElement : null;
        const focusedRow = focused?.closest('.v2-page-tree__item').dataset.treePage;
        const focusedAction = focused?.dataset.pageAction;

        listEl.replaceChildren(createRow(null), ...V2State.getPages().map(createRow));

        if (focused) {
            const row = listEl.querySelector(`[data-tree-page="${focusedRow}"]`);
            const sameButton = row?.querySelector(`[data-page-action="${focusedAction}"]:not(:disabled)`);
            (sameButton || row?.querySelector('.v2-page-tree__open'))?.focus();
        }
    }

    return { render };
}

function createRow(page) {
    const row = document.createElement('li');
    row.className = 'v2-page-tree__item';
    row.dataset.treePage = page?.id || '';
    row.style.setProperty('--depth', page ? ancestorsOf(page).length : 0);

    const openButton = createButton(page?.title || HOME_LABEL, 'v2-page-tree__open', { pageOpen: page?.id || '' });
    if ((page?.id || null) === V2State.getPageId()) {
        openButton.setAttribute('aria-current', 'page');
    }
    if (!page) {
        row.append(openButton);
        return row;
    }

    row.draggable = true;
    const handle = document.createElement('span');
    handle.className = 'v2-page-tree__handle';
    handle.textContent = '⠿';
    handle.title = 'Ziehen zum Sortieren';
    handle.setAttribute('aria-hidden', 'true');
    row.append(handle, openButton);

    pageNotes(page).forEach((text) => {
        const note = document.createElement('span');
        note.className = 'v2-page-tree__note';
        note.textContent = text;
        row.append(note);
    });

    const siblings = siblingsOf(page.parentId);
    const index = siblings.findIndex((sibling) => sibling.id === page.id);
    row.append(
        createActionButton('▲', 'up', page, 'nach oben', index === 0),
        createActionButton('▼', 'down', page, 'nach unten', index === siblings.length - 1),
        createActionButton('✏️', 'edit', page, 'bearbeiten')
    );
    return row;
}

function createActionButton(label, action, page, actionLabel, disabled = false) {
    const button = createButton(label, 'v2-page-tree__action', { pageAction: action, pageId: page.id });
    button.title = `Seite ${actionLabel}`;
    button.setAttribute('aria-label', `Seite „${page.title}“ ${actionLabel}`);
    button.disabled = disabled;
    return button;
}

function pageNotes(page) {
    if (!isPublished(page)) return ['Nicht im Export'];
    const notes = [];
    if (!page.inMenu) {
        notes.push(linksToPages([page.id]).length > 0 ? 'Nicht im Menü' : 'Nicht verlinkt');
    }
    const scheduleLabel = V2ContextMenu.getVisibilityStatus(page).badgeLabel;
    return scheduleLabel ? [...notes, scheduleLabel] : notes;
}

export function createButton(label, className, data) {
    const button = document.createElement('button');
    button.type = 'button';
    button.className = className;
    button.textContent = label;
    Object.assign(button.dataset, data);
    return button;
}
