<?php

/**
 * SiteLayout - Menue und Seitenbloecke einer Website mit Unterseiten.
 *
 * Alle Seiten stehen in derselben index.html. assets/js/public/pages.js zeigt davon immer eine,
 * gesteuert ueber die Adresse "#/slug". Ohne JavaScript stehen die Seiten untereinander.
 */
final class SiteLayout {

    public const HOME_LABEL = 'Start';

    /** @var array<int, array<string, mixed>> exportierte Seiten in Baumreihenfolge */
    private array $pages;

    /** @var array<string, array<string, mixed>> alle Seiten, auch nicht exportierte (fuer den Editor) */
    private array $pagesById;

    private string $siteTitle;

    /**
     * @param array<int, array<string, mixed>> $pages PageService::getPages()
     */
    public function __construct(array $pages, string $siteTitle) {
        $this->pages = self::exportable($pages);
        $this->pagesById = array_column($pages, null, 'id');
        $this->siteTitle = trim($siteTitle);
    }

    /**
     * Seiten, die veroeffentlicht werden. Eine ausgeblendete Seite nimmt ihre Unterseiten mit.
     */
    public static function exportable(array $pages): array {
        $result = [];
        $exportedIds = [];
        // Baumreihenfolge: Eltern stehen immer vor ihren Unterseiten
        foreach ($pages as $page) {
            $parentId = $page['parentId'] ?? null;
            if (($page['visible'] ?? true) === false || ($parentId !== null && !isset($exportedIds[$parentId]))) {
                continue;
            }
            $exportedIds[$page['id']] = true;
            $result[] = $page;
        }

        return $result;
    }

    public static function href(?array $page): string {
        return '#/' . ($page['slug'] ?? '');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function pages(): array {
        return $this->pages;
    }

    /**
     * Menueleiste. Ohne Menuepunkte bleibt nur der Website-Titel, sichtbar auf Unterseiten.
     */
    public function renderNav(): string {
        $items = $this->renderMenuItems($this->menuTree(null));
        $brand = $this->esc($this->siteTitle !== '' ? $this->siteTitle : self::HOME_LABEL);
        $modifier = $items === '' ? ' site-nav--brand-only' : '';

        $menu = $items === '' ? '' : <<<HTML

            <button type="button" class="site-nav__toggle" aria-expanded="false" aria-controls="siteNavList" aria-label="Menü">☰</button>
            <ul class="site-nav__list" id="siteNavList">
                <li class="site-nav__item" data-nav-page=""><a class="site-nav__link" href="#/">{$this->esc(self::HOME_LABEL)}</a></li>
{$items}            </ul>
HTML;

        return <<<HTML
    <nav class="site-nav{$modifier}" aria-label="Hauptmenü">
        <div class="site-nav__inner">
            <a class="site-nav__brand" href="#/">{$brand}</a>{$menu}
        </div>
    </nav>
HTML;
    }

    /**
     * Block einer Seite. $page null = Startseite.
     */
    public function renderPageBlock(?array $page, string $sectionsHtml): string {
        if ($page === null) {
            return "<div class=\"site-page page-sections is-active\" data-page-id=\"\" data-page-slug=\"\" tabindex=\"-1\">\n{$sectionsHtml}</div>\n";
        }

        $attributes = [
            'data-page-id' => $page['id'],
            'data-page-slug' => $page['slug'],
            'data-page-parent' => $page['parentId'] ?? '',
            'data-page-title' => $page['title'],
        ];
        // Eigene Attributnamen: scheduled-visibility.js wuerde ueber style.display inaktive Seiten einblenden
        foreach (['showFrom' => 'data-page-show-from', 'showUntil' => 'data-page-show-until'] as $key => $name) {
            if (!empty($page['visibilitySchedule'][$key])) {
                $attributes[$name] = $page['visibilitySchedule'][$key];
            }
        }

        $attributeHtml = '';
        foreach ($attributes as $name => $value) {
            $attributeHtml .= ' ' . $name . '="' . $this->esc((string) $value) . '"';
        }
        $hidden = $this->isScheduledNow($page) ? '' : ' hidden';

        return "<div class=\"site-page page-sections\"{$attributeHtml}{$hidden}>\n"
            . $this->renderPageHead($page)
            . $sectionsHtml
            . "</div>\n";
    }

    /**
     * Pfad und Titel einer Unterseite.
     */
    public function renderPageHead(array $page): string {
        $path = '<a href="#/">' . $this->esc(self::HOME_LABEL) . '</a>';
        foreach ($this->ancestors($page) as $ancestor) {
            $path .= ' <span aria-hidden="true">›</span> <a href="' . $this->esc(self::href($ancestor)) . '">' . $this->esc($this->label($ancestor)) . '</a>';
        }

        return "    <div class=\"site-page__head\">\n"
            . "        <nav class=\"site-page__path\" aria-label=\"Pfad\">{$path}</nav>\n"
            . "        <h1 class=\"site-page__title\" tabindex=\"-1\">{$this->esc($page['title'])}</h1>\n"
            . "    </div>\n";
    }

    /**
     * Uebergeordnete Seiten, oberste zuerst.
     */
    private function ancestors(array $page): array {
        $ancestors = [];
        $parentId = $page['parentId'] ?? null;
        while ($parentId !== null && isset($this->pagesById[$parentId])) {
            array_unshift($ancestors, $this->pagesById[$parentId]);
            $parentId = $this->pagesById[$parentId]['parentId'] ?? null;
        }

        return $ancestors;
    }

    private function isScheduledNow(array $page): bool {
        foreach (array_merge($this->ancestors($page), [$page]) as $candidate) {
            if (!VisibilitySchedule::isActive($candidate['visibilitySchedule'] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Menuebaum. Steht eine Seite nicht im Menue, ruecken ihre Unterseiten an ihre Stelle.
     */
    private function menuTree(?string $parentId): array {
        $entries = [];
        foreach ($this->pages as $page) {
            if (($page['parentId'] ?? null) !== $parentId) {
                continue;
            }
            $children = $this->menuTree($page['id']);
            if (!empty($page['inMenu'])) {
                $entries[] = ['page' => $page, 'children' => $children];
            } else {
                array_push($entries, ...$children);
            }
        }

        return $entries;
    }

    private function renderMenuItems(array $entries): string {
        $html = '';
        foreach ($entries as $entry) {
            $label = $this->esc($this->label($entry['page']));
            $html .= '<li class="site-nav__item" data-nav-page="' . $this->esc($entry['page']['id']) . '">'
                . '<a class="site-nav__link" href="' . $this->esc(self::href($entry['page'])) . "\">{$label}</a>";
            if ($entry['children'] !== []) {
                $html .= "<button type=\"button\" class=\"site-nav__expand\" aria-expanded=\"false\" aria-label=\"Unterseiten von {$label}\">▾</button>"
                    . '<ul class="site-nav__sub">' . $this->renderMenuItems($entry['children']) . '</ul>';
            }
            $html .= "</li>\n";
        }

        return $html;
    }

    private function label(array $page): string {
        return ($page['menuTitle'] ?? '') !== '' ? $page['menuTitle'] : $page['title'];
    }

    private function esc(string $value): string {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
