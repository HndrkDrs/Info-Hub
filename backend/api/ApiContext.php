<?php

class ApiContext {

    private AppContainer $container;

    private ?array $requestJson = null;

    public function __construct(AppContainer $container) {
        $this->container = $container;
    }

    public function auth(): AuthService {
        return $this->container->authService();
    }

    public function apiKeyService(): ApiKeyService {
        return $this->container->apiKeyService();
    }

    public function settingsService(): SettingsService {
        return $this->container->settingsService();
    }

    public function tileService(): TileService {
        return $this->container->tileService();
    }

    public function pageService(): PageService {
        return $this->container->pageService();
    }

    public function generatorService(): GeneratorService {
        return $this->container->generatorService();
    }

    public function backupService(): BackupService {
        return $this->container->backupService();
    }

    public function uploadService(): UploadService {
        return $this->container->uploadService();
    }

    public function readJsonRequest(): array {
        if (is_array($this->requestJson)) {
            return $this->requestJson;
        }

        $rawBody = file_get_contents('php://input');
        if (!is_string($rawBody) || trim($rawBody) === '') {
            $this->requestJson = [];
            return $this->requestJson;
        }

        $decoded = json_decode($rawBody, true);
        $this->requestJson = is_array($decoded) ? $decoded : [];

        return $this->requestJson;
    }

    public function readArrayPayload(string $postKey, string $bodyKey, array $default = []): array {
        $postValue = json_decode($_POST[$postKey] ?? 'null', true);
        if (is_array($postValue) && $postValue !== []) {
            return $postValue;
        }

        $requestData = $this->readJsonRequest();
        $bodyValue = $requestData[$bodyKey] ?? $default;
        return is_array($bodyValue) ? $bodyValue : $default;
    }

    public function requireStringParam(array $values, string $message): string {
        foreach ($values as $value) {
            if (!is_string($value)) {
                continue;
            }

            $trimmed = trim($value);
            if ($trimmed !== '') {
                return $trimmed;
            }
        }

        throw new InvalidArgumentException($message);
    }

    public function adminSnapshot(): array {
        return [
            'emails' => $this->auth()->getAdminEmails(),
            'invites' => $this->auth()->getPendingInvites(),
        ];
    }

    public function requestHost(): string {
        return $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? '';
    }

    public function authEmail(): string {
        return $_SESSION['auth_email'] ?? '';
    }
}