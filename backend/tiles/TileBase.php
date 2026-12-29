<?php
/**
 * TileBase - Abstrakte Basis-Klasse für alle Tile-Typen
 *
 * NEUE TILE-TYPEN:
 * 1. Neue Datei erstellen: XyzTile.php
 * 2. Von TileBase erben
 * 3. Abstrakte Methoden implementieren, getFieldMeta() für das Editor-Formular
 * 4. Optional: Icon, Startwerte, Layout-Verhalten über die Metadaten-Methoden unten
 * 5. Optional: XyzTile.css und/oder XyzTile.js erstellen
 * 6. Fertig! TileRegistry findet die Klasse automatisch (Typ = Klassenname ohne "Tile", klein)
 *
 * Alles, was Editor und Generator über einen Typ wissen müssen, kommt aus dieser Klasse.
 * Editor-Code (assets/js/v2) enthält keine Typ-Listen.
 *
 * MODULARE CSS/JS:
 * - Lege XyzTile.css neben XyzTile.php für tile-spezifisches CSS
 * - Lege XyzTile.js neben XyzTile.php für tile-spezifisches JavaScript
 * - Diese werden automatisch beim Generieren der Seite eingebunden
 */

abstract class TileBase {

    /**
     * Gibt den Anzeigenamen des Tile-Typs zurück
     */
    abstract public function getName(): string;

    /**
     * Gibt die Beschreibung des Tile-Typs zurück
     */
    abstract public function getDescription(): string;

    /**
     * Definiert welche Felder dieser Tile-Typ verwendet
     *
     * @return array Liste der Feldnamen
     */
    public function getFields(): array {
        $fieldMeta = $this->getFieldMeta();
        return $fieldMeta !== [] ? array_keys($fieldMeta) : [];
    }

    /**
     * Validiert die Tile-Daten
     *
     * @param array $data Die zu validierenden Daten
     * @return array Leeres Array wenn OK, sonst Fehlermeldungen
     */
    abstract public function validate(array $data): array;

    /**
     * Rendert die Tile als HTML
     *
     * @param array $data Tile-Daten
     * @return string HTML-Output
     */
    abstract public function render(array $data): string;

    /**
     * Ergänzt vor dem Rendern Werte, die von den Seiten der Website abhängen (z.B. Adresse einer Zielseite).
     *
     * Berechnete Werte müssen gleichnamige gespeicherte Werte überschreiben.
     *
     * @return array|null Daten für render(); null = Kachel nicht veröffentlichen. Der Editor zeigt sie
     *                    trotzdem und ruft render() dann mit den gespeicherten Daten auf.
     */
    public function prepareData(array $data, PageService $pages): ?array {
        return $data;
    }

    /**
     * Lädt tile-spezifisches CSS aus XyzTile.css
     *
     * @return string CSS-Code oder leer wenn keine Datei existiert
     */
    public function getCSS(): string {
        $cssFile = __DIR__ . '/' . static::class . '.css';
        if (file_exists($cssFile)) {
            return "/* " . static::class . " */\n" . file_get_contents($cssFile) . "\n";
        }
        return '';
    }

    /**
     * Lädt tile-spezifisches JavaScript aus XyzTile.js
     *
     * @return string JavaScript-Code oder leer wenn keine Datei existiert
     */
    public function getJS(): string {
        $jsFile = __DIR__ . '/' . static::class . '.js';
        if (file_exists($jsFile)) {
            return "// === " . static::class . " ===\n" . file_get_contents($jsFile) . "\n";
        }
        return '';
    }

    /**
     * Gibt den Namen einer Init-Funktion zurück, die bei DOMContentLoaded aufgerufen werden soll
     *
     * @return string|null Funktionsname oder null
     */
    public function getInitFunction(): ?string {
        return null;
    }

    /**
     * HTML, das einmal pro Seite am Ende von <body> stehen muss (z.B. Lightbox-Container).
     */
    public function getPageMarkup(): string {
        return '';
    }

    /**
     * Zusätzliche CSS-Klassen für den Tile-Wrapper, abhängig von den Daten.
     *
     * @return string[]
     */
    public function getWrapperClasses(array $data): array {
        return [];
    }

    /**
     * Icon in der Typ-Auswahl des Editors.
     */
    public function getIcon(): string {
        return '📦';
    }

    /**
     * Layout-Kachel: spannt immer die volle Zeile, Größe und Stil sind nicht wählbar.
     */
    public function isFullWidth(): bool {
        return false;
    }

    /**
     * Ob die Editor-Toolbar eine Farbauswahl zeigt (Farbschema bzw. bei Abschnitten der Hintergrund).
     */
    public function hasColorOption(): bool {
        return true;
    }

    /**
     * Startwerte für eine neu eingefügte Kachel (zusätzlich zum generischen Titel).
     *
     * Bleibt danach ein Pflichtfeld leer, öffnet der Editor zuerst das Formular,
     * statt die Kachel direkt zu speichern.
     */
    public function getDefaultData(): array {
        return [];
    }

    /**
     * Standardgröße und -stil neuer Kacheln.
     *
     * @return array{size: string, style: string}
     */
    final public function getDefaultLayout(): array {
        return $this->isFullWidth()
            ? ['size' => 'full', 'style' => 'flat']
            : ['size' => 'medium', 'style' => 'card'];
    }

    /**
     * Vollständige Typ-Beschreibung für den Editor (V2_CONFIG.tileTypes, get_tile_types).
     */
    final public function getEditorDefinition(): array {
        $fieldMeta = $this->getFieldMeta();

        return [
            'name' => $this->getName(),
            'description' => $this->getDescription(),
            'icon' => $this->getIcon(),
            'fields' => $fieldMeta !== [] ? array_keys($fieldMeta) : $this->getFields(),
            'fieldMeta' => $fieldMeta,
            'defaultData' => $this->getDefaultData(),
            'defaultLayout' => $this->getDefaultLayout(),
            'fullWidth' => $this->isFullWidth(),
            'colorOption' => $this->hasColorOption(),
            'hasCSS' => $this->getCSS() !== '',
            'hasJS' => $this->getJS() !== '',
            'initFunction' => $this->getInitFunction(),
        ];
    }

    /**
     * Hilfsmethode: HTML escapen
     */
    protected function esc(string $value): string {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Hilfsmethode: URL validieren
     */
    protected function isValidUrl(string $url): bool {
        return filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    /**
     * Hilfsmethode: Sichere href-Ausgabe (blockiert javascript: etc.)
     * Erlaubt nur http(s) und relative Pfade
     */
    protected function safeHref(string $url): string {
        $url = trim($url);
        // Nur http(s):// und relative Pfade (/...) erlauben
        if (preg_match('#^https?://#i', $url) || preg_match('#^/[a-zA-Z0-9]#', $url)) {
            return $this->esc($url);
        }
        return '#';
    }

    /**
     * Hilfsmethode: Relativen Pfad validieren
     */
    protected function isValidPath(string $path): bool {
        // Erlaubt relative Pfade beginnend mit /
        return preg_match('/^\/[a-zA-Z0-9_\-\/\.]+$/', $path) === 1;
    }

    /**
     * Hilfsmethode: Dateiendung prüfen
     */
    protected function hasAllowedExtension(string $path, array $allowedExts): bool {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return in_array($ext, $allowedExts);
    }

    /**
     * Feld-Metadaten für das Editor-Formular.
     *
     * Pro Feld:
     * - type: text|textarea|checkbox|select|url|email|tel|date|time|number|color|range|image|file|page
     *   (page: Auswahl einer Seite, Wert für PageService::resolveTarget())
     * - label, required, default, placeholder, hint
     * - options (select): ['wert' => 'Anzeigetext']
     * - min, max, step, unit (number/range); accept, mediaType, uploadAction (image/file)
     * - group: Fieldset im Formular (options, style, advanced, sections, ...)
     * - visibleWhen: ['feld' => erwarteterWert, ...] - Feld nur zeigen, wenn alle Bedingungen
     *   gelten. Checkboxen vergleichen mit true/false, ein Array erlaubt mehrere Werte.
     *   Ist ein referenziertes Feld selbst ausgeblendet, ist dieses Feld es auch.
     * - panel (nur checkbox): ['fields' => [...], 'modifier' => 'name'] - fasst die Checkbox
     *   und die genannten Felder zu einem Panel zusammen, das bei aktivierter Checkbox hervorgehoben ist.
     *
     * @return array<string, array<string, mixed>>
     */
    public function getFieldMeta(): array {
        return [];
    }
}
