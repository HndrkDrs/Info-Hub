/**
 * V2 Delete Dialog - Rückfrage vor dem Löschen einer Kachel mit Inhalt.
 *
 * Natives <dialog>: liegt über allen Overlays, hält den Fokus und schließt mit Escape.
 * "Löschen" ist vorausgewählt, Escape und Klick daneben brechen ab.
 */

/**
 * @param {string} name Anzeigename der Kachel
 * @param {{canHide: boolean}} options canHide: "Ausblenden" anbieten
 * @returns {Promise<'cancel'|'delete'|'hide'>}
 */
export function askBeforeDelete(name, { canHide }) {
    return new Promise((resolve) => {
        const dialog = document.createElement('dialog');
        dialog.className = 'v2-modal v2-delete-dialog';
        dialog.setAttribute('role', 'alertdialog');
        dialog.setAttribute('aria-labelledby', 'v2DeleteDialogTitle');
        dialog.setAttribute('aria-describedby', 'v2DeleteDialogText');
        dialog.innerHTML = `
            <form method="dialog">
                <div class="v2-modal-header"><h2 id="v2DeleteDialogTitle"></h2></div>
                <div class="v2-modal-body">
                    <p id="v2DeleteDialogText">
                        Löschen lässt sich nicht rückgängig machen.
                        ${canHide ? 'Ausgeblendet bleibt die Kachel im Editor erhalten, wird aber nicht veröffentlicht.' : ''}
                    </p>
                </div>
                <div class="v2-modal-footer">
                    <button type="submit" class="v2-btn v2-btn-secondary" value="cancel">Abbrechen</button>
                    <button type="submit" class="v2-btn v2-btn-danger" value="delete">🗑️ Löschen</button>
                    ${canHide ? '<button type="submit" class="v2-btn v2-btn-secondary" value="hide">⛔ Ausblenden</button>' : ''}
                </div>
            </form>
        `;
        dialog.querySelector('#v2DeleteDialogTitle').textContent = `„${name}“ löschen?`;

        // Tastatur und Klicks bleiben im Dialog: Dahinter warten Kürzel, Formular (Escape) und Abwahl der Kachel
        dialog.addEventListener('keydown', (event) => {
            event.stopPropagation();
            // Gehaltenes Enter, das den Dialog geöffnet hat, darf ihn nicht gleich bestätigen
            if (event.key === 'Enter' && event.repeat) {
                event.preventDefault();
            }
        });
        dialog.addEventListener('click', (event) => {
            event.stopPropagation();
            if (event.target === dialog) {
                dialog.close('cancel');
            }
        });
        dialog.addEventListener('close', () => {
            dialog.remove();
            resolve(['delete', 'hide'].includes(dialog.returnValue) ? dialog.returnValue : 'cancel');
        });

        document.body.appendChild(dialog);
        dialog.showModal();
        dialog.querySelector('button[value="delete"]').focus();
    });
}
