<?php
/**
 * PageLinkTile - Seitenlink: fuehrt auf eine Unterseite oder zurueck zur Startseite
 *
 * Felder:
 * - page (Pflicht): ID der Zielseite oder PageService::HOME_TARGET
 * - title (Optional): eigener Titel, sonst der Titel der Zielseite
 * - description (Optional): Beschreibungstext
 * - image (Optional): Bild ueber dem Titel
 * - linkText (Optional): Text auf dem Knopf
 */

class PageLinkTile extends TileBase {

    public function getName(): string {
        return 'Seitenlink';
    }

    public function getDescription(): string {
        return 'Führt auf eine andere Seite dieser Website';
    }

    public function getIcon(): string {
        return '📄';
    }

    public function getDefaultData(): array {
        return ['title' => '', 'page' => '', 'linkText' => 'Mehr erfahren'];
    }

    public function getFieldMeta(): array {
        return [
            'page' => [
                'type' => 'page',
                'label' => 'Zielseite',
                'required' => true
            ],
            'title' => [
                'type' => 'text',
                'label' => 'Eigener Titel',
                'required' => false,
                'hint' => 'Leer = Titel der Zielseite, auch nach dem Umbenennen'
            ],
            'description' => [
                'type' => 'textarea',
                'label' => 'Beschreibung',
                'required' => false,
                'placeholder' => 'Kurze Beschreibung...'
            ],
            'image' => [
                'type' => 'image',
                'label' => 'Bild',
                'required' => false,
                'accept' => '.jpg,.jpeg,.png,.gif,.webp'
            ],
            'linkText' => [
                'type' => 'text',
                'label' => 'Link-Text',
                'required' => false,
                'default' => 'Mehr erfahren',
                'hint' => 'Leer = kein Knopf, die ganze Kachel bleibt anklickbar'
            ]
        ];
    }

    public function validate(array $data): array {
        $errors = [];

        if (!is_string($data['page'] ?? null) || trim($data['page']) === '') {
            $errors[] = 'Zielseite ist erforderlich';
        }

        if (!empty($data['image'])) {
            if (!$this->isValidPath($data['image'])) {
                $errors[] = 'Ungültiger Bildpfad';
            } elseif (!$this->hasAllowedExtension($data['image'], ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
                $errors[] = 'Ungültiges Bildformat';
            }
        }

        return $errors;
    }

    /**
     * Ohne erreichbares Ziel wird die Kachel nicht veroeffentlicht.
     */
    public function prepareData(array $data, PageService $pages): ?array {
        $target = $pages->resolveTarget($data['page'] ?? null);

        return $target === null ? null : ['target' => $target] + $data;
    }

    public function render(array $data): string {
        $target = $data['target'] ?? null;
        if (!is_array($target)) {
            return "<p class=\"pagelink-missing\">Zielseite fehlt oder ist ausgeblendet. Die Kachel erscheint nicht auf der Website.</p>\n";
        }

        $ownTitle = trim((string) ($data['title'] ?? ''));
        $title = $this->esc($ownTitle !== '' ? $ownTitle : $target['title']);
        $description = nl2br($this->esc($data['description'] ?? ''));
        $image = $this->esc($data['image'] ?? '');
        $linkText = $this->esc($data['linkText'] ?? 'Mehr erfahren');

        $html = "<a href=\"{$this->esc($target['href'])}\" class=\"link-card\">\n";
        if ($image !== '') {
            $html .= "<img class=\"pagelink-image\" src=\"{$image}\" alt=\"\" loading=\"lazy\">\n";
        }
        $html .= "<h3 class=\"link-title\">{$title}</h3>\n";
        if ($description !== '') {
            $html .= "<p class=\"link-description\">{$description}</p>\n";
        }
        if ($linkText !== '') {
            $html .= "<span class=\"link-cta\">→ {$linkText}</span>\n";
        }

        return $html . "</a>\n";
    }
}
