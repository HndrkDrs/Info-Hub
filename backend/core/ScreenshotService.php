<?php

/**
 * ScreenshotService - nimmt ein Bild einer Adresse auf.
 *
 * PHP kann keine Seite darstellen, das uebernimmt je nach config.php:
 * - SCREENSHOT_BROWSER: ein auf dem Server installiertes Chrome, Chromium oder Edge
 * - CLOUDFLARE_ACCOUNT_ID und CLOUDFLARE_API_TOKEN: der Dienst Browser Run, fuer Shared Hosting ohne eigenen Browser.
 *   Er ruft die Adresse von aussen auf und sieht damit den unveroeffentlichten Stand.
 *
 * Doku des Dienstes: https://developers.cloudflare.com/browser-run/quick-actions/screenshot-endpoint/
 */
final class ScreenshotService {

    /** claude.ai nimmt je Antwort rund 150.000 Zeichen an, Base64 macht aus 3 Bytes 4 Zeichen. */
    private const MAX_BYTES = 105000;
    private const BROWSER_TIMEOUT = 45;
    private const SERVICE_TIMEOUT = 60;
    private const MAX_RETRY_WAIT = 12;

    private string $browser;
    private string $accountId;
    private string $apiToken;
    private string $endpoint;

    /**
     * @param array{browser?: string, accountId?: string, apiToken?: string, endpoint?: string} $config
     */
    public function __construct(array $config) {
        $this->browser = $config['browser'] ?? '';
        $this->accountId = $config['accountId'] ?? '';
        $this->apiToken = $config['apiToken'] ?? '';
        $this->endpoint = $config['endpoint'] ?? 'https://api.cloudflare.com';
    }

    public static function fromConfig(): self {
        $value = static fn(string $name): string => defined($name) ? trim((string) constant($name)) : '';

        return new self([
            'browser' => $value('SCREENSHOT_BROWSER'),
            'accountId' => $value('CLOUDFLARE_ACCOUNT_ID'),
            'apiToken' => $value('CLOUDFLARE_API_TOKEN'),
        ]);
    }

    public function isConfigured(): bool {
        return $this->browser !== '' || ($this->accountId !== '' && $this->apiToken !== '');
    }

    /**
     * @param string $url Seite, die nach dem Aufbau data-ready am html-Element setzt (PreviewService::renderFrame())
     * @return array ['success' => true, 'data' => Bilddaten, 'mimeType' => string] oder ['success' => false, 'error' => string]
     */
    public function capture(string $url, int $width, int $height, float $scale = 1.0): array {
        @set_time_limit(self::SERVICE_TIMEOUT * 2 + self::MAX_RETRY_WAIT + 30);

        // Nacheinander: Mehrere Browser zugleich ueberlasten kleine Server, der Dienst drosselt ohnehin
        $result = FileLock::run('screenshot', fn(): array => $this->browser !== ''
            ? $this->captureWithBrowser($url, $width, $height, $scale)
            : $this->captureWithService($url, $width, $height, $scale));

        if (!$result['success']) {
            LogService::warning('ScreenshotService', 'Screenshot failed', ['error' => $result['error']]);
            return $result;
        }

        return ['success' => true] + $this->shrink($result['data']);
    }

    private function captureWithBrowser(string $url, int $width, int $height, float $scale): array {
        if (!function_exists('proc_open')) {
            return $this->failure('Der Server erlaubt PHP nicht, einen Browser zu starten (proc_open ist gesperrt).');
        }
        if (!@is_file($this->browser)) {
            return $this->failure('Der Browser aus SCREENSHOT_BROWSER wurde nicht gefunden.');
        }

        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'infohub-shot-' . bin2hex(random_bytes(6));
        if (!@mkdir($directory, 0700)) {
            return $this->failure('Das Temp-Verzeichnis ist nicht beschreibbar.');
        }

        try {
            $file = $directory . DIRECTORY_SEPARATOR . 'shot.png';
            $log = $directory . DIRECTORY_SEPARATOR . 'log.txt';
            $process = @proc_open([
                $this->browser,
                '--headless', '--disable-gpu', '--no-first-run', '--no-default-browser-check', '--hide-scrollbars',
                // Edge startet sich unter Windows sonst neu, und der gestartete Prozess endet vor dem Bild
                '--edge-skip-compat-layer-relaunch',
                '--user-data-dir=' . $directory . DIRECTORY_SEPARATOR . 'profile',
                // Der Browser misst das Fenster samt Rahmen und schneidet dann zu
                "--window-size=$width,$height",
                "--force-device-scale-factor=$scale",
                '--virtual-time-budget=8000',
                "--screenshot=$file",
                $url,
            ], [['pipe', 'r'], ['file', $log, 'a'], ['file', $log, 'a']], $pipes, null, null, ['bypass_shell' => true]);
            if (!is_resource($process)) {
                return $this->failure('Der Browser ließ sich nicht starten.');
            }
            fclose($pipes[0]);

            $deadline = microtime(true) + self::BROWSER_TIMEOUT;
            while (($running = proc_get_status($process)['running']) && microtime(true) < $deadline) {
                usleep(100000);
            }
            if ($running) {
                proc_terminate($process);
            }
            proc_close($process);

            $data = (string) @file_get_contents($file);
            if ($data === '') {
                LogService::warning('ScreenshotService', 'Browser output', ['output' => substr((string) @file_get_contents($log), -1000)]);
                return $this->failure($running ? 'Der Browser hat nicht rechtzeitig geantwortet.' : 'Der Browser hat kein Bild geliefert, Details stehen im Log.');
            }

            return ['success' => true, 'data' => $data];
        } finally {
            $this->removeDirectory($directory);
        }
    }

    private function captureWithService(string $url, int $width, int $height, float $scale): array {
        if (in_array(parse_url($url, PHP_URL_HOST), ['localhost', '127.0.0.1', '[::1]'], true)) {
            return $this->failure('Der Screenshot-Dienst erreicht nur öffentliche Adressen, nicht localhost. Lokal hilft SCREENSHOT_BROWSER.');
        }
        if (!function_exists('curl_init')) {
            return $this->failure('Für den Screenshot-Dienst fehlt die PHP-Erweiterung curl.');
        }

        $body = json_encode([
            'url' => $url,
            'viewport' => ['width' => $width, 'height' => $height, 'deviceScaleFactor' => $scale],
            'screenshotOptions' => ['type' => 'jpeg', 'quality' => 80],
            'gotoOptions' => ['waitUntil' => 'load', 'timeout' => 30000],
            'waitForSelector' => ['selector' => 'html[data-ready]', 'timeout' => 15000],
            // Eine haengende Einbettung soll nicht das ganze Bild verhindern
            'bestAttempt' => true,
        ], JSON_UNESCAPED_SLASHES);

        $response = $this->request($body);
        if ($response['status'] === 429) {
            sleep(max(1, min(self::MAX_RETRY_WAIT, $response['retryAfter'])));
            $response = $this->request($body);
        }

        if ($response['status'] === 200 && str_starts_with($response['type'], 'image/')) {
            return ['success' => true, 'data' => $response['body']];
        }

        $reason = json_decode($response['body'], true)['errors'][0]['message'] ?? $response['error'];

        return $this->failure("Der Screenshot-Dienst meldet einen Fehler (HTTP {$response['status']}): " . (is_string($reason) && $reason !== '' ? $reason : 'ohne Angabe')
            . ($response['status'] === 429 ? '. Das Kontingent ist ausgeschöpft, versuche es später noch einmal.' : ''));
    }

    /**
     * @return array{status: int, type: string, body: string, error: string, retryAfter: int}
     */
    private function request(string $body): array {
        $retryAfter = 0;
        $curl = curl_init($this->endpoint . '/client/v4/accounts/' . rawurlencode($this->accountId) . '/browser-run/screenshot?cacheTTL=0');
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $this->apiToken, 'Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => self::SERVICE_TIMEOUT,
            CURLOPT_HEADERFUNCTION => static function($curl, string $line) use (&$retryAfter): int {
                if (stripos($line, 'Retry-After:') === 0) {
                    $retryAfter = (int) trim(substr($line, 12));
                }
                return strlen($line);
            },
        ]);
        $response = curl_exec($curl);

        return [
            'status' => (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
            'type' => (string) curl_getinfo($curl, CURLINFO_CONTENT_TYPE),
            'body' => is_string($response) ? $response : '',
            'error' => curl_error($curl),
            'retryAfter' => $retryAfter,
        ];
    }

    /**
     * Verkleinert ein Bild, bis es in eine Antwort passt: erst staerker komprimieren, dann weniger Pixel.
     *
     * @return array{data: string, mimeType: string}
     */
    private function shrink(string $data): array {
        $mimeType = getimagesizefromstring($data)['mime'] ?? 'image/png';
        $image = function_exists('imagecreatefromstring') ? @imagecreatefromstring($data) : false;
        if ($image === false || ($mimeType === 'image/jpeg' && strlen($data) <= self::MAX_BYTES)) {
            return ['data' => $data, 'mimeType' => $mimeType];
        }

        foreach ([[1.0, 82], [1.0, 65], [1.0, 50], [0.8, 50], [0.6, 45], [0.4, 40]] as [$factor, $quality]) {
            $candidate = $factor === 1.0 ? $image : imagescale($image, (int) round(imagesx($image) * $factor));
            ob_start();
            imagejpeg($candidate, null, $quality);
            $data = (string) ob_get_clean();
            if (strlen($data) <= self::MAX_BYTES) {
                break;
            }
        }

        return ['data' => $data, 'mimeType' => 'image/jpeg'];
    }

    private function removeDirectory(string $directory): void {
        // Unter Windows gibt der Browser Dateien seines Profils manchmal erst kurz nach dem Ende frei
        for ($attempt = 0; is_dir($directory) && $attempt < 10; $attempt++) {
            if ($attempt > 0) {
                usleep(200000);
            }
            $items = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($items as $item) {
                $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
            }
            @rmdir($directory);
            clearstatcache();
        }
    }

    private function failure(string $error): array {
        return ['success' => false, 'error' => $error];
    }
}
