<?php
/**
 * API Dispatcher - prueft Auth, HTTP-Methode und CSRF und delegiert an die Action-Gruppen.
 *
 * Die Actions selbst liegen in backend/api/actions/*.php, die Referenz in docs/dev/api.md.
 */

header('Content-Type: application/json; charset=utf-8');
$bootstrapMode = 'api';
$bootstrapMissingConfigMessage = 'System nicht konfiguriert. Bitte Setup ausführen.';
$bootstrap = require __DIR__ . '/../bootstrap.php';

$container = $bootstrap['container'];

(new ApiErrorHandler())->register();

try {
    $auth = $container->authService();
    $context = new ApiContext($container);
    $responder = new ApiResponder();
    $actionGroups = [
        new TileApiActions(),
        new PageApiActions(),
        new RenderApiActions(),
        new SettingsApiActions(),
        new AdminApiActions(),
        new ApiKeyApiActions(),
        new UploadApiActions(),
        new BackupApiActions(),
        new SystemApiActions(),
    ];
    $actionHandlers = [];
    foreach ($actionGroups as $actionGroup) {
        foreach ($actionGroup->register($context, $responder) as $actionName => $handler) {
            $actionHandlers[$actionName] = $handler;
        }
    }
    // Lesende Actions: per GET erlaubt und ohne CSRF-Token.
    // Alle anderen Actions veraendern Zustand und verlangen POST + CSRF-Token.
    $readActions = ['get_tiles', 'get_tile', 'get_pages', 'get_settings', 'get_admins', 'get_api_keys', 'get_tile_types', 'list_files', 'preview', 'render_all_tiles_html', 'render_canvas_layout', 'get_canvas_css', 'get_canvas_js', 'list_backups', 'view_backup_html', 'view_backup_asset', 'export_backup', 'check_permissions'];

    $requestedAction = $_POST['action'] ?? $_GET['action'] ?? '';
    $action = is_string($requestedAction) ? $requestedAction : '';
    $isReadAction = in_array($action, $readActions, true);
    $csrfToken = $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $csrfValid = is_string($csrfToken)
        && !empty($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $csrfToken);

    if (!$auth->isAuthenticated()) {
        $responder->json(['success' => false, 'error' => 'Nicht authentifiziert'], 401);
    } elseif (!isset($actionHandlers[$action])) {
        $responder->json(['success' => false, 'error' => 'Unbekannte Action: ' . $action], 400);
    } elseif (!$isReadAction && ($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        // Ohne diese Pruefung liessen sich z.B. generate oder quick_restore per Link ausloesen.
        header('Allow: POST');
        $responder->json(['success' => false, 'error' => 'Methode nicht erlaubt'], 405);
    } elseif (!$isReadAction && !$csrfValid) {
        LogService::warning('API', 'CSRF token mismatch', ['action' => $action]);
        $responder->json(['success' => false, 'error' => 'Ungültiges CSRF-Token'], 403);
    } else {
        if ($isReadAction) {
            $actionHandlers[$action]();
        } else {
            // Dieselbe Sperre wie McpTools: Editor und KI-Assistent duerfen gleichzeitig arbeiten.
            FileLock::run('content', $actionHandlers[$action]);
        }
    }

} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    
} catch (Throwable $e) {
    LogService::error('API', get_class($e), [
        'message' => $e->getMessage(),
        'file' => $e->getFile(),
        'line' => $e->getLine()
    ]);
    
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Interner Fehler']);
}
