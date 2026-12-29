<?php
/**
 * ImageTile - Bild-Kachel mit optionaler Lightbox oder Link
 * 
 * Felder:
 * - title (Optional): Bildtitel/Beschriftung
 * - image (Pflicht): Pfad zum Bild
 * - caption (Optional): Bildunterschrift
 * - lightbox (Optional): Lightbox aktivieren (default: true)
 * - link (Optional): URL für Bildklick (nur wenn Lightbox deaktiviert)
 * - linkPage (Optional): Seite für Bildklick, hat Vorrang vor link
 */

class ImageTile extends TileBase {
    
    public function getName(): string {
        return 'Bild';
    }
    
    public function getDescription(): string {
        return 'Bild mit optionaler Lightbox oder Link-Funktion';
    }

    public function getIcon(): string {
        return '🖼️';
    }

    public function getDefaultData(): array {
        return ['image' => ''];
    }

    public function getPageMarkup(): string {
        return <<<'HTML'
    <!-- Lightbox -->
    <div class="lightbox" id="lightbox">
        <span class="lightbox-close" data-lightbox-close role="button" tabindex="0" aria-label="Bildansicht schließen">&times;</span>
        <img src="" alt="" id="lightbox-img">
    </div>
HTML;
    }
    
    public function getFieldMeta(): array {
        return [
            'title' => [
                'type' => 'text',
                'label' => 'Titel',
                'required' => true,
                'placeholder' => 'Titel für Übersicht im Editor'
            ],
            'showTitle' => [
                'type' => 'checkbox',
                'label' => 'Titel auf Seite anzeigen',
                'required' => false,
                'default' => false
            ],
            'image' => [
                'type' => 'image',
                'label' => 'Bild',
                'required' => true,
                'accept' => '.jpg,.jpeg,.png,.gif,.webp'
            ],
            'caption' => [
                'type' => 'text',
                'label' => 'Bildunterschrift',
                'required' => false,
                'placeholder' => 'Beschreibung unter dem Bild'
            ],
            'lightbox' => [
                'type' => 'checkbox',
                'label' => 'Lightbox aktivieren',
                'required' => false,
                'default' => true
            ],
            'link' => [
                'type' => 'url',
                'label' => 'Link-URL (nur ohne Lightbox)',
                'required' => false,
                'placeholder' => 'https://beispiel.de'
            ],
            'linkPage' => [
                'type' => 'page',
                'label' => 'Link auf Seite (nur ohne Lightbox)',
                'required' => false,
                'hint' => 'Hat Vorrang vor der Link-URL'
            ]
        ];
    }
    
    public function validate(array $data): array {
        $errors = [];
        
        if (empty(trim($data['title'] ?? ''))) {
            $errors[] = 'Titel ist erforderlich (für Übersicht im Editor)';
        }
        
        if (empty($data['image'])) {
            $errors[] = 'Bild ist erforderlich';
        } elseif (!$this->isValidPath($data['image'])) {
            $errors[] = 'Ungültiger Bildpfad';
        } elseif (!$this->hasAllowedExtension($data['image'], ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
            $errors[] = 'Ungültiges Bildformat';
        }
        
        // Link-URL validieren wenn vorhanden
        if (!empty($data['link']) && !$this->isValidUrl($data['link'])) {
            $errors[] = 'Ungültige Link-URL';
        }
        
        return $errors;
    }
    
    /**
     * Fehlt die Zielseite, erscheint das Bild ohne Link.
     */
    public function prepareData(array $data, PageService $pages): ?array {
        $target = empty($data['linkPage']) ? null : $pages->resolveTarget($data['linkPage']);

        return ['linkPageHref' => $target['href'] ?? ''] + $data;
    }
    
    public function render(array $data): string {
        $title = $this->esc($data['title'] ?? '');
        $showTitle = $data['showTitle'] ?? false;
        $image = $this->esc($data['image'] ?? '');
        $caption = $this->esc($data['caption'] ?? '');
        $lightbox = $data['lightbox'] ?? true;
        $link = $this->esc($data['link'] ?? '');
        
        $html = '';
        
        // Titel nur wenn showTitle aktiviert
        if ($showTitle && !empty($title)) {
            $html .= "<h3>{$title}</h3>\n";
        }
        
        // Bild (mit Lightbox, Link, oder einfach)
        if ($lightbox) {
            // Lightbox hat Priorität - Link wird ignoriert
            // data-Attribut statt onclick (sicher gegen HTML-decode → JS breakout)
            $html .= <<<HTML
<div class="tile-image-container tile-image-lightbox" data-lightbox-src="{$image}" role="button" tabindex="0">
    <img src="{$image}" alt="{$title}" loading="lazy">
</div>
HTML;
        } elseif (!empty($data['linkPage'])) {
            $pageHref = $this->esc($data['linkPageHref'] ?? '');
            $img = "    <img src=\"{$image}\" alt=\"{$title}\" loading=\"lazy\">\n";
            $html .= $pageHref !== ''
                ? "<a href=\"{$pageHref}\" class=\"tile-image-container tile-image-link\">\n{$img}</a>\n"
                : "<div class=\"tile-image-container\">\n{$img}</div>\n";
        } elseif (!empty($link)) {
            // Link-Funktion (nur wenn Lightbox deaktiviert)
            $safeLink = $this->safeHref($data['link'] ?? '');
            $html .= <<<HTML
<a href="{$safeLink}" class="tile-image-container tile-image-link" target="_blank" rel="noopener">
    <img src="{$image}" alt="{$title}" loading="lazy">
</a>
HTML;
        } else {
            // Einfaches Bild ohne Interaktion
            $html .= <<<HTML
<div class="tile-image-container">
    <img src="{$image}" alt="{$title}" loading="lazy">
</div>
HTML;
        }
        
        // Bildunterschrift
        if (!empty($caption)) {
            $html .= "<p class=\"tile-caption\">{$caption}</p>\n";
        }
        
        return $html;
    }
}
