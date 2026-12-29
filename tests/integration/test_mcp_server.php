<?php

declare(strict_types=1);

/**
 * MCP-Protokoll: Zugang, Transport und beide Generationen (initialize bis 2025-11-25, zustandslos ab 2026-07-28).
 *
 * Erwartungen aus https://modelcontextprotocol.io/specification
 */

require_once dirname(__DIR__) . '/sandbox.php';
TestSandbox::ensure();
require_once dirname(__DIR__) . '/mcp_test_helper.php';

$client = new McpTestClient();
$checks = [];
$error = static fn(array $response): array => [$response['status'], $response['json']['error']['code'] ?? null];

// Zugang
$ping = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'];
$noKey = $client->send($ping, ['HTTP_AUTHORIZATION' => '']);
$checks['Ohne Schlüssel: 401 mit WWW-Authenticate'] = $noKey['status'] === 401 && str_starts_with($noKey['headers']['WWW-Authenticate'] ?? '', 'Bearer');
$checks['Falscher Schlüssel: 401'] = $client->send($ping, ['HTTP_AUTHORIZATION' => 'Bearer ih_falsch'])['status'] === 401;
$checks['Schlüssel in anderem Schema: 401'] = $client->send($ping, ['HTTP_AUTHORIZATION' => 'Basic ' . $client->token])['status'] === 401;
$checks['Schlüssel in der URL zählt nicht'] = $client->send($ping, ['HTTP_AUTHORIZATION' => '', 'QUERY_STRING' => 'token=' . $client->token])['status'] === 401;
$checks['bearer kleingeschrieben'] = $client->send($ping, ['HTTP_AUTHORIZATION' => 'bearer ' . $client->token])['status'] === 200;
$checks['Umgeleiteter Header (CGI)'] = $client->send($ping, ['HTTP_AUTHORIZATION' => '', 'REDIRECT_HTTP_AUTHORIZATION' => 'Bearer ' . $client->token])['status'] === 200;
$checks['X-API-Key als Ersatz'] = $client->send($ping, ['HTTP_AUTHORIZATION' => '', 'HTTP_X_API_KEY' => $client->token])['status'] === 200;
$checks['Ohne HTTPS: 403'] = $client->send($ping, ['HTTP_HOST' => 'info.example.com'])['status'] === 403;
$checks['Mit HTTPS erlaubt'] = $client->send($ping, ['HTTP_HOST' => 'info.example.com', 'HTTPS' => 'on'])['status'] === 200;
$checks['Fremder Origin: 403'] = $client->send($ping, ['HTTP_ORIGIN' => 'https://boese.example'])['status'] === 403;
$checks['Eigener Origin erlaubt'] = $client->send($ping, ['HTTP_ORIGIN' => 'http://localhost'])['status'] === 200;

// Transport
foreach (['GET', 'DELETE'] as $method) {
    $response = $client->send('', ['REQUEST_METHOD' => $method]);
    $checks["$method: 405"] = $response['status'] === 405 && $response['headers']['Allow'] === 'POST';
}
$checks['Kein JSON: 400, -32700'] = $error($client->send('{kaputt')) === [400, -32700];
$checks['Batch: 400, -32600'] = $error($client->send([$ping, $ping])) === [400, -32600];
$checks['Ohne method: 400, -32600'] = $error($client->send(['jsonrpc' => '2.0', 'id' => 1])) === [400, -32600];
$checks['params als Liste: 400, -32600'] = $error($client->send($ping + ['params' => [1, 2]])) === [400, -32600];
$notification = $client->send(['jsonrpc' => '2.0', 'method' => 'notifications/initialized']);
$checks['Benachrichtigung: 202 ohne Inhalt'] = $notification['status'] === 202 && $notification['body'] === null;
$checks['Zu große Anfrage: 413'] = $client->send(str_repeat(' ', McpServer::maxBodyBytes() + 1))['status'] === 413;

// Bis 2025-11-25
$init = static fn(string $version): array => $client->request('initialize', ['protocolVersion' => $version, 'capabilities' => (object) [], 'clientInfo' => ['name' => 'test', 'version' => '1']]);
$first = $init('2025-11-25');
$checks['initialize bestätigt die Version'] = $first['json']['result']['protocolVersion'] === '2025-11-25' && $init('2025-06-18')['json']['result']['protocolVersion'] === '2025-06-18';
$checks['initialize mit unbekannter Version nennt eine eigene'] = $init('1999-01-01')['json']['result']['protocolVersion'] === '2025-11-25';
$checks['initialize meldet tools als Objekt und den Servernamen'] = str_contains($first['body'], '"tools":{}') && $first['json']['result']['serverInfo']['name'] === 'info-hub' && $first['json']['result']['instructions'] !== '';
$checks['Antwort übernimmt id und Content-Type'] = $client->send(['jsonrpc' => '2.0', 'id' => 'abc', 'method' => 'ping'])['json'] === ['jsonrpc' => '2.0', 'id' => 'abc', 'result' => []]
    && $first['headers']['Content-Type'] === 'application/json';
$checks['ping liefert ein leeres Objekt'] = str_contains($client->request('ping')['body'], '"result":{}');
$legacy = ['HTTP_MCP_PROTOCOL_VERSION' => '2025-11-25'];
$list = $client->request('tools/list', [], $legacy);
$tools = array_column($list['json']['result']['tools'], null, 'name');
$checks['tools/list'] = isset($tools['save_tile'], $tools['publish']) && !isset($list['json']['result']['resultType']);
$checks['Unbekannte Methode: -32601'] = $error($client->request('resources/list', [], $legacy)) === [200, -32601];
$checks['Unbekanntes Werkzeug: -32602'] = $error($client->request('tools/call', ['name' => 'gibt_es_nicht'], $legacy)) === [200, -32602];
$checks['Unbekannte Version im Header: 400 mit Liste'] = $error($bad = $client->request('tools/list', [], ['HTTP_MCP_PROTOCOL_VERSION' => '1999-01-01'])) === [400, -32022]
    && in_array('2026-07-28', $bad['json']['error']['data']['supported'], true) && $bad['json']['error']['data']['requested'] === '1999-01-01';

// Ab 2026-07-28
$meta = static fn(string $version = '2026-07-28'): array => ['_meta' => [
    'io.modelcontextprotocol/protocolVersion' => $version,
    'io.modelcontextprotocol/clientInfo' => ['name' => 'test', 'version' => '1'],
    'io.modelcontextprotocol/clientCapabilities' => (object) [],
]];
$modern = static fn(string $method, array $params = [], array $headers = []): array => $client->request($method, $params + $meta(), $headers + ['HTTP_MCP_PROTOCOL_VERSION' => '2026-07-28', 'HTTP_MCP_METHOD' => $method]);
$discover = $modern('server/discover')['json']['result'] ?? [];
$checks['server/discover'] = ($discover['resultType'] ?? '') === 'complete' && in_array('2026-07-28', $discover['supportedVersions'], true)
    && isset($discover['capabilities']['tools'], $discover['ttlMs']) && $discover['cacheScope'] === 'private' && $discover['_meta']['io.modelcontextprotocol/serverInfo']['name'] === 'info-hub';
$modernList = $modern('tools/list')['json']['result'] ?? [];
$checks['tools/list mit resultType, ttlMs, cacheScope'] = $modernList['resultType'] === 'complete' && is_int($modernList['ttlMs']) && $modernList['cacheScope'] === 'private' && count($modernList['tools']) === count($tools);
$call = $modern('tools/call', ['name' => 'list_pages', 'arguments' => (object) []], ['HTTP_MCP_NAME' => 'list_pages']);
$checks['tools/call'] = $call['status'] === 200 && $call['json']['result']['resultType'] === 'complete' && $call['json']['result']['isError'] === false;
$checks['Mcp-Name in Base64-Form'] = $modern('tools/call', ['name' => 'list_pages'], ['HTTP_MCP_NAME' => '=?base64?' . base64_encode('list_pages') . '?='])['status'] === 200;
$checks['Mcp-Name passt nicht: -32020'] = $error($modern('tools/call', ['name' => 'list_pages'], ['HTTP_MCP_NAME' => 'publish'])) === [400, -32020];
$checks['Mcp-Name fehlt: -32020'] = $error($modern('tools/call', ['name' => 'list_pages'])) === [400, -32020];
$checks['Mcp-Method passt nicht: -32020'] = $error($modern('tools/list', [], ['HTTP_MCP_METHOD' => 'tools/call'])) === [400, -32020];
$checks['Version in Header und _meta verschieden: -32020'] = $error($modern('tools/list', [], ['HTTP_MCP_PROTOCOL_VERSION' => '2025-11-25'])) === [400, -32020];
$checks['Versions-Header fehlt: -32020'] = $error($client->request('tools/list', $meta(), ['HTTP_MCP_METHOD' => 'tools/list'])) === [400, -32020];
$checks['Unbekannte neue Version: -32022'] = $error($client->request('tools/list', $meta('2099-01-01'), ['HTTP_MCP_PROTOCOL_VERSION' => '2099-01-01', 'HTTP_MCP_METHOD' => 'tools/list'])) === [400, -32022];
$checks['Neue Version ohne _meta: -32602'] = $error($client->request('tools/list', [], ['HTTP_MCP_PROTOCOL_VERSION' => '2026-07-28', 'HTTP_MCP_METHOD' => 'tools/list'])) === [400, -32602];
$checks['Unbekannte Methode: 404, -32601'] = $error($modern('ping')) === [404, -32601];

// Werkzeug-Beschreibungen
$names = array_keys($tools);
$checks['Namen sind gültig'] = array_filter($names, static fn(string $name): bool => preg_match('/^[a-z_]{1,64}$/', $name) !== 1) === [];
$checks['Jedes Schema ist ein Objekt ohne unbekannte Felder'] = array_filter($tools, static fn(array $tool): bool => $tool['inputSchema']['type'] !== 'object' || $tool['inputSchema']['additionalProperties'] !== false) === [];
$checks['Leere properties werden als Objekt übertragen'] = !str_contains($list['body'], '"properties":[]');
$checks['Lesende Werkzeuge sind markiert'] = array_keys(array_filter($tools, static fn(array $tool): bool => $tool['annotations']['readOnlyHint'])) === ['get_settings', 'list_pages', 'list_tiles', 'get_tile_types', 'list_media', 'preview_page'];
$checks['Löschen und Veröffentlichen gelten als folgenreich'] = $tools['delete_tile']['annotations']['destructiveHint'] && $tools['delete_page']['annotations']['destructiveHint'] && $tools['publish']['annotations']['destructiveHint'];
$types = array_keys((new TileRegistry())->all());
$checks['save_tile nennt alle Kachel-Typen'] = $tools['save_tile']['inputSchema']['properties']['type']['enum'] === $types
    && array_filter($types, static fn(string $type): bool => !str_contains($tools['save_tile']['inputSchema']['properties']['data']['description'], "$type:")) === [];

// Widerruf wirkt sofort
$client->container->apiKeyService()->revoke($client->container->apiKeyService()->list()[0]['id']);
$checks['Widerrufener Schlüssel: 401'] = $client->send($ping)['status'] === 401;

finishChecks($checks);
