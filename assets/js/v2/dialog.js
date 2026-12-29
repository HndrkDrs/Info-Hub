/**
 * V2 Dialog - Gemeinsame Basis für native <dialog>-Fenster des Editors.
 *
 * Natives <dialog>: liegt über allen Overlays, hält den Fokus und schließt mit Escape.
 */

/**
 * Zeigt den Dialog und entfernt ihn nach dem Schließen wieder.
 *
 * @param {HTMLDialogElement} dialog
 * @returns {Promise<string>} returnValue des Dialogs, 'cancel' bei Escape oder Klick daneben
 */
export function showDialog(dialog) {
    return new Promise((resolve) => {
        // Tastatur und Klicks bleiben im Dialog: Dahinter warten Kürzel, Formular (Escape) und Abwahl der Kachel
        dialog.addEventListener('keydown', (event) => {
            event.stopPropagation();
            // Gehaltenes Enter, das den Dialog geöffnet hat, darf ihn nicht gleich bestätigen
            if (event.key === 'Enter' && event.repeat) {
                event.preventDefault();
            }
        });
        // Mausdruck merken: Text markieren und außerhalb loslassen soll den Dialog nicht schließen
        let pressedOutside = false;
        dialog.addEventListener('mousedown', (event) => {
            pressedOutside = event.target === dialog;
        });
        dialog.addEventListener('click', (event) => {
            event.stopPropagation();
            if (event.target === dialog && pressedOutside) {
                dialog.close('cancel');
            }
        });
        dialog.addEventListener('close', () => {
            dialog.remove();
            resolve(dialog.returnValue || 'cancel');
        });

        document.body.appendChild(dialog);
        dialog.showModal();
    });
}
