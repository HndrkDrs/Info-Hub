<?php
/**
 * Vorschau des Editor-Stands ohne Login, ueber eine kurz gueltige signierte Adresse (PreviewService).
 *
 * Ohne "view" kommt die Website selbst, mit "view" die Rahmenseite fuer Screenshots.
 */

$bootstrapStartSession = false;
$bootstrapMissingConfigRedirect = 'login.php';
$bootstrap = require __DIR__ . '/bootstrap.php';
$container = $bootstrap['container'];
$preview = $container->previewService();

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
// Fremde Seiten in Einbettungen duerfen die Adresse mit dem Token nicht erfahren
header('Referrer-Policy: strict-origin-when-cross-origin');

$token = $_GET['token'] ?? '';
if (!is_string($token) || !$preview->isValid($token)) {
    http_response_code(403);
    echo '<!DOCTYPE html><html lang="de"><meta charset="utf-8"><title>Vorschau</title><p>Diese Vorschau-Adresse ist abgelaufen oder ungültig.</p></html>';
    exit;
}

$view = $_GET['view'] ?? null;
try {
    echo $view === null
        ? $container->generatorService()->preview()
        : $preview->renderFrame($token, (string) $view, (string) ($_GET['page'] ?? ''), (int) ($_GET['part'] ?? 1));
} catch (Throwable $e) {
    LogService::error('Preview', get_class($e), ['message' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()]);
    http_response_code(500);
    echo 'Die Vorschau konnte nicht erzeugt werden.';
}
