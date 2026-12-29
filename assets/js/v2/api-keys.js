import V2Api from './api-client.js';
import { showToast } from './toast.js';

/**
 * V2 API Keys - Schlüssel für KI-Assistenten in den Einstellungen anlegen und widerrufen.
 *
 * Der Schlüssel selbst kommt nur in der Antwort auf das Anlegen und bleibt sichtbar, bis der Dialog schließt.
 */

/** Adresse des MCP-Endpunkts dieser Installation, backend/mcp.php */
const ENDPOINT = new URL('../mcp.php', window.location.href).href.split('?')[0];

/**
 * @param {HTMLElement} container
 */
export async function mountApiKeys(container) {
    container.innerHTML = `
        <ul class="v2-api-keys" aria-label="API-Schlüssel"><li class="v2-hint">Lade...</li></ul>
        <div class="v2-api-key-new" data-new-key aria-live="polite"></div>
        <div class="v2-admin-invite">
            <input type="text" class="v2-input" id="v2ApiKeyName" maxlength="60" autocomplete="off"
                   placeholder="Name, z.B. Claude" aria-label="Name des neuen Schlüssels" aria-describedby="v2ApiKeyError" style="flex:1">
            <button type="button" class="v2-btn v2-btn-secondary v2-btn-small" data-api-key-action="create">➕ Schlüssel anlegen</button>
        </div>
        <p class="v2-dialog-error" id="v2ApiKeyError" role="alert"></p>
        <label class="v2-label" for="v2McpEndpoint">Adresse für den Assistenten</label>
        <div class="v2-admin-invite">
            <input type="text" class="v2-input" id="v2McpEndpoint" readonly style="flex:1">
            <button type="button" class="v2-btn v2-btn-secondary v2-btn-small" data-api-key-action="copy" data-copy="v2McpEndpoint">Kopieren</button>
        </div>
        <small class="v2-hint">In Claude: Einstellungen → Connectors → eigenen Connector hinzufügen. Diese Adresse eintragen, als Anmeldung „API key“ wählen, den Schlüssel einfügen und als „Authorization: Bearer“ senden.</small>`;
    container.querySelector('#v2McpEndpoint').value = ENDPOINT;

    const list = container.querySelector('.v2-api-keys');
    const nameInput = container.querySelector('#v2ApiKeyName');
    const showError = (message = '') => { container.querySelector('#v2ApiKeyError').textContent = message; };

    const create = async () => {
        showError();
        const result = await request('create_api_key', { name: nameInput.value.trim() });
        if (!result.success) return showError(result.error);

        nameInput.value = '';
        renderKeys(list, result.keys);
        renderNewKey(container.querySelector('[data-new-key]'), result);
    };

    const revoke = async (id, name) => {
        if (!confirm(`Schlüssel „${name}“ widerrufen? Programme, die ihn benutzen, haben danach keinen Zugriff mehr.`)) return;
        showError();
        const result = await request('revoke_api_key', { id });
        if (!result.success) return showError(result.error);

        renderKeys(list, result.keys);
        showToast(`Schlüssel „${name}“ widerrufen`, 'success');
    };

    // onclick statt addEventListener: Der Dialog baut die Liste bei Bedarf im selben Element neu auf
    container.onclick = (event) => {
        const button = event.target.closest('[data-api-key-action]');
        if (!button) return;
        if (button.dataset.apiKeyAction === 'create') void create();
        if (button.dataset.apiKeyAction === 'copy') void copy(container.querySelector('#' + button.dataset.copy));
        if (button.dataset.apiKeyAction === 'revoke') void revoke(button.dataset.id, button.dataset.name);
    };
    nameInput.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        void create();
    });

    const result = await request('get_api_keys');
    if (result.success) {
        renderKeys(list, result.keys);
    } else {
        list.replaceChildren();
        showError(result.error);
    }
}

async function request(action, data = {}) {
    try {
        return await V2Api.post(action, data);
    } catch (error) {
        console.error('[ApiKeys]', action, error);
        return { success: false, error: 'Netzwerkfehler' };
    }
}

function renderKeys(list, keys) {
    if (keys.length === 0) {
        list.replaceChildren(element('li', 'v2-hint', 'Noch kein Schlüssel angelegt'));
        return;
    }

    list.replaceChildren(...keys.map((key) => {
        const item = element('li', 'v2-api-key');
        item.dataset.keyId = key.id;

        const text = element('div');
        text.append(
            element('div', 'v2-api-key__name', key.name),
            element('div', 'v2-hint', [
                `endet auf ${key.hint}`,
                `angelegt am ${formatDate(key.created)} von ${key.createdBy}`,
                key.lastUsed ? `zuletzt benutzt am ${formatDate(key.lastUsed)}` : 'noch nicht benutzt'
            ].join(' · '))
        );

        const button = element('button', 'v2-btn v2-btn-secondary v2-btn-small', 'Widerrufen');
        button.type = 'button';
        button.setAttribute('aria-label', `Schlüssel „${key.name}“ widerrufen`);
        Object.assign(button.dataset, { apiKeyAction: 'revoke', id: key.id, name: key.name });

        item.append(text, button);
        return item;
    }));
}

function renderNewKey(container, { key, token }) {
    container.innerHTML = `
        <label class="v2-label" for="v2ApiKeyToken"></label>
        <div class="v2-admin-invite">
            <input type="text" class="v2-input" id="v2ApiKeyToken" readonly style="flex:1">
            <button type="button" class="v2-btn v2-btn-primary v2-btn-small" data-api-key-action="copy" data-copy="v2ApiKeyToken">Kopieren</button>
        </div>
        <small class="v2-hint">Jetzt kopieren: Aus Sicherheitsgründen wird der Schlüssel nur dieses eine Mal angezeigt. Wer ihn kennt, kann die Website bearbeiten und veröffentlichen.</small>`;
    container.querySelector('label').textContent = `Schlüssel „${key.name}“`;

    const input = container.querySelector('input');
    input.value = token;
    input.focus();
    input.select();
}

async function copy(input) {
    try {
        await navigator.clipboard.writeText(input.value);
        showToast('Kopiert', 'success');
    } catch {
        // Ohne HTTPS gibt es keine Zwischenablage-API
        input.focus();
        input.select();
        showToast('Bitte mit Strg+C kopieren', 'info');
    }
}

function formatDate(value) {
    return new Date(value).toLocaleString('de-DE', { dateStyle: 'medium', timeStyle: 'short' });
}

function element(tag, className = '', text = '') {
    const node = document.createElement(tag);
    if (className) node.className = className;
    node.textContent = text;
    return node;
}
