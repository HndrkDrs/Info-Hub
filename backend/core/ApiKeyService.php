<?php
/**
 * ApiKeyService - Schluessel fuer den Zugriff ohne Login, z.B. durch KI-Assistenten.
 *
 * Gespeichert wird nur der SHA-256-Hash. Ein langsamer Passwort-Hash ist unnoetig, weil die Schluessel
 * 256 Bit Zufall enthalten und sich nicht erraten lassen. Der Klartext verlaesst create() genau einmal.
 *
 * Wie auth.json gehoert api_keys.json nicht in Backups: Ein Restore darf keinen gesperrten Zugang zurueckbringen.
 */

class ApiKeyService {

    private const PREFIX = 'ih_';
    private const MAX_NAME_LENGTH = 60;
    private const LOCK = 'api_keys';
    /** Wie genau "zuletzt benutzt" ist. Erspart einen Schreibvorgang je Aufruf. */
    private const LAST_USED_RESOLUTION = 60;

    private StorageService $storage;

    public function __construct(?StorageService $storage = null) {
        $this->storage = $storage ?? new StorageService('api_keys.json');
    }

    /**
     * @return array<int, array<string, mixed>> Schluessel ohne Hash
     */
    public function list(): array {
        return array_map([$this, 'describe'], $this->storage->read());
    }

    /**
     * @return array ['success' => true, 'token' => Klartext, 'key' => array] oder ['success' => false, 'error' => string]
     */
    public function create(string $name, string $createdBy): array {
        $name = trim($name);
        $length = function_exists('mb_strlen') ? mb_strlen($name) : strlen($name);
        if ($name === '' || $length > self::MAX_NAME_LENGTH) {
            return $this->failure('Name erforderlich (höchstens ' . self::MAX_NAME_LENGTH . ' Zeichen)');
        }

        return FileLock::run(self::LOCK, function() use ($name, $createdBy): array {
            $keys = $this->storage->read();
            // Der Name steht im Log und an Backups, muss den Schluessel also eindeutig benennen.
            foreach ($keys as $key) {
                if (strcasecmp($key['name'], $name) === 0) {
                    return $this->failure('Einen Schlüssel mit diesem Namen gibt es schon');
                }
            }

            $token = self::PREFIX . rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $key = [
                'id' => 'key_' . bin2hex(random_bytes(6)),
                'name' => $name,
                'hash' => hash('sha256', $token),
                'hint' => substr($token, -4),
                'createdBy' => $createdBy,
                'created' => date('c'),
                'lastUsed' => null,
            ];
            $keys[] = $key;

            if (!$this->storage->write($keys)) {
                return $this->failure('Speichern fehlgeschlagen');
            }

            LogService::info('ApiKeyService', 'API key created', ['id' => $key['id'], 'name' => $name, 'by' => $createdBy]);

            return ['success' => true, 'token' => $token, 'key' => $this->describe($key)];
        });
    }

    public function revoke(string $id): array {
        $count = $this->removeWhere(static fn(array $key): bool => $key['id'] === $id);

        return $count > 0 ? ['success' => true] : $this->failure('Schlüssel nicht gefunden');
    }

    /**
     * Sperrt alle Schluessel eines Admins.
     */
    public function revokeCreatedBy(string $email): int {
        return $this->removeWhere(static fn(array $key): bool => strcasecmp(trim($key['createdBy']), trim($email)) === 0);
    }

    /**
     * @return array|null Schluessel ohne Hash, null bei ungueltigem Schluessel
     */
    public function authenticate(string $token): ?array {
        $hash = hash('sha256', $token);
        foreach ($this->storage->read() as $key) {
            if (hash_equals($key['hash'], $hash)) {
                $this->touch($key);
                return $this->describe($key);
            }
        }

        return null;
    }

    /**
     * Signiert einen Text im Namen eines Schluessels. Der Hash dient als Geheimnis, er verlaesst den Server nie.
     *
     * @return string|null null, wenn es den Schluessel nicht (mehr) gibt
     */
    public function sign(string $id, string $text): ?string {
        foreach ($this->storage->read() as $key) {
            if ($key['id'] === $id) {
                return hash_hmac('sha256', $text, $key['hash']);
            }
        }

        return null;
    }

    private function touch(array $key): void {
        if ($key['lastUsed'] !== null && time() - (int) strtotime($key['lastUsed']) < self::LAST_USED_RESOLUTION) {
            return;
        }

        // Unter der Sperre neu lesen, sonst koennte ein gerade widerrufener Schluessel zurueckkehren.
        FileLock::run(self::LOCK, function() use ($key): void {
            $keys = $this->storage->read();
            foreach ($keys as $index => $stored) {
                if ($stored['id'] === $key['id']) {
                    $keys[$index]['lastUsed'] = date('c');
                    $this->storage->write($keys);
                    return;
                }
            }
        });
    }

    private function removeWhere(callable $matches): int {
        return FileLock::run(self::LOCK, function() use ($matches): int {
            $keys = $this->storage->read();
            $removed = array_filter($keys, $matches);
            if ($removed === []) {
                return 0;
            }
            if (!$this->storage->write(array_values(array_diff_key($keys, $removed)))) {
                throw new RuntimeException('API-Schlüssel konnten nicht gesperrt werden');
            }

            LogService::info('ApiKeyService', 'API keys revoked', ['names' => array_column($removed, 'name')]);

            return count($removed);
        });
    }

    private function describe(array $key): array {
        unset($key['hash']);
        return $key;
    }

    private function failure(string $error): array {
        return ['success' => false, 'error' => $error];
    }
}
