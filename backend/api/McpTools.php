<?php

/**
 * McpTools - Werkzeuge, die der MCP-Server KI-Assistenten anbietet.
 *
 * Bewusst nicht enthalten: Admins, Schluessel, Einstellungen aendern, Dateien loeschen, Backups wiederherstellen.
 *
 * Vor Aenderungen entsteht ein Backup (backupBeforeChange()). Alle Aenderungen betreffen nur den Editor-Stand,
 * erst "publish" schaltet sie live.
 */
final class McpTools {

    public const INSTRUCTIONS = <<<'TEXT'
        Bearbeitet eine Info-Hub-Website. Sie besteht aus Kacheln, die auf der Startseite oder auf Unterseiten liegen.
        Lies zuerst mit list_pages und list_tiles, was es gibt. save_tile und save_page ändern nur die Felder, die du angibst.
        Sieh dir das Ergebnis mit preview_page an, bei neuen Seiten auch auf dem Handy.
        Änderungen sind zunächst nur im Editor und in der Vorschau sichtbar. publish schaltet den gesamten aktuellen Stand live, auch Änderungen anderer Personen: Rufe es nur auf, wenn die Person es ausdrücklich möchte.
        Ein offener Editor zeigt deine Änderungen erst nach dem Neuladen.
        TEXT;

    /** So lange gelten Aenderungen als zusammengehoerige Serie mit einem gemeinsamen Backup davor. */
    private const SERIES_SECONDS = 1800;

    /** Eintrag im Ergebnis eines Werkzeugs, der als Bild statt als Text in die Antwort geht */
    private const IMAGES = '@images';

    private const SIZES = ['small', 'medium', 'large', 'full'];
    private const STYLES = ['card', 'flat'];
    private const COLOR_SCHEMES = ['default', 'white', 'accent1', 'accent2', 'accent3'];

    private AppContainer $container;
    /** @var array<string, array<string, mixed>>|null */
    private ?array $tools = null;

    public function __construct(AppContainer $container) {
        $this->container = $container;
    }

    public function has(string $name): bool {
        return isset($this->tools()[$name]);
    }

    /**
     * @return array<int, array<string, mixed>> Beschreibungen fuer tools/list
     */
    public function definitions(): array {
        $definitions = [];
        foreach ($this->tools() as $name => $tool) {
            $schema = $tool['input'];
            $schema['properties'] = (object) $schema['properties'];
            $definitions[] = [
                'name' => $name,
                'title' => $tool['title'],
                'description' => $tool['description'],
                'inputSchema' => $schema,
                'annotations' => [
                    'readOnlyHint' => $tool['kind'] === 'read',
                    'destructiveHint' => $tool['kind'] === 'destructive',
                    'openWorldHint' => in_array($name, ['publish', 'preview_page'], true),
                ],
            ];
        }

        return $definitions;
    }

    /**
     * @param array<string, mixed> $key Schluessel, mit dem der Aufruf angemeldet ist
     * @return array{0: bool, 1: array<int, array<string, string>>} [ist Fehler, Inhalte der Antwort]
     */
    public function call(string $name, mixed $arguments, array $key): array {
        $tool = $this->tools()[$name];

        try {
            $errors = JsonSchema::errors($arguments, $tool['input']);
            if ($errors !== []) {
                throw new InvalidArgumentException(implode("\n", $errors));
            }

            $run = fn(): array => $tool['run']($arguments, $key);
            // Eine KI ruft Werkzeuge gern gleichzeitig auf, und im Editor kann jemand mitarbeiten.
            $result = $tool['kind'] === 'read' ? $run() : FileLock::run('content', $run);
        } catch (InvalidArgumentException $e) {
            return [true, [$this->text($e->getMessage())]];
        } catch (Throwable $e) {
            LogService::error('MCP', get_class($e), ['tool' => $name, 'message' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()]);
            return [true, [$this->text('Interner Fehler, Details stehen im Log der Website')]];
        }

        if ($tool['kind'] !== 'read') {
            LogService::info('MCP', 'Tool called', ['key' => $key['name'], 'keyId' => $key['id'], 'tool' => $name, 'result' => array_filter($result, 'is_scalar')]);
        }

        $images = $result[self::IMAGES] ?? [];
        unset($result[self::IMAGES]);

        return [false, [$this->text(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)), ...$images]];
    }

    private function text(string $text): array {
        return ['type' => 'text', 'text' => $text];
    }

    // ===== Beschreibungen =====

    private function tools(): array {
        return $this->tools ??= $this->describeTools();
    }

    private function describeTools(): array {
        $string = static fn(string $description): array => ['type' => 'string', 'description' => $description];
        $boolean = static fn(string $description): array => ['type' => 'boolean', 'description' => $description];
        $enum = static fn(array $values, string $description): array => ['type' => 'string', 'enum' => $values, 'description' => $description];
        $object = static fn(array $properties, array $required = []): array => ['type' => 'object', 'properties' => $properties]
            + ($required === [] ? [] : ['required' => $required]) + ['additionalProperties' => false];
        $time = ['type' => 'string', 'pattern' => '^(\d{4}-\d{2}-\d{2}T\d{2}:\d{2})?$', 'description' => 'Ortszeit JJJJ-MM-TTTHH:MM, leer = keine Grenze'];

        $page = $string('Seiten-ID aus list_pages, "start" für die Startseite');
        $tileIds = ['type' => 'array', 'items' => ['type' => 'string'], 'minItems' => 1, 'description' => 'Kachel-IDs aus list_tiles'];
        $visible = $boolean('false = ausgeblendet, wird nicht veröffentlicht');
        $schedule = ['description' => 'Zeitgesteuert ein- und ausblenden'] + $object(['showFrom' => $time, 'showUntil' => $time]);

        $types = array_keys($this->container->tileRegistry()->all());
        $typeSummaries = array_map(fn(string $type): string => "$type: " . TileDataSchema::summary($this->container->tileRegistry()->create($type)), $types);

        return [
            'get_settings' => [
                'title' => 'Einstellungen lesen',
                'description' => 'Titel, Footer, Farben, Layout und Rechtstexte der Website, dazu Adressen von Website und Editor.',
                'kind' => 'read',
                'input' => $object([]),
                'run' => fn(): array => $this->getSettings(),
            ],
            'list_pages' => [
                'title' => 'Seiten auflisten',
                'description' => 'Alle Seiten in Baumreihenfolge. Die Startseite hat die ID "start".',
                'kind' => 'read',
                'input' => $object([]),
                'run' => fn(): array => ['pages' => array_merge(
                    [['id' => PageService::HOME_TARGET, 'title' => SiteLayout::HOME_LABEL]],
                    array_map([$this, 'presentPage'], $this->container->pageService()->getPages())
                )],
            ],
            'list_tiles' => [
                'title' => 'Kacheln auflisten',
                'description' => 'Kacheln mit allen Inhalten in ihrer Reihenfolge, von einer Seite oder ohne Angabe von allen. '
                    . 'Eine Kachel vom Typ section beginnt einen Abschnitt, der bis zur nächsten section reicht.',
                'kind' => 'read',
                'input' => $object(['page' => $page]),
                'run' => fn(array $input): array => $this->listTiles($input),
            ],
            'get_tile_types' => [
                'title' => 'Kachel-Typen beschreiben',
                'description' => 'Genaue Felder der Kachel-Typen mit Bedeutung, erlaubten Werten und Vorgaben. Hilft vor save_tile bei einem Typ, den du noch nicht kennst.',
                'kind' => 'read',
                'input' => $object(['type' => $enum($types, 'Nur diesen Typ beschreiben')]),
                'run' => fn(array $input): array => ['types' => $this->describeTypes(isset($input['type']) ? [$input['type']] : $types)],
            ],
            'list_media' => [
                'title' => 'Dateien auflisten',
                'description' => 'Hochgeladene Dateien, neueste zuerst. Den Pfad in Feldern wie image oder file eintragen.',
                'kind' => 'read',
                'input' => $object(['type' => $enum(['images', 'downloads', 'backgrounds', 'header'], 'Standard: images')]),
                'run' => fn(array $input): array => ['files' => array_map(static fn(array $file): array => [
                    'path' => $file['path'],
                    'bytes' => $file['size'],
                    'modified' => date('c', $file['modified']),
                ], $this->container->uploadService()->listFiles($input['type'] ?? 'images'))],
            ],
            'preview_page' => [
                'title' => 'Vorschau ansehen',
                'description' => 'Zeigt eine Seite als Bild, so wie sie nach dem Veröffentlichen aussähe. Für mehrere Seiten nacheinander aufrufen. '
                    . 'Unter dem Bild steht, der wievielte Ausschnitt der Seite es ist. '
                    . 'Die Adresse in der Antwort öffnet dieselbe Vorschau 15 Minuten lang ohne Login, auch für die Person.',
                'kind' => 'read',
                'input' => $object([
                    'page' => $string('Seiten-ID aus list_pages, Standard: "start"'),
                    'device' => $enum(array_keys(PreviewService::VIEWS), 'Ansicht am Computer (Standard) oder auf dem Handy'),
                    'part' => ['type' => 'integer', 'minimum' => 1, 'description' => 'Ausschnitt langer Seiten, von oben gezählt. Standard: 1'],
                ]),
                'run' => fn(array $input, array $key): array => $this->previewPage($input, $key),
            ],
            'save_tile' => [
                'title' => 'Kachel anlegen oder ändern',
                'description' => 'Ohne id entsteht eine neue Kachel am Ende der Seite (type und data nötig). Mit id ändern sich nur die angegebenen Felder, auch innerhalb von data.',
                'kind' => 'write',
                'input' => $object([
                    'id' => $string('Kachel-ID, weglassen für eine neue Kachel'),
                    'type' => $enum($types, 'Nur beim Anlegen, der Typ lässt sich nicht ändern'),
                    'page' => $string('Nur beim Anlegen: Seiten-ID oder "start" (Standard). Zum Verschieben gibt es move_tiles'),
                    'size' => $enum(self::SIZES, 'Breite: ein Viertel, die Hälfte, drei Viertel oder die ganze Zeile. Standard: medium'),
                    'style' => $enum(self::STYLES, 'card = mit Rahmen und Schatten (Standard), flat = ohne'),
                    'colorScheme' => $enum(self::COLOR_SCHEMES, 'Farbe der Kachel, accent1 bis accent3 stehen in get_settings'),
                    'visible' => $visible,
                    'visibilitySchedule' => $schedule,
                    'data' => ['type' => 'object', 'description' => "Inhalt je nach Typ, * = Pflicht beim Anlegen. Texte sind reiner Text, kein HTML.\n" . implode("\n", $typeSummaries)],
                ]),
                'run' => fn(array $input, array $key): array => $this->saveTile($input, $key),
            ],
            'move_tiles' => [
                'title' => 'Kacheln auf eine andere Seite verschieben',
                'description' => 'Legt Kacheln ans Ende einer anderen Seite. Eine section nimmt ihre Kacheln nicht von selbst mit, gib sie mit an.',
                'kind' => 'write',
                'input' => $object(['tileIds' => $tileIds, 'page' => $page], ['tileIds', 'page']),
                'run' => fn(array $input, array $key): array => $this->moveTiles($input, $key),
            ],
            'update_positions' => [
                'title' => 'Kacheln sortieren',
                'description' => 'Setzt die Reihenfolge der Kacheln einer Seite. Nicht genannte Kacheln folgen dahinter in ihrer bisherigen Reihenfolge.',
                'kind' => 'write',
                'input' => $object(['page' => $page, 'tileIds' => ['description' => 'Kachel-IDs in der gewünschten Reihenfolge'] + $tileIds], ['page', 'tileIds']),
                'run' => fn(array $input, array $key): array => $this->updatePositions($input, $key),
            ],
            'delete_tile' => [
                'title' => 'Kachel löschen',
                'description' => 'Löscht eine Kachel. Soll sie nur vorübergehend verschwinden, besser mit save_tile visible auf false setzen.',
                'kind' => 'destructive',
                'input' => $object(['id' => $string('Kachel-ID')], ['id']),
                'run' => fn(array $input, array $key): array => $this->deleteTile($input['id'], $key),
            ],
            'save_page' => [
                'title' => 'Unterseite anlegen oder ändern',
                'description' => 'Ohne id entsteht eine neue Unterseite (title nötig). Mit id ändern sich nur die angegebenen Felder. Die Startseite lässt sich nicht ändern.',
                'kind' => 'write',
                'input' => $object([
                    'id' => $string('Seiten-ID, weglassen für eine neue Seite'),
                    'title' => $string('Titel der Seite'),
                    'menuTitle' => $string('Kürzerer Name im Menü, leer = Titel'),
                    'slug' => $string('Adresse aus Kleinbuchstaben, Ziffern und Bindestrichen. Entsteht sonst aus dem Titel. Eine Änderung macht geteilte Links ungültig'),
                    'parent' => $string('Übergeordnete Seite: Seiten-ID oder "start" (Standard)'),
                    'inMenu' => $boolean('Taucht im Menü auf. Standard bei neuen Seiten: true'),
                    'visible' => $visible,
                    'visibilitySchedule' => $schedule,
                ]),
                'run' => fn(array $input, array $key): array => $this->savePage($input, $key),
            ],
            'delete_page' => [
                'title' => 'Unterseite löschen',
                'description' => 'Löscht eine Unterseite. Hat sie Kacheln oder Unterseiten, ist mode nötig. Frag im Zweifel die Person.',
                'kind' => 'destructive',
                'input' => $object([
                    'id' => $string('Seiten-ID'),
                    'mode' => $enum(['move', 'delete'], 'move = Inhalt zur übergeordneten Seite verschieben, delete = samt Unterseiten löschen'),
                ], ['id']),
                'run' => fn(array $input, array $key): array => $this->deletePage($input, $key),
            ],
            'upload_image' => [
                'title' => 'Bild hochladen',
                'description' => 'Speichert ein Bild (JPG, PNG, GIF, WebP) und liefert den Pfad für Bildfelder.',
                'kind' => 'write',
                'input' => $object(['filename' => $string('Dateiname mit Endung'), 'data' => $string('Inhalt der Datei in Base64')], ['filename', 'data']),
                'run' => fn(array $input): array => $this->uploadImage($input),
            ],
            'publish' => [
                'title' => 'Website veröffentlichen',
                'description' => 'Schaltet den gesamten aktuellen Editor-Stand für alle Besucher live. Nur aufrufen, wenn die Person das ausdrücklich möchte. Vorher entsteht ein Backup.',
                'kind' => 'destructive',
                'input' => $object([]),
                'run' => fn(): array => $this->publish(),
            ],
        ];
    }

    // ===== Lesen =====

    private function getSettings(): array {
        $settings = $this->container->settingsService()->getSettingsForEditor();
        // Mail-Adresse geht die KI nichts an, die Bild-Vorschau ist nur langes Base64
        unset($settings['system'], $settings['site']['headerImagePlaceholder']);

        $root = $this->siteRoot();

        return $settings + ['links' => ['website' => "$root/", 'editor' => "$root/backend/v2/editor.php"]];
    }

    private function listTiles(array $input): array {
        $tiles = isset($input['page'])
            ? $this->container->tileService()->getTilesForPage($this->pageId($input['page']))
            : $this->container->tileService()->getTiles();

        return ['tiles' => array_map([$this, 'presentTile'], $tiles)];
    }

    private function describeTypes(array $types): array {
        $described = [];
        foreach ($types as $type) {
            $tile = $this->container->tileRegistry()->create($type);
            $described[$type] = [
                'name' => $tile->getName(),
                'description' => $tile->getDescription(),
                'alwaysFullWidth' => $tile->isFullWidth(),
                'data' => TileDataSchema::forTile($tile),
            ];
        }

        return $described;
    }

    private function previewPage(array $input, array $key): array {
        $pageId = $this->pageId($input['page'] ?? PageService::HOME_TARGET);
        $page = $pageId === null ? null : $this->container->pageService()->getPage($pageId);
        $this->assertPageIsShown($page);

        $token = $this->container->previewService()->createToken($key['id']);
        $base = $this->siteRoot() . '/backend/preview.php?token=' . rawurlencode($token);
        $result = [
            'page' => $page['title'] ?? SiteLayout::HOME_LABEL,
            'url' => $base . SiteLayout::href($page),
            'validUntil' => date('c', time() + PreviewService::LIFETIME),
        ];

        $screenshots = $this->container->screenshotService();
        if (!$screenshots->isConfigured()) {
            return $result + ['note' => 'Kein Bild: Auf diesem Server ist keine Bildaufnahme eingerichtet. '
                . 'Öffne die Adresse in einem Browser, falls du einen hast, sonst gib sie der Person. '
                . 'Einrichten lässt sie sich in backend/config.php mit SCREENSHOT_BROWSER oder CLOUDFLARE_ACCOUNT_ID und CLOUDFLARE_API_TOKEN.'];
        }

        $device = $input['device'] ?? 'desktop';
        $view = PreviewService::VIEWS[$device];
        $frame = $base . '&' . http_build_query(['view' => $device, 'page' => $page['slug'] ?? '', 'part' => $input['part'] ?? 1]);
        $image = $screenshots->capture($frame, $view['width'], $view['height'] + PreviewService::CAPTION_HEIGHT, $view['scale']);
        if (!$image['success']) {
            throw new InvalidArgumentException("{$image['error']}\nDie Vorschau lässt sich trotzdem im Browser öffnen: {$result['url']}");
        }

        return $result + [self::IMAGES => [['type' => 'image', 'data' => base64_encode($image['data']), 'mimeType' => $image['mimeType']]]];
    }

    /**
     * Die Vorschau zeigt nur, was veroeffentlicht wuerde. Bei einer fehlenden Seite erschiene sonst die Startseite.
     */
    private function assertPageIsShown(?array $page): void {
        $pages = array_column($this->container->pageService()->getPages(), null, 'id');
        for ($current = $page; $current !== null; $current = $pages[$current['parentId'] ?? ''] ?? null) {
            if (($current['visible'] ?? true) === false) {
                throw new InvalidArgumentException("page: Die Seite „{$current['title']}“ ist ausgeblendet und fehlt deshalb in der Vorschau. Einblenden geht mit save_page und visible.");
            }
            if (!VisibilitySchedule::isActive($current['visibilitySchedule'] ?? null)) {
                throw new InvalidArgumentException("page: Die Seite „{$current['title']}“ ist laut Zeitsteuerung gerade nicht zu sehen und fehlt deshalb in der Vorschau.");
            }
        }
    }

    // ===== Aendern =====

    private function saveTile(array $input, array $key): array {
        $existing = isset($input['id']) ? $this->requireTile($input['id']) : null;
        $type = $existing['type'] ?? $input['type'] ?? throw new InvalidArgumentException('type: fehlt');
        if (($input['type'] ?? $type) !== $type) {
            throw new InvalidArgumentException("type: Die Kachel ist vom Typ $type, das lässt sich nicht ändern. Lege eine neue Kachel an.");
        }
        if ($existing !== null && isset($input['page'])) {
            throw new InvalidArgumentException('page: nur beim Anlegen möglich, zum Verschieben gibt es move_tiles');
        }

        $instance = $this->container->tileRegistry()->create($type)
            ?? throw new InvalidArgumentException("Der Kachel-Typ $type wird nicht mehr unterstützt");
        $data = $input['data'] ?? [];
        $this->validateData($data, $instance, $existing === null);

        if ($existing === null) {
            $pageId = $this->pageId($input['page'] ?? PageService::HOME_TARGET);
            $positions = array_column($this->container->tileService()->getTilesForPage($pageId), 'position');
            $tile = ['type' => $type, 'pageId' => $pageId, 'position' => max([0, ...$positions]) + 10, 'data' => $data + TileDataSchema::defaults($instance)];
        } else {
            $tile = ['data' => array_replace($existing['data'] ?? [], $data)] + $existing;
        }
        if (isset($input['visibilitySchedule'])) {
            $input['visibilitySchedule'] = array_filter($input['visibilitySchedule']);
        }
        $tile = array_intersect_key($input, array_flip(['size', 'style', 'colorScheme', 'visible', 'visibilitySchedule'])) + $tile;

        $errors = $instance->validate($tile['data']);
        if ($errors !== []) {
            throw new InvalidArgumentException(implode("\n", $errors));
        }

        $this->backupBeforeChange($key);
        $saved = $this->succeed($this->container->tileService()->saveTile($tile));
        $this->rememberChange($key);

        return ['id' => $saved['tile']['id'], 'tile' => $this->presentTile($saved['tile'])];
    }

    /**
     * Prueft Felder strenger als das Editor-Formular, das nur passende Werte liefern kann: Ein Wert vom falschen
     * Typ wuerde sonst erst beim Veroeffentlichen auffallen und dort die ganze Website blockieren.
     */
    private function validateData(array $data, TileBase $tile, bool $isNew): void {
        $schema = TileDataSchema::forTile($tile);
        if (!$isNew) {
            unset($schema['required']);
        }
        $errors = JsonSchema::errors($data, $schema, 'data');

        if ($errors === []) {
            foreach ($tile->getFieldMeta() as $name => $meta) {
                $value = $data[$name] ?? '';
                if ($value === '') {
                    continue;
                }
                if (in_array($meta['type'], ['image', 'file'], true) && !$this->mediaExists($value)) {
                    $errors[] = "data.$name: Diese Datei gibt es nicht. Vorhandene Pfade nennt list_media.";
                }
                if ($meta['type'] === 'page') {
                    $this->pageId($value, "data.$name");
                }
            }
        }
        if ($errors !== []) {
            throw new InvalidArgumentException(implode("\n", $errors));
        }
    }

    private function moveTiles(array $input, array $key): array {
        $pageId = $this->pageId($input['page']);
        array_map([$this, 'requireTile'], $input['tileIds']);

        $this->backupBeforeChange($key);
        $result = $this->succeed($this->container->tileService()->moveTiles($input['tileIds'], $pageId));
        $this->rememberChange($key);

        return ['moved' => $result['count'], 'page' => $input['page']];
    }

    private function updatePositions(array $input, array $key): array {
        $current = array_column($this->container->tileService()->getTilesForPage($this->pageId($input['page'])), 'id');
        $unknown = array_diff($input['tileIds'], $current);
        if ($unknown !== []) {
            throw new InvalidArgumentException('tileIds: liegt nicht auf dieser Seite: ' . implode(', ', $unknown));
        }

        $order = array_values(array_unique([...$input['tileIds'], ...$current]));
        $this->backupBeforeChange($key);
        $this->succeed($this->container->tileService()->updatePositions(array_map(
            static fn(string $id, int $index): array => ['id' => $id, 'position' => ($index + 1) * 10],
            $order,
            array_keys($order)
        )));
        $this->rememberChange($key);

        return ['page' => $input['page'], 'tileIds' => $order];
    }

    private function deleteTile(string $id, array $key): array {
        $this->requireTile($id);

        $backup = $this->backupBeforeChange($key, true);
        $this->succeed($this->container->tileService()->deleteTile($id));
        $this->rememberChange($key);

        return ['deleted' => $id, 'backupId' => $backup];
    }

    private function savePage(array $input, array $key): array {
        $page = array_diff_key($input, ['parent' => 1]);
        if (isset($input['id'])) {
            $this->requirePage($input['id']);
        } else {
            $page += ['inMenu' => true];
        }
        if (isset($input['parent'])) {
            $page['parentId'] = $this->pageId($input['parent'], 'parent');
        }

        $this->backupBeforeChange($key);
        $saved = $this->succeed($this->container->pageService()->savePage($page));
        $this->rememberChange($key);

        return ['id' => $saved['page']['id'], 'page' => $this->presentPage($saved['page'])];
    }

    private function deletePage(array $input, array $key): array {
        $id = $input['id'];
        $this->requirePage($id);
        $pages = $this->container->pageService();
        if (!isset($input['mode']) && ($pages->descendantIds($id) !== [] || $this->container->tileService()->getTilesForPage($id) !== [])) {
            throw new InvalidArgumentException('mode: fehlt. Die Seite hat Inhalte, sollen sie verschoben (move) oder gelöscht (delete) werden?');
        }

        $backup = $this->backupBeforeChange($key, true);
        $result = $this->succeed($pages->deletePage($id, $input['mode'] ?? null, $this->container->tileService()));
        $this->rememberChange($key);

        return ['deleted' => $id, 'backupId' => $backup] + array_diff_key($result, ['success' => 1]);
    }

    private function uploadImage(array $input): array {
        $contents = base64_decode(preg_replace('#^data:[^,]*;base64,#', '', $input['data']), true);
        if ($contents === false || $contents === '') {
            throw new InvalidArgumentException('data: kein gültiges Base64');
        }

        return ['path' => $this->succeed($this->container->uploadService()->storeImage($input['filename'], $contents))['path']];
    }

    private function publish(): array {
        $result = $this->succeed($this->container->backupService()->publishCurrentState($this->container->generatorService()));

        return ['published' => true, 'backupId' => $result['backupId']];
    }

    // ===== Backup =====

    /**
     * Sichert den Stand, bevor die KI ihn aendert. Eine Serie von Aenderungen bekommt ein gemeinsames Backup davor,
     * sonst laegen nach dem Aufbau einer Seite Dutzende Kopien aller Medien auf dem Server. Neu gesichert wird,
     * sobald jemand anderes etwas geaendert hat, nach einer Pause und vor jedem Loeschen.
     *
     * @return string ID des Backups, das den Stand davor enthaelt
     */
    private function backupBeforeChange(array $key, bool $always = false): string {
        $series = $this->seriesStorage()->read();
        $continues = !$always
            && ($series['keyId'] ?? null) === $key['id']
            && time() - (int) ($series['lastChange'] ?? 0) < self::SERIES_SECONDS
            && ($series['fingerprint'] ?? null) === $this->fingerprint()
            && $this->container->backupService()->getBackup($series['backupId'] ?? '') !== null;
        if ($continues) {
            return $series['backupId'];
        }

        $backup = $this->container->backupService()->createSnapshot('mcp', ['key' => $key['name']]);
        if ($backup === false) {
            throw new RuntimeException('Backup vor der Änderung fehlgeschlagen');
        }
        $this->writeSeries($key, $backup['id']);

        return $backup['id'];
    }

    private function rememberChange(array $key): void {
        $this->writeSeries($key, $this->seriesStorage()->read()['backupId'] ?? '');
    }

    private function writeSeries(array $key, string $backupId): void {
        $this->seriesStorage()->write([
            'keyId' => $key['id'],
            'backupId' => $backupId,
            'lastChange' => time(),
            'fingerprint' => $this->fingerprint(),
        ]);
    }

    private function seriesStorage(): StorageService {
        return $this->container->storage('mcp_series.json');
    }

    private function fingerprint(): string {
        return hash('sha256', json_encode(array_map(
            fn(string $file): array => $this->container->storage($file)->read(),
            ['tiles.json', 'pages.json', 'settings.json']
        )));
    }

    // ===== Hilfen =====

    private function siteRoot(): string {
        $scheme = SecurityHelper::isHttps() ? 'https' : 'http';

        return $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . preg_replace('#/backend/[^/]*$#', '', $_SERVER['SCRIPT_NAME'] ?? '');
    }

    private function presentTile(array $tile): array {
        return ['id' => $tile['id'], 'page' => $tile['pageId'] ?? PageService::HOME_TARGET]
            + array_diff_key($tile, array_flip(['pageId', 'position', 'created', 'updated']));
    }

    private function presentPage(array $page): array {
        return ['id' => $page['id'], 'parent' => $page['parentId'] ?? PageService::HOME_TARGET, 'url' => SiteLayout::href($page)]
            + array_diff_key($page, array_flip(['parentId', 'position', 'created', 'updated']));
    }

    /**
     * @return string|null interne Seiten-ID, null = Startseite
     */
    private function pageId(string $page, string $field = 'page'): ?string {
        if ($page === PageService::HOME_TARGET) {
            return null;
        }
        if ($this->container->pageService()->getPage($page) === null) {
            throw new InvalidArgumentException("$field: Diese Seite gibt es nicht. Vorhandene IDs nennt list_pages.");
        }

        return $page;
    }

    private function requirePage(string $id): void {
        if ($this->pageId($id, 'id') === null) {
            throw new InvalidArgumentException('id: Die Startseite lässt sich nicht ändern oder löschen');
        }
    }

    private function requireTile(string $id): array {
        return $this->container->tileService()->getTile($id)
            ?? throw new InvalidArgumentException("Die Kachel $id gibt es nicht. Vorhandene IDs nennt list_tiles.");
    }

    private function mediaExists(string $path): bool {
        return MediaPathHelper::normalizeBackendMediaPath($path) === $path && is_file(RuntimePaths::root() . $path);
    }

    private function succeed(array $result): array {
        if (empty($result['success'])) {
            throw new InvalidArgumentException(implode("\n", $result['errors'] ?? [$result['error'] ?? $result['message'] ?? 'Unbekannter Fehler']));
        }

        return $result;
    }
}
