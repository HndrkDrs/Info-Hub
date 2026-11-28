/**
 * V2 API Client - Kommunikation mit dem Backend
 * 
 * Wrapper um fetch() mit CSRF-Token. Alle API-Calls gehen über endpoints.php.
 *
 * Antwort-Vertrag: Jede JSON-Antwort wird zurückgegeben, auch bei 4xx/5xx, denn
 * Fehler kommen immer als { success: false, error: '...' } (ggf. zusätzlich errors[]).
 * Aufrufer prüfen result.success. Geworfen wird nur, wenn keine JSON-Antwort kam
 * (Netzwerkfehler, PHP-Fatal o.ä.).
 */

const V2Api = (function() {
    'use strict';

    function getConfig() {
        return globalThis.V2_CONFIG || {};
    }
    
    function getApiUrl() {
        return getConfig().apiUrl;
    }
    
    function getCsrfToken() {
        return getConfig().csrfToken;
    }
    
    /**
     * Gibt die JSON-Antwort zurück (auch bei Fehlerstatus) oder wirft, wenn keine kam.
     */
    async function parseJsonResponse(res) {
        const contentType = res.headers.get('Content-Type') || '';
        if (contentType.includes('application/json')) {
            return await res.json();
        }

        throw new Error(`API Error ${res.status}: ${res.statusText}`);
    }

    /**
     * GET-Request an die API
     */
    async function get(action, params = {}) {
        const url = new URL(getApiUrl(), window.location.href);
        url.searchParams.set('action', action);
        Object.entries(params).forEach(([k, v]) => url.searchParams.set(k, v));

        const res = await fetch(url.toString(), {
            credentials: 'same-origin'
        });

        // get_canvas_css und get_canvas_js liefern kein JSON
        const contentType = res.headers.get('Content-Type') || '';
        if (res.ok && (contentType.includes('text/css') || contentType.includes('javascript'))) {
            return await res.text();
        }

        return await parseJsonResponse(res);
    }
    
    /**
     * POST-Request an die API (mit CSRF)
     */
    async function post(action, data = {}) {
        const formData = new FormData();
        formData.append('action', action);
        formData.append('csrf_token', getCsrfToken());
        
        // Alle Daten als FormData-Felder
        Object.entries(data).forEach(([key, value]) => {
            if (value instanceof File) {
                formData.append(key, value);
            } else if (typeof value === 'object') {
                formData.append(key, JSON.stringify(value));
            } else {
                formData.append(key, String(value));
            }
        });
        
        const res = await fetch(getApiUrl(), {
            method: 'POST',
            credentials: 'same-origin',
            body: formData
        });

        return await parseJsonResponse(res);
    }
    
    // === Tile Operations ===
    
    /**
     * Alle Tiles laden (raw data)
     */
    async function getTiles() {
        return await get('get_tiles');
    }
    
    /**
     * Canvas-Layout als gerenderte Abschnittsfragmente laden.
     */
    async function renderCanvasLayout() {
        return await get('render_canvas_layout');
    }
    
    /**
     * Eine Tile als HTML rendern (Preview während Editing)
     */
    async function renderTile(tileData) {
        const res = await fetch(getApiUrl(), {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': getCsrfToken()
            },
            body: JSON.stringify({
                action: 'render_tile_html',
                tile: tileData
            })
        });
        
        // Fallback: render_tile_html ist POST mit JSON body,
        // aber endpoints.php liest action aus POST oder GET
        if (!res.ok) {
            throw new Error(`Render failed: ${res.status}`);
        }
        
        return await res.json();
    }
    
    /**
     * Tile speichern (neu oder update)
     */
    async function saveTile(tileData) {
        return await post('save_tile', { tile: tileData });
    }
    
    /**
     * Tile löschen
     */
    async function deleteTile(id) {
        return await post('delete_tile', { id: id });
    }
    
    /**
     * Positionen aktualisieren (nach Drag & Drop oder Move Up/Down)
     */
    async function updatePositions(positions) {
        return await post('update_positions', { positions: positions });
    }
    
    // === Settings ===
    
    async function getSettings() {
        return await get('get_settings');
    }
    
    async function saveSettings(settingsData) {
        return await post('save_settings', { settings: settingsData });
    }
    
    // === Uploads ===
    
    async function uploadImage(file) {
        return await post('upload_image', { file });
    }

    async function uploadDownload(file) {
        return await post('upload_download', { file });
    }

    async function uploadHeader(file) {
        return await post('upload_header', { file });
    }

    async function uploadBackground(file) {
        return await post('upload_background', { file });
    }

    async function listFiles(type) {
        return await get('list_files', { type: type });
    }
    
    // === Generator ===
    
    async function publish() {
        return await post('generate');
    }

    async function quickRestoreLastPublish() {
        return await post('quick_restore_last_publish');
    }
    
    async function preview() {
        // Preview gibt HTML zurück, kein JSON
        const url = new URL(getApiUrl(), window.location.href);
        url.searchParams.set('action', 'preview');
        
        const res = await fetch(url.toString(), {
            credentials: 'same-origin'
        });
        
        return await res.text();
    }
    
    // === Session ===
    
    async function extendSession() {
        return await post('extend_session');
    }
    
    // === Public API ===
    return {
        get, post,
        getTiles, renderCanvasLayout, renderTile,
        saveTile, deleteTile, updatePositions,
        getSettings, saveSettings,
        uploadImage, uploadDownload, uploadHeader, uploadBackground, listFiles,
        publish, preview, quickRestoreLastPublish,
        extendSession
    };
})();

export { V2Api };
export default V2Api;
