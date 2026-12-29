import { showDialog } from './dialog.js';

/**
 * V2 Page Dialog - Formular zum Anlegen und Bearbeiten einer Unterseite.
 */

/**
 * @param {object} page Vorbelegung; ohne id wird eine neue Seite angelegt
 * @param {{parents: Array<{id: string, title: string, depth: number}>, linkFrom?: string}} options
 *     parents: mögliche übergeordnete Seiten; linkFrom: Titel der geöffneten Seite, auf der ein Seitenlink entstehen kann
 * @param {(data: object, options: {linkHere: boolean}) => Promise<string>} onSave speichert, liefert eine Fehlermeldung oder ''
 * @returns {Promise<'cancel'|'saved'|'delete'>}
 */
export async function openPageDialog(page, { parents, linkFrom = '' }, onSave) {
    const isNew = !page.id;
    const schedule = page.visibilitySchedule || {};
    const dialog = document.createElement('dialog');
    dialog.className = 'v2-modal v2-page-dialog';
    dialog.setAttribute('aria-labelledby', 'v2PageDialogTitle');
    dialog.innerHTML = `
        <form method="dialog" class="v2-modal-form">
            <div class="v2-modal-header"><h2 id="v2PageDialogTitle">${isNew ? 'Neue Seite' : 'Seite bearbeiten'}</h2></div>
            <div class="v2-modal-body">
                <p class="v2-dialog-error" role="alert"></p>
                <div class="v2-field">
                    <label class="v2-field-label" for="v2PageTitle">Titel <span class="v2-field-required">*</span></label>
                    <input class="v2-field-input" id="v2PageTitle" name="title" maxlength="120" required autocomplete="off">
                </div>
                <div class="v2-field">
                    <label class="v2-field-label" for="v2PageParent">Übergeordnete Seite</label>
                    <select class="v2-field-input v2-field-select" id="v2PageParent" name="parentId"></select>
                </div>
                <div class="v2-field">
                    <label class="v2-field-checkbox-label">
                        <input type="checkbox" class="v2-field-checkbox" name="inMenu"> Taucht im Menü auf
                    </label>
                </div>
                <div class="v2-field" data-menu-title>
                    <label class="v2-field-label" for="v2PageMenuTitle">Name im Menü</label>
                    <input class="v2-field-input" id="v2PageMenuTitle" name="menuTitle" maxlength="120" autocomplete="off">
                    <small class="v2-field-hint">Leer = Titel der Seite</small>
                </div>
                <div class="v2-field">
                    <label class="v2-field-label" for="v2PageSlug">Adresse</label>
                    <div class="v2-page-slug"><span>#/</span><input class="v2-field-input" id="v2PageSlug" name="slug" maxlength="60" autocomplete="off" autocapitalize="off" spellcheck="false"></div>
                    <small class="v2-field-hint" data-slug-hint></small>
                </div>
                <div class="v2-field">
                    <label class="v2-field-checkbox-label">
                        <input type="checkbox" class="v2-field-checkbox" name="visible"> Seite veröffentlichen
                    </label>
                    <small class="v2-field-hint">Ohne Haken fehlt die Seite samt Unterseiten auf der Website.</small>
                </div>
                ${isNew ? `
                <div class="v2-field">
                    <label class="v2-field-checkbox-label">
                        <input type="checkbox" class="v2-field-checkbox" name="linkHere"> <span data-link-here></span>
                    </label>
                </div>` : ''}
                <div class="v2-field v2-page-schedule">
                    <div>
                        <label class="v2-field-label" for="v2PageShowFrom">Einblenden ab</label>
                        <input type="datetime-local" class="v2-field-input" id="v2PageShowFrom" name="showFrom">
                    </div>
                    <div>
                        <label class="v2-field-label" for="v2PageShowUntil">Ausblenden ab</label>
                        <input type="datetime-local" class="v2-field-input" id="v2PageShowUntil" name="showUntil">
                    </div>
                </div>
            </div>
            <div class="v2-modal-footer">
                ${isNew ? '' : '<button type="submit" class="v2-btn v2-btn-danger" value="delete" formnovalidate>🗑️ Löschen</button>'}
                <span class="v2-page-dialog__spacer"></span>
                <button type="submit" class="v2-btn v2-btn-secondary" value="cancel" formnovalidate>Abbrechen</button>
                <button type="submit" class="v2-btn v2-btn-primary" value="save">💾 Speichern</button>
            </div>
        </form>
    `;

    const form = dialog.querySelector('form');
    const field = (name) => form.elements.namedItem(name);

    field('parentId').append(
        new Option('Start (oberste Ebene)', ''),
        ...parents.map((parent) => new Option('\u00a0\u00a0'.repeat(parent.depth) + parent.title, parent.id))
    );
    field('parentId').value = page.parentId || '';
    field('title').value = page.title || '';
    field('menuTitle').value = page.menuTitle || '';
    field('slug').value = page.slug || '';
    field('inMenu').checked = page.inMenu !== false;
    field('visible').checked = page.visible !== false;
    field('showFrom').value = (schedule.showFrom || '').substring(0, 16);
    field('showUntil').value = (schedule.showUntil || '').substring(0, 16);

    if (isNew) {
        form.querySelector('[data-link-here]').textContent = `Seitenlink auf „${linkFrom}“ einfügen`;
    }

    const updateHints = () => {
        form.querySelector('[data-menu-title]').hidden = !field('inMenu').checked;
        const slugChanged = !isNew && field('slug').value.trim() !== page.slug;
        const hint = form.querySelector('[data-slug-hint]');
        hint.textContent = slugChanged
            ? 'Achtung: Bereits geteilte Links auf die alte Adresse führen danach zur Startseite.'
            : 'Kleinbuchstaben, Ziffern und Bindestriche. Leer = wird aus dem Titel gebildet.';
        hint.classList.toggle('v2-field-hint--warning', slugChanged);
    };
    form.addEventListener('input', updateHints);
    updateHints();

    form.addEventListener('submit', async (event) => {
        if (event.submitter?.value !== 'save') return;
        event.preventDefault();

        const saveButton = event.submitter;
        const error = dialog.querySelector('.v2-dialog-error');
        error.textContent = '';
        saveButton.disabled = true;
        const message = await onSave({
            ...(isNew ? {} : { id: page.id }),
            title: field('title').value.trim(),
            menuTitle: field('menuTitle').value.trim(),
            slug: field('slug').value.trim(),
            parentId: field('parentId').value || null,
            inMenu: field('inMenu').checked,
            visible: field('visible').checked,
            visibilitySchedule: { showFrom: field('showFrom').value, showUntil: field('showUntil').value }
        }, { linkHere: isNew && field('linkHere').checked });
        saveButton.disabled = false;
        if (message) {
            error.textContent = message;
            error.scrollIntoView({ block: 'nearest' });
        } else {
            dialog.close('saved');
        }
    });
    // Enter in einem Feld würde sonst den ersten Knopf auslösen, das ist "Löschen"
    form.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && event.target.matches('input:not([type="checkbox"])')) {
            event.preventDefault();
            form.requestSubmit(form.querySelector('[value="save"]'));
        }
    });

    const answer = showDialog(dialog);
    field('title').focus();
    return answer;
}
