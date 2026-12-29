<?php

declare(strict_types=1);

/**
 * Baut den MCP-Server gegen die Sandbox auf und spricht ihn wie ein HTTP-Client an.
 */
final class McpTestClient {

    public AppContainer $container;
    public string $token;
    private McpServer $server;
    private int $nextId = 1;

    public function __construct(string $keyName = 'Testschluessel') {
        $this->container = new AppContainer(dirname(__DIR__) . '/backend', RuntimePaths::backend() . '/config.php');
        $this->token = $this->container->apiKeyService()->create($keyName, 'admin@example.com')['token'];
        $this->server = new McpServer($this->container->apiKeyService(), new McpTools($this->container));
    }

    /** @return array{status: int, headers: array<string, string>, body: ?string, json: mixed} */
    public function send(array|string $body, array $server = []): array {
        $response = $this->server->handle(
            $server + ['REQUEST_METHOD' => 'POST', 'HTTP_HOST' => 'localhost', 'HTTP_AUTHORIZATION' => 'Bearer ' . $this->token],
            is_string($body) ? $body : json_encode($body)
        );

        return $response + ['json' => json_decode($response['body'] ?? 'null', true)];
    }

    public function request(string $method, array $params = [], array $server = []): array {
        return $this->send(['jsonrpc' => '2.0', 'id' => $this->nextId++, 'method' => $method] + ($params === [] ? [] : ['params' => $params]), $server);
    }

    /** @return array{error: bool, text: string, data: mixed} Ergebnis eines Werkzeugs */
    public function call(string $tool, array $arguments = []): array {
        $response = $this->request('tools/call', ['name' => $tool, 'arguments' => (object) $arguments]);
        $result = $response['json']['result'] ?? null;
        if ($result === null) {
            throw new RuntimeException("$tool: " . $response['body']);
        }
        $text = $result['content'][0]['text'];

        return ['error' => !empty($result['isError']), 'text' => $text, 'data' => json_decode($text, true)];
    }
}

function finishChecks(array $checks): never {
    $allPass = true;
    foreach ($checks as $name => $result) {
        $passed = $result === true;
        echo ($passed ? '  ✅ ' : '  ❌ ') . $name . ($passed || $result === false ? '' : ' -> ' . json_encode($result, JSON_UNESCAPED_UNICODE)) . "\n";
        $allPass = $allPass && $passed;
    }
    echo "\n" . ($allPass ? 'ALL CHECKS PASSED' : 'SOME CHECKS FAILED') . "\n";
    exit($allPass ? 0 : 1);
}
