<?php

class RenderApiActions implements ApiActionGroupInterface {

    public function register(ApiContext $context, ApiResponder $responder): array {
        return [
            'render_all_tiles_html' => static function() use ($context, $responder): void {
                $responder->success([
                    'contractVersion' => RenderContract::RENDERED_TILE_VERSION,
                    'tiles' => $context->generatorService()->renderAllTilesHtml(),
                ]);
            },

            'render_canvas_layout' => static function() use ($context, $responder): void {
                // Ohne page: Startseite
                $pageId = $_GET['page'] ?? '';
                $pageId = is_string($pageId) && $pageId !== '' ? $pageId : null;
                if ($pageId !== null && $context->pageService()->getPage($pageId) === null) {
                    $responder->json(['success' => false, 'error' => 'Seite nicht gefunden', 'pageMissing' => true], 404);
                    return;
                }

                $responder->success([
                    'contractVersion' => RenderContract::CANVAS_SECTION_VERSION,
                    'pageId' => $pageId,
                    'sections' => $context->generatorService()->renderCanvasSections($pageId),
                ] + $context->generatorService()->renderCanvasPageFrame($pageId));
            },

            'get_canvas_css' => static function() use ($context): void {
                header('Content-Type: text/css; charset=utf-8');
                echo $context->generatorService()->getCanvasCSS();
            },

            'get_canvas_js' => static function() use ($context): void {
                header('Content-Type: application/javascript; charset=utf-8');
                echo $context->generatorService()->getCanvasJS();
            },

            'preview' => static function() use ($context): void {
                header('Content-Type: text/html; charset=utf-8');
                echo $context->generatorService()->preview();
            },
        ];
    }
}