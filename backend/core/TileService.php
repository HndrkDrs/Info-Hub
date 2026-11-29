<?php
/**
 * TileService - Business Logic für Tile-Verwaltung
 * 
 * CRUD-Operationen für Tiles.
 * Nutzt StorageService für Persistenz und Tile-Registry für Validierung.
 */

require_once __DIR__ . '/LogService.php';
require_once __DIR__ . '/StorageService.php';
require_once __DIR__ . '/TileRegistry.php';

class TileService {
    
    private StorageService $storage;
    private TileRegistry $tileRegistry;
    
    public function __construct(?TileRegistry $tileRegistry = null, ?StorageService $storage = null) {
        $this->storage = $storage ?? new StorageService('tiles.json');
        $this->tileRegistry = $tileRegistry ?? TileRegistry::shared();
    }
    
    /**
     * Gibt alle Tiles zurück (sortiert nach Position, bei Gleichheit nach ID)
     * 
     * @return array Liste aller Tiles
     */
    public function getTiles(): array {
        $tiles = $this->storage->read();
        $this->sortTiles($tiles);
        
        return $tiles;
    }
    
    /**
     * Gibt eine einzelne Tile zurück
     * 
     * @param string $id Tile-ID
     * @return array|null Tile oder null wenn nicht gefunden
     */
    public function getTile(string $id): ?array {
        $tiles = $this->storage->read();
        
        foreach ($tiles as $tile) {
            if ($tile['id'] === $id) {
                return $tile;
            }
        }
        
        return null;
    }
    
    /**
     * Speichert eine Tile (neu oder Update)
     * 
     * @param array $tileData Tile-Daten mit 'type', 'position', 'size', 'style', 'data'
     * @return array ['success' => bool, 'tile' => array] oder ['errors' => array]
     */
    public function saveTile(array $tileData): array {
        LogService::info('TileService', 'Saving tile', ['id' => $tileData['id'] ?? 'new']);
        
        // 1. Pflichtfelder prüfen
        if (empty($tileData['type'])) {
            return ['success' => false, 'errors' => ['Tile-Typ erforderlich']];
        }
        
        // 2. Tile-Typ validieren
        $type = $tileData['type'];
        if (!$this->tileRegistry->has($type)) {
            return ['success' => false, 'errors' => ["Unbekannter Tile-Typ: $type"]];
        }
        
        // 3. Tile-spezifische Validierung
        $tileInstance = $this->tileRegistry->create($type);
        if ($tileInstance === null) {
            return ['success' => false, 'errors' => ["Unbekannter Tile-Typ: $type"]];
        }

        $errors = $tileInstance->validate($tileData['data'] ?? []);
        
        if (!empty($errors)) {
            LogService::warning('TileService', 'Validation failed', ['errors' => $errors]);
            return ['success' => false, 'errors' => $errors];
        }
        
        // 4. ID generieren oder beibehalten
        $isNew = empty($tileData['id']);
        $tileData['id'] = $tileData['id'] ?? 'tile_' . time() . '_' . bin2hex(random_bytes(4));
        
        // 5. Defaults setzen
        $tileData['position'] = (int)($tileData['position'] ?? 10);
        $defaultLayout = $tileInstance->getDefaultLayout();
        $tileData['size'] = $tileData['size'] ?? $defaultLayout['size'];
        $tileData['style'] = $tileData['style'] ?? $defaultLayout['style'];
        $tileData['updated'] = date('c');
        
        if ($isNew) {
            $tileData['created'] = date('c');
        }
        
        // 6. Speichern
        $tiles = $this->storage->read();
        
        if ($isNew) {
            $tiles[] = $tileData;
        } else {
            // Existierende Tile aktualisieren
            $found = false;
            foreach ($tiles as $i => $existing) {
                if ($existing['id'] === $tileData['id']) {
                    $tileData['created'] = $existing['created'] ?? date('c');
                    $tiles[$i] = $tileData;
                    $found = true;
                    break;
                }
            }
            
            if (!$found) {
                $tiles[] = $tileData;
            }
        }
        
        // 7. Sortieren
        $this->sortTiles($tiles);
        
        // 8. Speichern
        if (!$this->storage->write($tiles)) {
            LogService::error('TileService', 'Failed to save tiles');
            return ['success' => false, 'errors' => ['Speichern fehlgeschlagen']];
        }
        
        LogService::success('TileService', 'Tile saved', ['id' => $tileData['id'], 'new' => $isNew]);
        
        return ['success' => true, 'tile' => $tileData];
    }
    
    /**
     * Löscht eine Tile
     * 
     * @param string $id Tile-ID
     * @return array ['success' => bool]
     */
    public function deleteTile(string $id): array {
        LogService::info('TileService', 'Deleting tile', ['id' => $id]);
        
        $tiles = $this->storage->read();
        $originalCount = count($tiles);
        
        $tiles = array_filter($tiles, fn($tile) => $tile['id'] !== $id);
        $tiles = array_values($tiles);  // Reindex
        
        if (count($tiles) === $originalCount) {
            return ['success' => false, 'error' => 'Tile nicht gefunden'];
        }
        
        if (!$this->storage->write($tiles)) {
            LogService::error('TileService', 'Failed to delete tile', ['id' => $id]);
            return ['success' => false, 'error' => 'Löschen fehlgeschlagen'];
        }
        
        LogService::success('TileService', 'Tile deleted', ['id' => $id]);
        
        return ['success' => true];
    }
    
    /**
     * Aktualisiert die Positionen mehrerer Tiles (für Drag & Drop)
     * 
     * @param array $positions Array von ['id' => string, 'position' => int]
     * @return array ['success' => bool]
     */
    public function updatePositions(array $positions): array {
        $tiles = $this->storage->read();
        
        foreach ($positions as $update) {
            foreach ($tiles as &$tile) {
                if ($tile['id'] === $update['id']) {
                    $tile['position'] = (int)$update['position'];
                    $tile['updated'] = date('c');
                    break;
                }
            }
        }
        
        // Sortieren
        $this->sortTiles($tiles);
        
        if (!$this->storage->write($tiles)) {
            return ['success' => false, 'error' => 'Speichern fehlgeschlagen'];
        }
        
        LogService::info('TileService', 'Positions updated', ['count' => count($positions)]);
        
        return ['success' => true];
    }
    
    /**
     * Sortiert Tiles nach Position (aufsteigend), bei Gleichheit nach ID
     */
    private function sortTiles(array &$tiles): void {
        usort($tiles, function($a, $b) {
            $posA = $a['position'] ?? 0;
            $posB = $b['position'] ?? 0;
            if ($posA === $posB) {
                return ($a['id'] ?? '') <=> ($b['id'] ?? '');
            }
            return $posA <=> $posB;
        });
    }

    /**
     * Gibt alle Tile-Typen mit ihrer Editor-Beschreibung zurück
     * (Name, Icon, Felder, fieldMeta, Startwerte, Layout-Verhalten).
     *
     * @return array<string, array<string, mixed>> ['type' => TileBase::getEditorDefinition()]
     */
    public function getAvailableTypesWithMeta(): array {
        $types = [];

        foreach ($this->tileRegistry->all() as $type => $class) {
            $types[$type] = (new $class())->getEditorDefinition();
        }

        return $types;
    }
}
