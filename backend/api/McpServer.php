<?php

/**
 * McpServer - Model Context Protocol ueber HTTP, damit KI-Assistenten die Website bearbeiten koennen.
 *
 * Bedient zwei Generationen des Protokolls an derselben Adresse:
 * - bis 2025-11-25: Handshake mit "initialize", danach Aufrufe ohne Sitzung
 * - ab 2026-07-28: kein Handshake, jede Anfrage nennt ihre Version in params._meta und in HTTP-Headern
 *
 * Geantwortet wird immer mit einem einzelnen JSON-Objekt, nie als Stream. Die Werkzeuge stehen in McpTools.
 * Spezifikation: https://modelcontextprotocol.io/specification
 */
final class McpServer {

    private const STATELESS_VERSION = '2026-07-28';
    private const HANDSHAKE_VERSIONS = ['2025-11-25', '2025-06-18'];
    private const META = 'io.modelcontextprotocol/';
    private const SERVER_INFO = ['name' => 'info-hub', 'title' => 'Info-Hub', 'version' => '1.0.0'];
    private const LIST_TTL_MS = 300000;

    private const PARSE_ERROR = -32700;
    private const INVALID_REQUEST = -32600;
    private const METHOD_NOT_FOUND = -32601;
    private const INVALID_PARAMS = -32602;
    private const HEADER_MISMATCH = -32020;
    private const UNSUPPORTED_VERSION = -32022;

    /** Anfragen aus der Weboberflaeche von Claude; alle anderen fremden Websites werden abgewiesen. */
    private const TRUSTED_ORIGINS = ['https://claude.ai', 'https://claude.com'];

    private ApiKeyService $keys;
    private McpTools $tools;

    public function __construct(ApiKeyService $keys, McpTools $tools) {
        $this->keys = $keys;
        $this->tools = $tools;
    }

    /**
     * Groesste angenommene Anfrage: ein Bild in Base64 plus etwas Rahmen.
     */
    public static function maxBodyBytes(): int {
        $imageBytes = defined('MAX_IMAGE_SIZE') ? (int) constant('MAX_IMAGE_SIZE') : 5 * 1024 * 1024;

        return (int) ceil($imageBytes * 4 / 3) + 64 * 1024;
    }

    /**
     * @param array<string, mixed> $server $_SERVER des Requests
     * @return array{status: int, headers: array<string, string>, body: ?string}
     */
    public function handle(array $server, string $body): array {
        if (!$this->isTrustedOrigin($server)) {
            return $this->error(403, null, self::INVALID_REQUEST, 'Origin nicht erlaubt');
        }
        if (($server['REQUEST_METHOD'] ?? '') !== 'POST') {
            return $this->error(405, null, self::INVALID_REQUEST, 'Nur POST wird unterstützt', headers: ['Allow' => 'POST']);
        }
        if (!SecurityHelper::isHttps($server) && !SecurityHelper::isLocalhost($server)) {
            return $this->error(403, null, self::INVALID_REQUEST, 'Nur über HTTPS erreichbar, sonst wäre der Schlüssel mitlesbar');
        }

        $key = $this->authenticate($server);
        if ($key === null) {
            return $this->error(401, null, self::INVALID_REQUEST, 'API-Schlüssel fehlt oder ist ungültig', headers: ['WWW-Authenticate' => 'Bearer realm="Info-Hub"']);
        }
        if (strlen($body) > self::maxBodyBytes()) {
            return $this->error(413, null, self::INVALID_REQUEST, 'Anfrage zu groß');
        }

        $message = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return $this->error(400, null, self::PARSE_ERROR, 'Kein gültiges JSON');
        }
        if (!$this->isMessage($message)) {
            return $this->error(400, null, self::INVALID_REQUEST, 'Erwartet wird genau eine JSON-RPC-Nachricht');
        }
        if (!array_key_exists('id', $message)) {
            // Benachrichtigungen (z.B. notifications/initialized) brauchen keine Reaktion
            return ['status' => 202, 'headers' => [], 'body' => null];
        }

        $params = $message['params'] ?? [];
        $headerVersion = $server['HTTP_MCP_PROTOCOL_VERSION'] ?? null;
        $isStateless = isset($params['_meta'][self::META . 'protocolVersion']) || $headerVersion === self::STATELESS_VERSION;

        if ($message['method'] !== 'initialize' && $isStateless) {
            return $this->handleStateless($message, $params, $server, $key);
        }

        return $this->handleHandshake($message, $params, $headerVersion, $key);
    }

    private function handleHandshake(array $message, array $params, ?string $headerVersion, array $key): array {
        $id = $message['id'];
        if ($message['method'] !== 'initialize' && $headerVersion !== null && !in_array($headerVersion, self::HANDSHAKE_VERSIONS, true)) {
            return $this->unsupportedVersion($id, $headerVersion);
        }

        switch ($message['method']) {
            case 'initialize':
                $requested = $params['protocolVersion'] ?? null;
                return $this->result($id, [
                    'protocolVersion' => in_array($requested, self::HANDSHAKE_VERSIONS, true) ? $requested : self::HANDSHAKE_VERSIONS[0],
                    'capabilities' => ['tools' => new stdClass()],
                    'serverInfo' => self::SERVER_INFO,
                    'instructions' => McpTools::INSTRUCTIONS,
                ]);
            case 'ping':
                return $this->result($id, new stdClass());
            case 'tools/list':
                return $this->result($id, ['tools' => $this->tools->definitions()]);
            case 'tools/call':
                return $this->callTool($id, $params, $key);
            default:
                return $this->error(200, $id, self::METHOD_NOT_FOUND, 'Unbekannte Methode: ' . $message['method']);
        }
    }

    private function handleStateless(array $message, array $params, array $server, array $key): array {
        $id = $message['id'];
        $method = $message['method'];
        $meta = $params['_meta'] ?? [];
        $version = $meta[self::META . 'protocolVersion'] ?? null;

        if (!is_string($version) || !is_array($meta[self::META . 'clientCapabilities'] ?? null)) {
            return $this->error(400, $id, self::INVALID_PARAMS, 'params._meta braucht protocolVersion und clientCapabilities');
        }

        $expected = ['MCP-Protocol-Version' => $version, 'Mcp-Method' => $method];
        if ($method === 'tools/call') {
            $expected['Mcp-Name'] = $params['name'] ?? '';
        }
        foreach ($expected as $header => $value) {
            $actual = $this->decodeHeader($server['HTTP_' . strtoupper(strtr($header, '-', '_'))] ?? null);
            if ($actual !== $value) {
                return $this->error(400, $id, self::HEADER_MISMATCH, "Header mismatch: $header passt nicht zum Inhalt der Anfrage");
            }
        }
        if ($version !== self::STATELESS_VERSION) {
            return $this->unsupportedVersion($id, $version);
        }

        $cacheable = ['ttlMs' => self::LIST_TTL_MS, 'cacheScope' => 'private'];
        $complete = ['resultType' => 'complete', '_meta' => [self::META . 'serverInfo' => self::SERVER_INFO]];

        return match ($method) {
            'server/discover' => $this->result($id, $complete + $cacheable + [
                'supportedVersions' => $this->supportedVersions(),
                'capabilities' => ['tools' => new stdClass()],
                'instructions' => McpTools::INSTRUCTIONS,
            ]),
            'tools/list' => $this->result($id, $complete + $cacheable + ['tools' => $this->tools->definitions()]),
            'tools/call' => $this->callTool($id, $params, $key, $complete),
            default => $this->error(404, $id, self::METHOD_NOT_FOUND, "Unbekannte Methode: $method"),
        };
    }

    private function callTool(string|int $id, array $params, array $key, array $envelope = []): array {
        $name = $params['name'] ?? null;
        if (!is_string($name) || !$this->tools->has($name)) {
            return $this->error(200, $id, self::INVALID_PARAMS, 'Unbekanntes Werkzeug: ' . (is_string($name) ? $name : '?'));
        }

        // Fehler eines Werkzeugs sind Ergebnisse, keine Protokollfehler: So kann die KI darauf reagieren.
        [$isError, $text] = $this->tools->call($name, $params['arguments'] ?? [], $key);

        return $this->result($id, $envelope + ['content' => [['type' => 'text', 'text' => $text]], 'isError' => $isError]);
    }

    private function authenticate(array $server): ?array {
        // Unter CGI/FastCGI kommt der Header nur ueber die RewriteRule in backend/.htaccess an, teils mit REDIRECT_ davor
        $header = ($server['HTTP_AUTHORIZATION'] ?? '') ?: ($server['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
        $token = preg_match('/^Bearer\s+(\S+)$/i', trim($header), $match) === 1 ? $match[1] : trim($server['HTTP_X_API_KEY'] ?? '');
        $key = $token === '' ? null : $this->keys->authenticate($token);

        if ($key === null && $token !== '') {
            LogService::warning('MCP', 'Invalid API key');
        }

        return $key;
    }

    /**
     * Browser senden Origin mit. Eine fremde Website darf den Endpunkt nicht ueber den Browser eines Besuchers ansprechen.
     */
    private function isTrustedOrigin(array $server): bool {
        $origin = $server['HTTP_ORIGIN'] ?? '';
        if ($origin === '' || in_array($origin, self::TRUSTED_ORIGINS, true)) {
            return true;
        }

        return preg_replace('#^https?://#', '', $origin) === ($server['HTTP_HOST'] ?? '');
    }

    private function isMessage(mixed $message): bool {
        return is_array($message)
            && ($message['jsonrpc'] ?? null) === '2.0'
            && is_string($message['method'] ?? null)
            && (!array_key_exists('id', $message) || is_string($message['id']) || is_int($message['id']))
            && JsonSchema::errors($message['params'] ?? [], ['type' => 'object']) === [];
    }

    /**
     * Werte ausserhalb von ASCII stehen als "=?base64?...?=" im Header.
     */
    private function decodeHeader(mixed $value): ?string {
        if (!is_string($value)) {
            return null;
        }

        return preg_match('/^=\?base64\?(.*)\?=$/', $value, $match) === 1 ? (string) base64_decode($match[1]) : $value;
    }

    private function supportedVersions(): array {
        return [self::STATELESS_VERSION, ...self::HANDSHAKE_VERSIONS];
    }

    private function unsupportedVersion(string|int $id, string $requested): array {
        return $this->error(400, $id, self::UNSUPPORTED_VERSION, 'Unsupported protocol version', ['supported' => $this->supportedVersions(), 'requested' => $requested]);
    }

    private function result(string|int $id, array|stdClass $result): array {
        return $this->respond(200, ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result]);
    }

    private function error(int $status, string|int|null $id, int $code, string $message, ?array $data = null, array $headers = []): array {
        $error = ['code' => $code, 'message' => $message] + ($data === null ? [] : ['data' => $data]);

        return $this->respond($status, ['jsonrpc' => '2.0', 'id' => $id, 'error' => $error], $headers);
    }

    private function respond(int $status, array $payload, array $headers = []): array {
        return [
            'status' => $status,
            'headers' => $headers + ['Content-Type' => 'application/json', 'Cache-Control' => 'no-store'],
            'body' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE),
        ];
    }
}
