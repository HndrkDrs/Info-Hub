<?php

class PageApiActions implements ApiActionGroupInterface {

    public function register(ApiContext $context, ApiResponder $responder): array {
        $withPages = static function(array $result) use ($context): array {
            return !empty($result['success']) ? $result + ['pages' => $context->pageService()->getPages()] : $result;
        };

        return [
            'get_pages' => static function() use ($context, $responder): void {
                $responder->success(['pages' => $context->pageService()->getPages()]);
            },

            'save_page' => static function() use ($context, $responder, $withPages): void {
                $page = $context->readArrayPayload('page', 'page');
                if ($page === []) {
                    throw new InvalidArgumentException('Seiten-Daten erforderlich');
                }

                $responder->result($withPages($context->pageService()->savePage($page)));
            },

            'update_page_tree' => static function() use ($context, $responder, $withPages): void {
                $updates = $context->readArrayPayload('pages', 'pages');
                if ($updates === []) {
                    throw new InvalidArgumentException('Seiten-Daten erforderlich');
                }

                $responder->result($withPages($context->pageService()->updateTree($updates)));
            },

            'delete_page' => static function() use ($context, $responder, $withPages): void {
                $id = $context->requireStringParam([$_POST['id'] ?? null], 'Seiten-ID erforderlich');
                $mode = $_POST['mode'] ?? '';
                $mode = is_string($mode) && $mode !== '' ? $mode : null;

                $responder->result($withPages($context->pageService()->deletePage($id, $mode, $context->tileService())));
            },

            'move_tiles' => static function() use ($context, $responder): void {
                $ids = array_values(array_filter($context->readArrayPayload('ids', 'ids'), 'is_string'));
                if ($ids === []) {
                    throw new InvalidArgumentException('Kachel-IDs erforderlich');
                }
                // Leere pageId = Startseite
                $pageId = $_POST['pageId'] ?? '';
                $pageId = is_string($pageId) && $pageId !== '' ? $pageId : null;

                $result = $context->tileService()->moveTiles($ids, $pageId);
                if (!empty($result['success'])) {
                    $result['tiles'] = $context->tileService()->getTiles();
                }

                $responder->result($result);
            },
        ];
    }
}
