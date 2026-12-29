import { showDialog } from './dialog.js';

/**
 * V2 Delete Dialog - Rückfragen vor dem Löschen von Kacheln und Seiten mit Inhalt.
 *
 * Der erste Eintrag mit preselected ist vorausgewählt, Escape und Klick daneben brechen ab.
 */

/**
 * @param {string} name Anzeigename der Kachel
 * @param {{canHide: boolean}} options canHide: "Ausblenden" anbieten
 * @returns {Promise<'cancel'|'delete'|'hide'>}
 */
export function askBeforeDelete(name, { canHide }) {
    return askChoice(
        `„${name}“ löschen?`,
        'Löschen lässt sich nicht rückgängig machen.'
            + (canHide ? ' Ausgeblendet bleibt die Kachel im Editor erhalten, wird aber nicht veröffentlicht.' : ''),
        [
            { value: 'delete', label: '🗑️ Löschen', className: 'v2-btn-danger', preselected: true },
            ...(canHide ? [{ value: 'hide', label: '⛔ Ausblenden', className: 'v2-btn-secondary' }] : [])
        ]
    );
}

/**
 * Rückfrage vor dem Löschen einer Seite. Leere Seiten haben nichts zu verschieben.
 *
 * @param {string} title Titel der Seite
 * @param {{contents: string, targetTitle: string, linkNote: string}} options contents: Umfang als Text, leer bei leerer
 *     Seite; linkNote: Hinweis auf Links, die ihr Ziel verlieren
 * @returns {Promise<'cancel'|'delete'|'move'>}
 */
export function askBeforePageDelete(title, { contents, targetTitle, linkNote }) {
    if (contents === '') {
        return askChoice(`Seite „${title}“ löschen?`, `Die Seite ist leer. ${linkNote}`, [
            { value: 'delete', label: '🗑️ Löschen', className: 'v2-btn-danger', preselected: true }
        ]);
    }

    return askChoice(
        `Seite „${title}“ löschen?`,
        `Dazu gehören ${contents}. Verschieben behält sie und legt sie eine Ebene höher ab, bei „${targetTitle}“. „Alles löschen“ lässt sich nicht rückgängig machen. ${linkNote}`,
        [
            { value: 'delete', label: '🗑️ Alles löschen', className: 'v2-btn-danger' },
            { value: 'move', label: `Verschieben nach „${targetTitle}“`, className: 'v2-btn-primary', preselected: true }
        ]
    );
}

/**
 * @param {Array<{value: string, label: string, className: string, preselected?: boolean}>} choices
 */
async function askChoice(title, text, choices) {
    const dialog = document.createElement('dialog');
    dialog.className = 'v2-modal v2-delete-dialog';
    dialog.setAttribute('role', 'alertdialog');
    dialog.setAttribute('aria-labelledby', 'v2DeleteDialogTitle');
    dialog.setAttribute('aria-describedby', 'v2DeleteDialogText');
    dialog.innerHTML = `
        <form method="dialog">
            <div class="v2-modal-header"><h2 id="v2DeleteDialogTitle"></h2></div>
            <div class="v2-modal-body"><p id="v2DeleteDialogText"></p></div>
            <div class="v2-modal-footer">
                <button type="submit" class="v2-btn v2-btn-secondary" value="cancel">Abbrechen</button>
            </div>
        </form>
    `;
    dialog.querySelector('#v2DeleteDialogTitle').textContent = title;
    dialog.querySelector('#v2DeleteDialogText').textContent = text;

    const footer = dialog.querySelector('.v2-modal-footer');
    choices.forEach((choice) => {
        const button = document.createElement('button');
        button.type = 'submit';
        button.className = `v2-btn ${choice.className}`;
        button.value = choice.value;
        button.textContent = choice.label;
        footer.appendChild(button);
    });

    const answer = showDialog(dialog);
    footer.querySelector(`[value="${choices.find((choice) => choice.preselected).value}"]`).focus();

    const value = await answer;
    return choices.some((choice) => choice.value === value) ? value : 'cancel';
}
