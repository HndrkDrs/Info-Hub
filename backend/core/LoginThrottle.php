<?php
/**
 * LoginThrottle - sessionuebergreifende Begrenzung von Login-Versuchen.
 *
 * Die Zaehler liegen in data/login_throttle.json statt in der Session, damit sie sich
 * nicht durch ein neues Session-Cookie zuruecksetzen lassen.
 *
 * - Fehlversuche je Client-IP: nach $maxFailures innerhalb von $lockoutSeconds wird die
 *   IP fuer $lockoutSeconds gesperrt. Bewusst nicht je Admin-Adresse, sonst koennte
 *   jeder einen Admin gezielt aussperren.
 * - Code-Anforderungen je Admin-Adresse: hoechstens $maxCodeRequests pro $codeWindowSeconds,
 *   damit niemand Admins mit Code-Mails flutet oder Codes in Serie erraet.
 *
 * Schluessel werden gehasht gespeichert (keine IPs/Adressen im Klartext) und nach Ablauf
 * des jeweiligen Zeitfensters automatisch verworfen.
 */

require_once __DIR__ . '/StorageService.php';

final class LoginThrottle {

    private StorageService $storage;
    private int $maxFailures;
    private int $lockoutSeconds;
    private int $maxCodeRequests;
    private int $codeWindowSeconds;
    /** @var callable(): int */
    private $clock;

    public function __construct(
        StorageService $storage,
        int $maxFailures,
        int $lockoutSeconds,
        int $maxCodeRequests,
        int $codeWindowSeconds,
        ?callable $clock = null
    ) {
        $this->storage = $storage;
        $this->maxFailures = max(1, $maxFailures);
        $this->lockoutSeconds = max(1, $lockoutSeconds);
        $this->maxCodeRequests = max(1, $maxCodeRequests);
        $this->codeWindowSeconds = max(1, $codeWindowSeconds);
        $this->clock = $clock ?? static fn(): int => time();
    }

    /**
     * Erstellt den Throttle mit den Werten aus config.php (mit Fallbacks).
     */
    public static function fromConfig(?StorageService $storage = null): self {
        $config = static fn(string $name, int $fallback): int => defined($name) ? (int) constant($name) : $fallback;

        return new self(
            $storage ?? new StorageService('login_throttle.json'),
            $config('MAX_LOGIN_ATTEMPTS', 3),
            $config('LOGIN_LOCKOUT_DURATION', 600),
            $config('MAX_LOGIN_CODE_REQUESTS', 5),
            $config('LOGIN_CODE_EXPIRY', 900)
        );
    }

    public function maxFailures(): int {
        return $this->maxFailures;
    }

    /**
     * Verbleibende Sperrzeit fuer eine IP in Sekunden (0 = nicht gesperrt).
     */
    public function lockedSeconds(string $ip): int {
        $entry = $this->load()['ip'][$this->key($ip)] ?? [];
        return max(0, (int) ($entry['lockedUntil'] ?? 0) - $this->now());
    }

    /**
     * Zaehlt einen Fehlversuch und sperrt die IP bei Erreichen des Limits.
     *
     * @return int Verbleibende Versuche bis zur Sperre (0 = jetzt gesperrt)
     */
    public function registerFailure(string $ip): int {
        $data = $this->load();
        $key = $this->key($ip);
        $failures = $data['ip'][$key]['failures'] ?? [];
        $failures[] = $this->now();

        $remaining = $this->maxFailures - count($failures);
        $data['ip'][$key] = ['failures' => $failures];
        if ($remaining <= 0) {
            $data['ip'][$key] = ['failures' => [], 'lockedUntil' => $this->now() + $this->lockoutSeconds];
            $remaining = 0;
        }

        $this->save($data);
        return $remaining;
    }

    public function clearFailures(string $ip): void {
        $data = $this->load();
        unset($data['ip'][$this->key($ip)]);
        $this->save($data);
    }

    /**
     * Prueft das Limit fuer Code-Anforderungen und zaehlt die Anforderung, falls erlaubt.
     */
    public function allowCodeRequest(string $email): bool {
        $data = $this->load();
        $key = $this->key(strtolower(trim($email)));
        $requests = $data['code'][$key] ?? [];

        if (count($requests) >= $this->maxCodeRequests) {
            return false;
        }

        $requests[] = $this->now();
        $data['code'][$key] = $requests;
        $this->save($data);
        return true;
    }

    private function load(): array {
        $data = $this->storage->read();
        $now = $this->now();
        $failureCutoff = $now - $this->lockoutSeconds;
        $codeCutoff = $now - $this->codeWindowSeconds;

        // Abgelaufene Eintraege verwerfen, damit die Datei klein bleibt.
        $ipEntries = [];
        foreach ((array) ($data['ip'] ?? []) as $key => $entry) {
            $failures = array_values(array_filter((array) ($entry['failures'] ?? []), static fn($ts) => (int) $ts > $failureCutoff));
            $lockedUntil = (int) ($entry['lockedUntil'] ?? 0);
            if ($failures !== [] || $lockedUntil > $now) {
                $ipEntries[$key] = $lockedUntil > $now ? ['failures' => $failures, 'lockedUntil' => $lockedUntil] : ['failures' => $failures];
            }
        }

        $codeEntries = [];
        foreach ((array) ($data['code'] ?? []) as $key => $timestamps) {
            $recent = array_values(array_filter((array) $timestamps, static fn($ts) => (int) $ts > $codeCutoff));
            if ($recent !== []) {
                $codeEntries[$key] = $recent;
            }
        }

        return ['ip' => $ipEntries, 'code' => $codeEntries];
    }

    private function save(array $data): void {
        if (!$this->storage->write($data)) {
            LogService::error('LoginThrottle', 'Could not persist login throttle state');
        }
    }

    private function key(string $value): string {
        return hash('sha256', $value);
    }

    private function now(): int {
        return (int) ($this->clock)();
    }
}
