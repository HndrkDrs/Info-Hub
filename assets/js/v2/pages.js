import V2State from './state.js';
import V2Api from './api-client.js';
import V2ContextMenu from './context-menu.js';
import { V2Canvas } from './canvas.js';
import { askBeforePageDelete } from './delete-dialog.js';
import { openPageDialog } from './page-dialog.js';
import { HOME_LABEL, ancestorsOf, descendantsOf, getPage, isPublished, linksToPages, pageTitle } from './page-tree.js';
import { createDraftTile } from './tile-defaults.js';
import { showToast } from './toast.js';

/**
 * V2 Pages - Unterseiten im Editor: Seitenleiste, Seitenwechsel, Anlegen, Bearbeiten, Löschen.
 *
 * Der Canvas zeigt immer genau eine Seite. Welche, steht in V2State.getPageId() (null = Startseite)
 * und als ?page=<id> in der Adresse.
 */

const V2Pages = (function() {
    'use strict';

    let _bar = null;

    function init() {
        _bar = document.getElementById('v2PageBar');
        if (!_bar) return;

        _bar.addEventListener('click', onBarClick);
        document.getElementById('wysiwyg-canvas').addEventListener('click', onCanvasClick);
        window.addEventListener('popstate', () => void open(pageIdFromUrl(), { updateUrl: false }));
        V2State.on('state:tiles-changed', onCanvasChanged);
        V2State.on('state:pages-changed', render);
        onCanvasChanged();
    }

    // === Seite öffnen ===

    function pageIdFromUrl() {
        return new URL(window.location.href).searchParams.get('page') || null;
    }

    function urlForPage(id) {
        const url = new URL(window.location.href);
        if (id) {
            url.searchParams.set('page', id);
        } else {
            url.searchParams.delete('page');
        }
        return url;
    }

    /**
     * @param {string|null} id Seite, null = Startseite
     */
    async function open(id, { updateUrl = true } = {}) {
        closePanel();
        V2State.deselectAll();
        if (updateUrl && id !== pageIdFromUrl()) {
            window.history.pushState(null, '', urlForPage(id));
        }
        await V2Canvas.reloadAll(id);
        if (V2State.getPageId() === id) {
            window.scrollTo({ top: 0, behavior: 'instant' });
        }
    }

    function onCanvasChanged() {
        document.documentElement.classList.toggle('is-subpage', V2State.getPageId() !== null);
        // Unbekannte Seite: Der Server hat stattdessen die Startseite geliefert
        if (!V2Canvas.isLoading() && pageIdFromUrl() !== V2State.getPageId()) {
            window.history.replaceState(window.history.state, '', urlForPage(V2State.getPageId()));
        }
        render();
    }

    // === Klicks ===

    function onBarClick(event) {
        const openButton = event.target.closest('[data-page-open]');
        if (openButton) {
            void open(openButton.dataset.pageOpen || null);
            return;
        }

        const actionButton = event.target.closest('[data-page-action]');
        if (!actionButton) return;
        closePanel();
        if (actionButton.dataset.pageAction === 'create') {
            void create();
        } else {
            void edit(actionButton.dataset.pageId || V2State.getPageId());
        }
    }

    /**
     * Menü und Pfad im Canvas bedienen den Editor statt der Website.
     */
    function onCanvasClick(event) {
        const expand = event.target.closest('.site-nav__expand');
        if (expand) {
            expand.setAttribute('aria-expanded', String(expand.getAttribute('aria-expanded') !== 'true'));
            return;
        }

        const link = event.target.closest('#canvasNav a[href^="#/"], #canvasPageHead a[href^="#/"]');
        if (!link) return;
        event.preventDefault();
        const slug = link.getAttribute('href').slice(2);
        void open(V2State.getPages().find((page) => page.slug === slug)?.id || null);
    }

    function closePanel() {
        _bar?.querySelector('.v2-page-switch')?.removeAttribute('open');
    }

    // === Anlegen, Bearbeiten, Löschen ===

    function create() {
        const pageId = V2State.getPageId();
        return openPageDialog({ parentId: pageId }, { parents: parentOptions(null), linkFrom: pageTitle(pageId) }, save);
    }

    async function edit(id) {
        const page = getPage(id);
        if (!page) return;
        const answer = await openPageDialog(page, { parents: parentOptions(id) }, save);
        if (answer === 'delete') {
            await remove(page);
        }
    }

    /**
     * Mögliche übergeordnete Seiten: alle außer der Seite selbst und ihren Unterseiten.
     */
    function parentOptions(id) {
        const excluded = id ? [id, ...descendantsOf(id).map((page) => page.id)] : [];
        return V2State.getPages()
            .filter((page) => !excluded.includes(page.id))
            .map((page) => ({ id: page.id, title: page.title, depth: ancestorsOf(page).length }));
    }

    /**
     * @returns {Promise<string>} Fehlermeldung oder ''
     */
    async function save(data, { linkHere }) {
        try {
            const result = await V2Api.savePage(data);
            if (!result.success) {
                return result.error || 'Speichern fehlgeschlagen';
            }

            V2State.setDirty(true);
            V2State.setPages(result.pages);
            showToast(data.id ? 'Seite gespeichert' : 'Seite angelegt', 'success');
            if (linkHere) {
                await insertPageLink(result.page.id);
            }
            void (data.id ? V2Canvas.reloadAll() : open(result.page.id));
            return '';
        } catch (error) {
            console.error('[Pages] save failed:', error);
            return 'Speichern fehlgeschlagen';
        }
    }

    /**
     * Fügt am Ende der geöffneten Seite einen Seitenlink ein.
     */
    async function insertPageLink(targetId) {
        const lastPosition = Math.max(0, ...V2State.getTiles().map((tile) => Number(tile.position) || 0));
        const tile = createDraftTile('pagelink', V2State.getTileTypes().pagelink, lastPosition + 10, V2State.getPageId());
        tile.data.page = targetId;
        const result = await V2Api.saveTile(tile);
        if (!result.success) {
            showToast('Seitenlink fehlt noch: ' + (result.error || 'Unbekannt'), 'error');
        }
    }

    async function remove(page) {
        const descendants = descendantsOf(page.id);
        const removedIds = [page.id, ...descendants.map((descendant) => descendant.id)];
        const tileCount = V2State.getAllTiles().filter((tile) => removedIds.includes(tile.pageId)).length;
        const contents = [
            tileCount > 0 ? countLabel(tileCount, 'Kachel', 'Kacheln') : '',
            descendants.length > 0 ? countLabel(descendants.length, 'Unterseite', 'Unterseiten') : ''
        ].filter(Boolean).join(' und ');

        const linkCount = linksToPages([page.id]).length;
        const nestedLinkCount = linksToPages(removedIds).length - linkCount;
        const linkNote = [
            linkCount > 0 ? countLabel(linkCount, 'Link auf diese Seite verliert sein Ziel.', 'Links auf diese Seite verlieren ihr Ziel.') : '',
            nestedLinkCount > 0 ? `„Alles löschen“ trifft auch ${countLabel(nestedLinkCount, 'Link', 'Links')} auf Unterseiten.` : ''
        ].join(' ').trim();

        const answer = await askBeforePageDelete(page.title, { contents, targetTitle: pageTitle(page.parentId), linkNote });
        if (answer === 'cancel') return;

        try {
            // Leere Seite ohne Modus: Kamen inzwischen Inhalte dazu, lehnt der Server ab, statt sie mitzulöschen
            const result = await V2Api.deletePage(page.id, contents === '' ? '' : answer);
            if (!result.success) {
                showToast('Löschen fehlgeschlagen: ' + (result.error || 'Unbekannt'), 'error');
                return;
            }

            V2State.setDirty(true);
            V2State.setPages(result.pages);
            showToast('Seite gelöscht', 'success');
            const openPageGone = V2State.getPageId() !== null && !getPage(V2State.getPageId());
            await (openPageGone ? open(page.parentId || null) : V2Canvas.reloadAll());
        } catch (error) {
            console.error('[Pages] delete failed:', error);
            showToast('Löschen fehlgeschlagen', 'error');
        }
    }

    function countLabel(count, singular, plural) {
        return `${count} ${count === 1 ? singular : plural}`;
    }

    // === Seitenleiste ===

    function render() {
        const current = getPage(V2State.getPageId());
        renderPath(current);
        renderTree();
        _bar.querySelector('.v2-page-bar__actions [data-page-action="edit"]').hidden = !current;
        _bar.querySelector('.v2-page-bar__note').hidden = !current || isPublished(current);
    }

    function renderPath(current) {
        const path = _bar.querySelector('.v2-page-path');
        const parts = current ? [null, ...ancestorsOf(current)] : [];
        path.replaceChildren(...parts.flatMap((page) => [
            createButton(page?.title || HOME_LABEL, 'v2-page-path__link', { pageOpen: page?.id || '' }),
            Object.assign(document.createElement('span'), { textContent: ' › ', ariaHidden: 'true' })
        ]));

        const title = document.createElement('strong');
        title.textContent = current?.title || HOME_LABEL;
        title.setAttribute('aria-current', 'page');
        path.append(title);
    }

    function renderTree() {
        const items = [null, ...V2State.getPages()].map((page) => {
            const item = document.createElement('li');
            item.className = 'v2-page-tree__item';
            item.dataset.treePage = page?.id || '';
            item.style.setProperty('--depth', page ? ancestorsOf(page).length : 0);

            const openButton = createButton(page?.title || HOME_LABEL, 'v2-page-tree__open', { pageOpen: page?.id || '' });
            if ((page?.id || null) === V2State.getPageId()) {
                openButton.setAttribute('aria-current', 'page');
            }
            item.append(openButton);

            if (page) {
                pageNotes(page).forEach((note) => {
                    item.append(Object.assign(document.createElement('span'), { className: 'v2-page-tree__note', textContent: note }));
                });
                const editButton = createButton('✏️', 'v2-page-tree__edit', { pageAction: 'edit', pageId: page.id });
                editButton.title = 'Seite bearbeiten';
                editButton.setAttribute('aria-label', `Seite „${page.title}“ bearbeiten`);
                item.append(editButton);
            }
            return item;
        });
        _bar.querySelector('.v2-page-tree').replaceChildren(...items);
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

    function createButton(label, className, data) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = className;
        button.textContent = label;
        Object.assign(button.dataset, data);
        return button;
    }

    return {
        init,
        open
    };
})();

export { V2Pages };
export default V2Pages;
