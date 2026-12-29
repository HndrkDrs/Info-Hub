<?php
/**
 * MCP-Endpunkt fuer KI-Assistenten. Zugang nur mit API-Schluessel, ohne Login und Session.
 */

header('Content-Type: application/json; charset=utf-8');
$bootstrapMode = 'api';
$bootstrapStartSession = false;
$bootstrapMissingConfigMessage = 'System nicht konfiguriert. Bitte Setup ausführen.';
$bootstrap = require __DIR__ . '/bootstrap.php';
$container = $bootstrap['container'];

(new ApiErrorHandler())->register();

try {
    // Ein Byte mehr als erlaubt lesen, damit der Server zu grosse Anfragen erkennt
    $body = (string) file_get_contents('php://input', false, null, 0, McpServer::maxBodyBytes() + 1);
    $response = (new McpServer($container->apiKeyService(), new McpTools($container)))->handle($_SERVER, $body);
} catch (Throwable $e) {
    LogService::error('MCP', get_class($e), ['message' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()]);
    $response = ['status' => 500, 'headers' => [], 'body' => '{"jsonrpc":"2.0","id":null,"error":{"code":-32603,"message":"Interner Fehler"}}'];
}

http_response_code($response['status']);
foreach ($response['headers'] as $name => $value) {
    header("$name: $value");
}
echo $response['body'] ?? '';
