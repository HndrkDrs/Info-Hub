<?php
/**
 * PageService - Unterseiten der Website (data/pages.json).
 *
 * Die Startseite steht nicht in der Datei, sie hat ueberall die Seitenangabe null.
 * Kacheln verweisen ueber "pageId" auf ihre Seite, siehe TileService.
 */

class PageService {

    /** Linkziel "Startseite", siehe resolveTarget() */
    public const HOME_TARGET = 'start';

    private const MAX_TITLE_LENGTH = 120;
    private const MAX_SLUG_LENGTH = 60;

    private const TRANSLITERATION = [
        'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'ae', 'Ö' => 'oe', 'Ü' => 'ue', 'ß' => 'ss', 'ẞ' => 'ss',
        'à' => 'a', 'á' => 'a', 'â' => 'a', 'ç' => 'c', 'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'î' => 'i', 'ñ' => 'n', 'ó' => 'o', 'ô' => 'o', 'ú' => 'u', 'û' => 'u',
        'À' => 'a', 'Á' => 'a', 'Ç' => 'c', 'È' => 'e', 'É' => 'e', 'Ê' => 'e', 'Ñ' => 'n', 'Ó' => 'o', 'Ú' => 'u',
    ];

    private StorageService $storage;

    public function __construct(?StorageService $storage = null) {
        $this->storage = $storage ?? new StorageService('pages.json');
    }

    /**
     * Alle Seiten in Baumreihenfolge: jede Seite direkt gefolgt von ihren Unterseiten.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getPages(): array {
        return $this->sortAsTree($this->storage->read());
    }

    public function getPage(string $id): ?array {
        foreach ($this->getPages() as $page) {
            if ($page['id'] === $id) {
                return $page;
            }
        }

        return null;
    }

    /**
     * Adresse und Titel eines Linkziels.
     *
     * @param mixed $target Seiten-ID oder HOME_TARGET
     * @return array{href: string, title: string}|null null, wenn es die Seite nicht gibt oder sie nicht veroeffentlicht wird
     */
    public function resolveTarget(mixed $target): ?array {
        if ($target === self::HOME_TARGET) {
            return ['href' => SiteLayout::href(null), 'title' => SiteLayout::HOME_LABEL];
        }

        foreach (SiteLayout::exportable($this->getPages()) as $page) {
            if ($page['id'] === $target) {
                return ['href' => SiteLayout::href($page), 'title' => $page['title']];
            }
        }

        return null;
    }

    /**
     * Legt eine Seite an oder aktualisiert sie. Nicht uebergebene Felder bleiben unveraendert.
     *
     * @return array ['success' => true, 'page' => array] oder ['success' => false, 'errors' => string[]]
     */
    public function savePage(array $input): array {
        $pages = $this->getPages();
        $id = (string) ($input['id'] ?? '');
        $index = $id === '' ? null : $this->indexOf($pages, $id);

        if ($id !== '' && $index === null) {
            return $this->failure('Seite nicht gefunden');
        }

        $existing = $index === null ? null : $pages[$index];
        $page = $existing ?? [
            'id' => 'page_' . time() . '_' . bin2hex(random_bytes(4)),
            'title' => '',
            'menuTitle' => '',
            'slug' => '',
            'parentId' => null,
            'position' => 0,
            'inMenu' => false,
            'visible' => true,
            'visibilitySchedule' => [],
            'created' => date('c'),
        ];

        foreach (['title', 'menuTitle', 'slug'] as $field) {
            if (array_key_exists($field, $input)) {
                $page[$field] = is_string($input[$field]) ? trim($input[$field]) : '';
            }
        }
        foreach (['inMenu', 'visible'] as $field) {
            if (array_key_exists($field, $input)) {
                $page[$field] = (bool) $input[$field];
            }
        }
        if (array_key_exists('parentId', $input)) {
            $page['parentId'] = $this->normalizeId($input['parentId']);
        }
        if (array_key_exists('visibilitySchedule', $input)) {
            $page['visibilitySchedule'] = is_array($input['visibilitySchedule'])
                ? array_filter(array_intersect_key($input['visibilitySchedule'], ['showFrom' => 1, 'showUntil' => 1]))
                : [];
        }

        $others = array_values(array_filter($pages, static fn(array $other): bool => $other['id'] !== $page['id']));
        if ($page['slug'] === '') {
            $page['slug'] = $this->uniqueSlug($page['title'], $others);
        }

        $errors = $this->validate($page, $others);
        if ($errors !== []) {
            return ['success' => false, 'errors' => $errors];
        }

        if ($existing === null || $existing['parentId'] !== $page['parentId']) {
            $page['position'] = $this->nextPosition($others, $page['parentId']);
        }
        $page['updated'] = date('c');

        if ($index === null) {
            $pages[] = $page;
        } else {
            $pages[$index] = $page;
        }

        if (!$this->storage->write($pages)) {
            return $this->failure('Speichern fehlgeschlagen');
        }

        LogService::success('PageService', 'Page saved', ['id' => $page['id'], 'new' => $existing === null]);

        return ['success' => true, 'page' => $page];
    }

    /**
     * Setzt uebergeordnete Seite und Reihenfolge mehrerer Seiten. Prueft den ganzen Baum vor dem Schreiben.
     *
     * @param array<int, array{id: string, parentId: ?string, position: int}> $updates
     */
    public function updateTree(array $updates): array {
        $pages = $this->getPages();

        foreach ($updates as $update) {
            $index = is_array($update) ? $this->indexOf($pages, (string) ($update['id'] ?? '')) : null;
            if ($index === null) {
                return $this->failure('Seite nicht gefunden');
            }

            $pages[$index]['parentId'] = $this->normalizeId($update['parentId'] ?? null);
            $pages[$index]['position'] = (int) ($update['position'] ?? $pages[$index]['position']);
            $pages[$index]['updated'] = date('c');
        }

        foreach ($pages as $page) {
            $error = $this->parentError($page['id'], $page['parentId'], $pages);
            if ($error !== null) {
                return $this->failure($error);
            }
        }

        if (!$this->storage->write($this->sortAsTree($pages))) {
            return $this->failure('Speichern fehlgeschlagen');
        }

        return ['success' => true];
    }

    /**
     * Loescht eine Seite.
     *
     * @param string|null $mode 'move': Kacheln und Unterseiten zur uebergeordneten Seite,
     *                          'delete': alles mitloeschen, null: nur bei leerer Seite erlaubt
     */
    public function deletePage(string $id, ?string $mode, TileService $tiles): array {
        $pages = $this->getPages();
        $index = $this->indexOf($pages, $id);
        if ($index === null) {
            return $this->failure('Seite nicht gefunden');
        }
        if (!in_array($mode, [null, 'move', 'delete'], true)) {
            return $this->failure('Unbekannte Löschart');
        }

        $page = $pages[$index];
        $descendantIds = $this->descendantIds($id);
        $tileIds = array_column($tiles->getTilesForPage($id), 'id');
        if ($mode === null && ($descendantIds !== [] || $tileIds !== [])) {
            return $this->failure('Die Seite hat Inhalte. Bitte wählen, ob sie verschoben oder gelöscht werden.');
        }

        $result = ['success' => true, 'movedTiles' => 0, 'deletedTiles' => 0, 'deletedPages' => 1];

        // Erst Kacheln, dann Seiten: Bricht es dazwischen ab, bleibt eine leere Seite statt unsichtbarer Kacheln.
        if ($mode === 'delete') {
            $removedIds = array_merge([$id], $descendantIds);
            $tileResult = $tiles->deleteTilesOfPages($removedIds);
            $result['deletedTiles'] = $tileResult['count'] ?? 0;
            $result['deletedPages'] = count($removedIds);
            $remaining = array_filter($pages, static fn(array $other): bool => !in_array($other['id'], $removedIds, true));
        } else {
            $tileResult = $tileIds === [] ? ['success' => true] : $tiles->moveTiles($tileIds, $page['parentId']);
            $result['movedTiles'] = count($tileIds);
            $remaining = $this->replaceWithChildren($pages, $page);
        }

        if (empty($tileResult['success'])) {
            return $tileResult;
        }
        if (!$this->storage->write(array_values($remaining))) {
            return $this->failure('Löschen fehlgeschlagen');
        }

        LogService::success('PageService', 'Page deleted', ['id' => $id, 'mode' => $mode]);

        return $result;
    }

    /**
     * IDs aller Seiten unterhalb einer Seite, ueber alle Ebenen.
     *
     * @return string[]
     */
    public function descendantIds(string $id): array {
        $found = [$id];
        // Baumreihenfolge: Eltern stehen immer vor ihren Unterseiten
        foreach ($this->getPages() as $page) {
            if (in_array($page['parentId'], $found, true)) {
                $found[] = $page['id'];
            }
        }

        return array_slice($found, 1);
    }

    private function validate(array $page, array $others): array {
        $errors = [];

        if ($page['title'] === '') {
            $errors[] = 'Titel ist erforderlich';
        } elseif (!$this->fitsLength($page['title']) || !$this->fitsLength($page['menuTitle'])) {
            $errors[] = 'Titel und Menüname dürfen höchstens ' . self::MAX_TITLE_LENGTH . ' Zeichen haben';
        }

        if (strlen($page['slug']) > self::MAX_SLUG_LENGTH || preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $page['slug']) !== 1) {
            $errors[] = 'Adresse darf nur Kleinbuchstaben, Ziffern und einzelne Bindestriche enthalten';
        } elseif (in_array($page['slug'], array_column($others, 'slug'), true)) {
            $errors[] = 'Diese Adresse ist bereits vergeben';
        }

        $parentError = $this->parentError($page['id'], $page['parentId'], array_merge($others, [$page]));
        if ($parentError !== null) {
            $errors[] = $parentError;
        }

        return array_merge($errors, $this->scheduleErrors($page['visibilitySchedule']));
    }

    private function scheduleErrors(array $schedule): array {
        foreach ($schedule as $value) {
            if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?$/', $value) !== 1 || strtotime($value) === false) {
                return ['Ungültiger Zeitpunkt'];
            }
        }

        if (isset($schedule['showFrom'], $schedule['showUntil']) && strtotime($schedule['showFrom']) >= strtotime($schedule['showUntil'])) {
            return ['Das Ende muss nach dem Beginn liegen'];
        }

        return [];
    }

    /**
     * Prueft die uebergeordnete Seite: vorhanden und kein Kreis.
     */
    private function parentError(string $id, ?string $parentId, array $pages): ?string {
        $parents = array_column($pages, 'parentId', 'id');
        $visited = [$id => true];

        while ($parentId !== null) {
            if (!array_key_exists($parentId, $parents)) {
                return 'Übergeordnete Seite nicht gefunden';
            }
            if (isset($visited[$parentId])) {
                return 'Eine Seite kann nicht unter sich selbst liegen';
            }
            $visited[$parentId] = true;
            $parentId = $parents[$parentId];
        }

        return null;
    }

    /**
     * Ordnet Seiten als Baum. Seiten mit fehlenden Eltern oder in einem Kreis (beschaedigte Datei)
     * kommen auf die oberste Ebene, damit sie im Editor erreichbar bleiben.
     */
    private function sortAsTree(array $pages): array {
        $pages = array_values(array_filter($pages, static fn($page): bool => is_array($page) && !empty($page['id'])));
        foreach ($pages as &$page) {
            $page['parentId'] = $this->normalizeId($page['parentId'] ?? null);
            $page['position'] = (int) ($page['position'] ?? 0);
        }
        unset($page);

        foreach ($pages as &$page) {
            if ($this->parentError($page['id'], $page['parentId'], $pages) !== null) {
                $page['parentId'] = null;
            }
        }
        unset($page);

        usort($pages, static fn(array $a, array $b): int => [$a['position'], $a['id']] <=> [$b['position'], $b['id']]);

        $children = [];
        foreach ($pages as $page) {
            $children[$page['parentId'] ?? ''][] = $page;
        }

        return $this->flatten($children, '');
    }

    private function flatten(array $children, string $parentKey): array {
        $sorted = [];
        foreach ($children[$parentKey] ?? [] as $page) {
            $sorted[] = $page;
            array_push($sorted, ...$this->flatten($children, $page['id']));
        }

        return $sorted;
    }

    /**
     * Entfernt eine Seite und setzt ihre direkten Unterseiten an ihre Stelle.
     */
    private function replaceWithChildren(array $pages, array $removed): array {
        $siblingIds = [];
        foreach ($pages as $page) {
            if ($page['parentId'] === $removed['id'] || ($page['parentId'] === $removed['parentId'] && $page['id'] !== $removed['id'])) {
                $siblingIds[] = $page['id'];
            }
        }

        $remaining = [];
        foreach ($pages as $page) {
            if ($page['id'] === $removed['id']) {
                continue;
            }
            $order = array_search($page['id'], $siblingIds, true);
            if ($order !== false) {
                $page['parentId'] = $removed['parentId'];
                $page['position'] = ($order + 1) * 10;
            }
            $remaining[] = $page;
        }

        return $remaining;
    }

    private function uniqueSlug(string $title, array $others): string {
        $slug = strtolower(strtr($title, self::TRANSLITERATION));
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', $slug), '-');
        $slug = rtrim(substr($slug, 0, self::MAX_SLUG_LENGTH - 4), '-');
        $slug = $slug !== '' ? $slug : 'seite';

        $taken = array_column($others, 'slug');
        $candidate = $slug;
        for ($number = 2; in_array($candidate, $taken, true); $number++) {
            $candidate = $slug . '-' . $number;
        }

        return $candidate;
    }

    private function nextPosition(array $pages, ?string $parentId): int {
        $positions = array_column(array_filter($pages, static fn(array $page): bool => $page['parentId'] === $parentId), 'position');
        return $positions === [] ? 10 : max($positions) + 10;
    }

    private function indexOf(array $pages, string $id): ?int {
        $index = array_search($id, array_column($pages, 'id'), true);
        return $index === false ? null : $index;
    }

    private function normalizeId(mixed $id): ?string {
        return is_string($id) && $id !== '' ? $id : null;
    }

    private function fitsLength(string $text): bool {
        return preg_match('/^.{0,' . self::MAX_TITLE_LENGTH . '}$/us', $text) === 1;
    }

    private function failure(string $message): array {
        return ['success' => false, 'errors' => [$message]];
    }
}
