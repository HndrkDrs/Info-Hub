/**
 * V2 State Manager - Zentraler State für den WYSIWYG Editor
 * 
 * Single Source of Truth für:
 * - Tile-Daten (raw JSON)
 * - Gerenderte Abschnitts-HTML (vom Server)
 * - Settings
 * - Editor-State (selected tile, dirty, etc.)
 * 
 * Events:
 * - state:tiles-changed     → Tiles, gerenderter Inhalt oder geöffnete Seite wurden geändert
 * - state:pages-changed     → Seitenliste wurde geändert
 * - state:selection-changed  → Andere Tile ausgewählt
 * - state:settings-changed   → Settings geändert
 * - state:dirty-changed      → Dirty-Status geändert
 */

const V2State = (function() {
    'use strict';

    function getConfig() {
        return globalThis.V2_CONFIG || {};
    }
    
    // === Private State ===
    let _tiles = [];              // Kacheln aller Seiten. Raw tile data [{id, type, position, size, style, data, ...}]
    let _pages = [];              // Unterseiten in Baumreihenfolge
    let _pageId = null;           // geöffnete Seite, null = Startseite
    let _renderedSections = [];   // [{id, html, markerTileId, tileIds, visible, ...}]
    let _settings = {};        // Site settings
    let _tileTypes = {};       // Tile type metadata
    let _selectedTileId = null;
    let _isDirty = false;
    
    // === Event System ===
    const _listeners = {};
    
    function on(event, callback) {
        if (!_listeners[event]) _listeners[event] = [];
        _listeners[event].push(callback);
    }
    
    function off(event, callback) {
        if (!_listeners[event]) return;
        _listeners[event] = _listeners[event].filter(cb => cb !== callback);
    }
    
    function emit(event, data) {
        if (getConfig().debugMode) {
            console.log(`[State] ${event}`, data);
        }
        if (_listeners[event]) {
            _listeners[event].forEach(cb => {
                try { cb(data); } catch(e) { console.error(`[State] Event handler error:`, e); }
            });
        }
    }
    
    // === Initialization ===
    function init(config) {
        _tiles = config.tiles || [];
        _pages = config.pages || [];
        _pageId = config.pageId || null;
        _renderedSections = config.renderedSections || [];
        _settings = config.settings || {};
        _tileTypes = config.tileTypes || {};
        _selectedTileId = null;
        _isDirty = false;
        
        if (getConfig().debugMode) {
            console.log(`[State] Initialized: ${_tiles.length} tiles, ${Object.keys(_tileTypes).length} types`);
        }
    }
    
    // === Tiles ===
    
    /**
     * Kacheln der geöffneten Seite, in derselben Reihenfolge wie im Canvas.
     */
    function getTiles() {
        return _tiles.filter(isOnCurrentPage);
    }
    
    function getAllTiles() {
        return _tiles;
    }
    
    function isOnCurrentPage(tile) {
        return (tile.pageId || null) === _pageId;
    }
    
    function getRenderedSections() {
        return _renderedSections;
    }
    
    function getTileById(id) {
        return _tiles.find(t => t.id === id) || null;
    }
    
    /**
     * Aktualisiert Tiles, gerendertes HTML und geöffnete Seite nach Server-Response
     *
     * @param {string|null} [pageId] Seite, zu der renderedSections gehören; ohne Angabe unverändert
     */
    function setTiles(rawTiles, renderedSections, pageId = _pageId) {
        _tiles = rawTiles;
        _pageId = pageId;
        if (renderedSections) {
            _renderedSections = renderedSections;
        }
        emit('state:tiles-changed', { tiles: _tiles, sections: _renderedSections });
    }
    
    // === Pages ===
    
    function getPages() {
        return _pages;
    }
    
    function setPages(pages) {
        _pages = pages;
        emit('state:pages-changed', { pages: _pages });
    }
    
    function getPageId() {
        return _pageId;
    }
    
    // === Selection ===
    
    function getSelectedTileId() {
        return _selectedTileId;
    }
    
    function selectTile(id) {
        // Eine Kachel, die der Canvas nicht zeigt, ließe sich sonst unsichtbar bearbeiten oder löschen
        if (_selectedTileId === id || !getTiles().some((tile) => tile.id === id)) return;
        _selectedTileId = id;
        emit('state:selection-changed', { selectedId: id, tile: getTileById(id) });
    }
    
    function deselectAll() {
        if (_selectedTileId === null) return;
        _selectedTileId = null;
        emit('state:selection-changed', { selectedId: null });
    }
    
    // === Settings ===
    
    function getSettings() {
        return _settings;
    }
    
    function setSettings(newSettings) {
        _settings = newSettings;
        emit('state:settings-changed', { settings: _settings });
    }
    
    // === Tile Types ===
    
    function getTileTypes() {
        return _tileTypes;
    }
    
    // === Dirty State ===
    
    function isDirty() {
        return _isDirty;
    }
    
    function setDirty(dirty) {
        if (_isDirty === dirty) return;
        _isDirty = dirty;
        emit('state:dirty-changed', { dirty: _isDirty });
    }
    
    // === Public API ===
    return {
        init,
        on, off, emit,
        // Tiles
        getTiles, getAllTiles, getRenderedSections,
        getTileById,
        setTiles,
        // Pages
        getPages, setPages, getPageId,
        // Selection
        getSelectedTileId, selectTile, deselectAll,
        // Settings
        getSettings, setSettings,
        // Tile Types
        getTileTypes,
        // Dirty
        isDirty, setDirty
    };
})();

export { V2State };
export default V2State;
