<?php
/**
 * AuthService - Email-Code-Authentifizierung
 * 
 * Flow:
 * 1. User gibt Email ein
 * 2. 6-stelliger Code wird generiert und per mail() versendet
 * 3. User gibt Code ein
 * 4. Session wird aktiviert (konfigurierbare Dauer)
 * 
 * Admins und Einladungen liegen in data/auth.json, getrennt von settings.json.
 * So setzt ein Backup-Restore der Inhalte keine Zugaenge zurueck.
 *
 * HINWEIS: config.php muss VOR diesem Service geladen werden.
 * Passiert zentral ueber backend/bootstrap.php in den Entry-Points.
 * Fallback-Werte im Konstruktor für Robustheit.
 */

require_once __DIR__ . '/LogService.php';
require_once __DIR__ . '/StorageService.php';
require_once __DIR__ . '/SecurityHelper.php';
require_once __DIR__ . '/LoginThrottle.php';

class AuthService {

    // Werte aus config.php (mit Fallbacks)
    private int $codeExpiry;
    private int $sessionExpiry;
    private int $maxAttempts;
    private int $warningBefore;
    private int $inviteExpiry;

    private StorageService $settingsStorage;
    private StorageService $authStorage;
    private LoginThrottle $throttle;

    public function __construct(
        ?StorageService $settingsStorage = null,
        ?StorageService $authStorage = null,
        ?LoginThrottle $throttle = null
    ) {
        // Werte aus config.php laden (mit Fallbacks)
        $this->codeExpiry = defined('LOGIN_CODE_EXPIRY') ? constant('LOGIN_CODE_EXPIRY') : 900;
        $this->sessionExpiry = defined('SESSION_TIMEOUT') ? constant('SESSION_TIMEOUT') : 3600;
        $this->maxAttempts = defined('MAX_LOGIN_ATTEMPTS') ? constant('MAX_LOGIN_ATTEMPTS') : 3;
        $this->warningBefore = defined('SESSION_WARNING_BEFORE') ? constant('SESSION_WARNING_BEFORE') : 300;
        $this->inviteExpiry = defined('ADMIN_INVITE_EXPIRY') ? constant('ADMIN_INVITE_EXPIRY') : 3600;
        
        // Debug: Log die geladenen Werte
        if (defined('DEBUG_MODE') && constant('DEBUG_MODE')) {
            LogService::debug('AuthService', 'Config loaded', [
                'sessionExpiry' => $this->sessionExpiry,
                'codeExpiry' => $this->codeExpiry,
                'maxAttempts' => $this->maxAttempts,
                'warningBefore' => $this->warningBefore,
                'SESSION_TIMEOUT_defined' => defined('SESSION_TIMEOUT'),
                'SESSION_TIMEOUT_value' => defined('SESSION_TIMEOUT') ? constant('SESSION_TIMEOUT') : 'not defined'
            ]);
        }
        
        $this->settingsStorage = $settingsStorage ?? new StorageService('settings.json');
        $this->authStorage = $authStorage ?? new StorageService('auth.json');
        $this->throttle = $throttle ?? LoginThrottle::fromConfig();
        $this->ensureSession();
    }

    /**
     * Normalisiert eine Email-Adresse
     */
    private function normalizeEmail(string $email): string {
        return strtolower(trim($email));
    }

    /**
     * Lädt Admins und Einladungen aus auth.json (['emails' => [...], 'invites' => [...]]).
     *
     * Migration: Aeltere Installationen speicherten den Block unter settings.json → auth.
     * Er wird einmalig nach auth.json uebernommen und erst nach erfolgreichem Schreiben
     * aus settings.json entfernt. Ein spaeter wieder auftauchender Block (z.B. aus einem
     * alten Backup) wird ignoriert und entfernt - auth.json bleibt die einzige Quelle.
     */
    private function loadAuth(): array {
        $isMigration = !$this->authStorage->exists();
        $raw = $isMigration ? $this->readLegacyAuthBlock() : $this->authStorage->read();

        $auth = [
            'emails' => is_array($raw['emails'] ?? null) ? $raw['emails'] : [],
            'invites' => is_array($raw['invites'] ?? null) ? $raw['invites'] : [],
        ];
        $auth['emails'] = array_values(array_filter($auth['emails'], static function($email): bool {
            return is_string($email) && trim($email) !== '';
        }));
        // Altformat mit einzelner Adresse
        if ($auth['emails'] === [] && !empty($raw['email']) && is_string($raw['email'])) {
            $auth['emails'] = [$raw['email']];
        }

        $changed = $isMigration || $auth !== $raw;
        if ($this->cleanupExpiredInvites($auth)) {
            $changed = true;
        }

        $stored = !$changed || $this->authStorage->write($auth);
        if ($stored) {
            $this->removeLegacyAuthBlock();
        }

        if ($isMigration && $stored) {
            LogService::info('AuthService', 'Auth data migrated to auth.json', ['admins' => count($auth['emails'])]);
        }

        return $auth;
    }

    private function readLegacyAuthBlock(): array {
        $settings = $this->settingsStorage->read();
        return is_array($settings['auth'] ?? null) ? $settings['auth'] : [];
    }

    private function removeLegacyAuthBlock(): void {
        $settings = $this->settingsStorage->read();
        if (array_key_exists('auth', $settings)) {
            unset($settings['auth']);
            $this->settingsStorage->write($settings);
        }
    }

    private function getSiteName(): string {
        $settings = $this->settingsStorage->read();
        return trim((string) ($settings['site']['title'] ?? '')) ?: 'Info-Hub';
    }

    /**
     * Entfernt abgelaufene Einladungen
     */
    private function cleanupExpiredInvites(array &$auth): bool {
        if (empty($auth['invites'])) {
            return false;
        }

        $now = time();
        // Abgelaufene Einladungen bleiben noch so lange wie ihre Gültigkeit war,
        // damit sendCode() eine hilfreiche "abgelaufen"-Meldung geben kann.
        // Danach werden sie beim nächsten Login (lazy) aufgeräumt.
        $gracePeriod = $this->inviteExpiry;
        $before = count($auth['invites']);

        $auth['invites'] = array_values(array_filter(
            $auth['invites'],
            fn($invite) => ($invite['expiresAt'] ?? 0) > ($now - $gracePeriod)
        ));

        return count($auth['invites']) !== $before;
    }

    /**
     * Findet eine gültige Einladung für eine Email
     */
    private function findInvite(array $auth, string $email): ?array {
        $email = $this->normalizeEmail($email);

        foreach ($auth['invites'] as $invite) {
            if ($this->normalizeEmail($invite['email'] ?? '') === $email) {
                return $invite;
            }
        }

        return null;
    }
    
    /**
     * Sendet Login-Code an die hinterlegte Email
     * 
     * @param string $email Eingegebene Email-Adresse
     * @return array ['success' => bool, 'message' => string]
     */
    public function sendCode(string $email): array {
        $lockMessage = $this->getLockMessage($this->getClientIp());
        if ($lockMessage !== null) {
            return ['success' => false, 'message' => $lockMessage];
        }

        $auth = $this->loadAuth();
        $email = $this->normalizeEmail($email);
        $adminEmails = $auth['emails'] ?? [];
        
        if (empty($adminEmails)) {
            LogService::error('AuthService', 'No admin email configured');
            return ['success' => false, 'message' => 'System nicht konfiguriert'];
        }

        // Prüfen ob Email autorisiert ist (Admin oder gültige Einladung)
        $isAdmin = in_array($email, array_map([$this, 'normalizeEmail'], $adminEmails), true);
        
        // Auch abgelaufene Einladungen suchen (vor Cleanup!) um bessere Fehlermeldung zu geben
        $invite = $isAdmin ? null : $this->findInvite($auth, $email);

        if (!$isAdmin && $invite && ($invite['expiresAt'] ?? 0) <= time()) {
            LogService::info('AuthService', 'Invite expired on login attempt', [
                'email' => $email,
                'expiredAt' => date('c', $invite['expiresAt'] ?? 0)
            ]);
            return ['success' => false, 'message' => 'Einladung ist abgelaufen. Bitte fordere eine neue Einladung an.'];
        }

        if (!$isAdmin && !$invite) {
            LogService::warning('AuthService', 'Invalid email attempt', ['email' => $email]);
            // Gleiche Antwort für Security (kein Hinweis ob Email existiert)
            return ['success' => true, 'message' => 'Falls die Email korrekt ist, wurde ein Code versendet'];
        }

        if (!$this->throttle->allowCodeRequest($email)) {
            LogService::warning('AuthService', 'Login code request limit reached', ['email' => $email]);
            // Gleiche Antwort wie oben, damit das Limit nicht verraet, ob die Adresse ein Admin ist
            return ['success' => true, 'message' => 'Falls die Email korrekt ist, wurde ein Code versendet'];
        }

        // Code generieren
        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        
        // In Session speichern
        $_SESSION['auth_code'] = $code;
        $_SESSION['auth_code_expires'] = time() + $this->codeExpiry;
        $_SESSION['auth_attempts'] = 0;
        $_SESSION['auth_email'] = $email;
        $_SESSION['auth_pending_email'] = $invite ? $email : null;
        
        // Email versenden
        $siteName = $this->getSiteName();
        $subject = "$siteName - Login-Code";
        
        // Email-Inhalt mit Sicherheitshinweisen
        $securityInfo = SecurityHelper::getEmailSecurityInfo();
        $codeExpiryMinutes = ceil($this->codeExpiry / 60);
        $message = "Dein Login-Code: $code\n\nGültig für {$codeExpiryMinutes} Minuten.\n\nFalls du diesen Code nicht angefordert hast, ignoriere diese Email.{$securityInfo}";
        
        $mailSent = $this->sendMail($email, $subject, $message);
        
        // DEVELOPMENT MODE: Wenn mail() fehlschlägt, Code in Session für Debug anzeigen
        if (!$mailSent) {
            LogService::error('AuthService', 'Failed to send email', [
                'email' => $email,
                'isAdmin' => $isAdmin,
                'isInvite' => ($invite !== null)
            ]);
            
            // Für Development: Code trotzdem in Session speichern und per Message zurückgeben
            if (defined('DEBUG_MODE') && constant('DEBUG_MODE')) {
                $_SESSION['debug_code_display'] = $code;
                LogService::warning('AuthService', 'DEBUG: Code will be displayed in UI', ['code' => $code]);
                return ['success' => true, 'message' => 'Email-Versand fehlgeschlagen. DEBUG: Code = ' . $code];
            }
            
            return ['success' => false, 'message' => 'Email konnte nicht versendet werden'];
        }
        
        LogService::info('AuthService', 'Login code sent', ['email' => $email]);
        return ['success' => true, 'message' => 'Falls die Email korrekt ist, wurde ein Code versendet'];
    }
    
    /**
     * Verifiziert den eingegebenen Code
     * 
     * @param string $inputCode Vom User eingegebener Code
     * @return array ['success' => bool, 'message' => string]
     */
    public function verifyCode(string $inputCode): array {
        // Rate Limiting (sessionuebergreifend je Client-IP)
        $clientIp = $this->getClientIp();
        $lockMessage = $this->getLockMessage($clientIp);
        if ($lockMessage !== null) {
            LogService::warning('AuthService', 'Login attempt while locked out');
            return ['success' => false, 'message' => $lockMessage];
        }

        // Code vorhanden?
        if (!isset($_SESSION['auth_code'])) {
            return ['success' => false, 'message' => 'Kein Code angefordert'];
        }

        // Code abgelaufen?
        if (time() > $_SESSION['auth_code_expires']) {
            unset($_SESSION['auth_code'], $_SESSION['auth_code_expires']);
            return ['success' => false, 'message' => 'Code ist abgelaufen'];
        }

        // Code vergleichen
        if (!hash_equals((string) $_SESSION['auth_code'], trim($inputCode))) {
            $_SESSION['auth_attempts'] = ($_SESSION['auth_attempts'] ?? 0) + 1;
            $codeAttemptsLeft = $this->maxAttempts - $_SESSION['auth_attempts'];
            $ipAttemptsLeft = $this->throttle->registerFailure($clientIp);

            if ($ipAttemptsLeft === 0) {
                unset($_SESSION['auth_code'], $_SESSION['auth_code_expires']);
                LogService::warning('AuthService', 'Login locked after max failed attempts');
                return ['success' => false, 'message' => (string) $this->getLockMessage($clientIp)];
            }

            if ($codeAttemptsLeft <= 0) {
                // Ein Code erlaubt nur begrenzt viele Versuche, auch ueber wechselnde IPs hinweg.
                unset($_SESSION['auth_code'], $_SESSION['auth_code_expires']);
                return ['success' => false, 'message' => 'Zu viele Fehlversuche für diesen Code. Bitte fordere einen neuen Code an.'];
            }

            $remaining = min($codeAttemptsLeft, $ipAttemptsLeft);
            return [
                'success' => false,
                'message' => 'Falscher Code. Noch ' . $remaining . ($remaining === 1 ? ' Versuch.' : ' Versuche.')
            ];
        }

        // Einladung prüfen/aktivieren (falls vorhanden)
        $pendingEmail = $_SESSION['auth_pending_email'] ?? null;
        if (!empty($pendingEmail)) {
            $auth = $this->loadAuth();
            $invite = $this->findInvite($auth, $pendingEmail);

            if (!$invite) {
                return ['success' => false, 'message' => 'Einladung ist nicht mehr gültig'];
            }

            // Einladung aktivieren
            $emails = $auth['emails'] ?? [];
            if (!in_array($pendingEmail, array_map([$this, 'normalizeEmail'], $emails), true)) {
                $auth['emails'][] = $pendingEmail;
            }

            // Einladung entfernen
            $auth['invites'] = array_values(array_filter(
                $auth['invites'],
                fn($i) => $this->normalizeEmail($i['email'] ?? '') !== $pendingEmail
            ));

            $this->authStorage->write($auth);
        }
        
        // Erfolg!
        // Session-ID regenerieren (Security: verhindert Session-Fixation)
        session_regenerate_id(true);
        
        $_SESSION['authenticated'] = true;
        $_SESSION['auth_time'] = time();
        
        // CSRF-Token generieren
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        
        unset($_SESSION['auth_code'], $_SESSION['auth_code_expires'], $_SESSION['auth_attempts'], $_SESSION['auth_pending_email']);
        $this->throttle->clearFailures($clientIp);

        LogService::success('AuthService', 'User authenticated', [
            'email' => $_SESSION['auth_email'] ?? 'unknown'
        ]);
        
        return ['success' => true, 'message' => 'Erfolgreich eingeloggt'];
    }
    
    /**
     * Prüft ob User authentifiziert ist
     */
    public function isAuthenticated(): bool {
        if (!isset($_SESSION['authenticated']) || $_SESSION['authenticated'] !== true) {
            return false;
        }
        
        // Session ablaufen lassen nach konfigurierter Zeit
        if (!isset($_SESSION['auth_time']) || time() - $_SESSION['auth_time'] > $this->sessionExpiry) {
            $this->logout();
            return false;
        }
        
        return true;
    }
    
    /**
     * Loggt User aus
     */
    public function logout(): void {
        LogService::info('AuthService', 'User logged out');
        session_destroy();
        session_start();
    }
    
    /**
     * Sperrmeldung fuer die Client-IP oder null, falls nicht gesperrt.
     */
    private function getLockMessage(string $clientIp): ?string {
        $seconds = $this->throttle->lockedSeconds($clientIp);
        if ($seconds <= 0) {
            return null;
        }

        $minutes = (int) ceil($seconds / 60);
        return 'Zu viele Versuche. Bitte warte ' . $minutes . ($minutes === 1 ? ' Minute.' : ' Minuten.');
    }

    /**
     * Client-IP fuer das Rate Limiting. Bewusst REMOTE_ADDR: Forwarded-Header sind faelschbar.
     */
    private function getClientIp(): string {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        return is_string($ip) && $ip !== '' ? $ip : 'unknown';
    }
    
    /**
     * Stellt sicher, dass Session gestartet ist
     */
    private function ensureSession(): void {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
    }

    /**
     * Versendet eine Email mit korrekten Headers
     * 
     * Zentrale Mail-Methode: Stellt sicher, dass From-Header,
     * Encoding und Envelope-Sender korrekt gesetzt sind.
     * Ohne das lehnen externe Mailserver die Mail ab.
     *
     * @param string $to Empfänger-Email
     * @param string $subject Betreff
     * @param string $message Nachrichtentext
     * @return bool true wenn mail() erfolgreich war
     */
    private function sendMail(string $to, string $subject, string $message): bool {
        $settings = $this->settingsStorage->read();
        $siteName = trim($settings['site']['title'] ?? '');
        
        // From-Adresse: Konfiguriert oder aus HTTP_HOST abgeleitet
        // MAIL_FROM_ADDRESS muss gesetzt werden, wenn die Subdomain
        // auf einem Server liegt, der nicht für diese Domain mailen darf (SPF).
        $configuredFrom = defined('MAIL_FROM_ADDRESS') ? constant('MAIL_FROM_ADDRESS') : '';

        if (!empty($configuredFrom) && filter_var($configuredFrom, FILTER_VALIDATE_EMAIL)) {
            $fromEmail = $this->normalizeEmail($configuredFrom);
        } else {
            $host = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost';
            $host = strtolower(trim((string)$host));
            $host = preg_replace('/:\d+$/', '', $host);
            $host = trim((string)$host, '.');

            if ($host === '' || $host === 'localhost') {
                $fromEmail = 'noreply@localhost';
            } else {
                $fromEmail = 'noreply@' . $host;
            }
        }

        if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL) && $fromEmail !== 'noreply@localhost') {
            LogService::error('AuthService', 'Invalid mail sender derived from host', [
                'configured_from' => $configuredFrom ?: '(not set)',
                'http_host' => $_SERVER['HTTP_HOST'] ?? null,
                'server_name' => $_SERVER['SERVER_NAME'] ?? null,
                'from_email' => $fromEmail
            ]);
            return false;
        }

        // From-Header: Mit oder ohne Display-Name
        if (!empty($siteName)) {
            // Display-Name RFC 2047 kodieren für Umlaute/Sonderzeichen
            $encodedName = '=?UTF-8?B?' . base64_encode($siteName) . '?=';
            $fromHeader = "{$encodedName} <{$fromEmail}>";
        } else {
            $fromHeader = $fromEmail;
        }
        
        // Subject RFC 2047 kodieren für Umlaute
        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';

        $headers  = "From: {$fromHeader}\r\n";
        $headers .= "Reply-To: {$fromEmail}\r\n";
        $headers .= "MIME-Version: 1.0\r\n";
        $headers .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $headers .= "Content-Transfer-Encoding: 8bit\r\n";
        $headers .= "X-Mailer: Info-Hub/1.0";

        $attempts = [
            [
                'label' => 'with_envelope_sender',
                'envelopeSender' => "-f{$fromEmail}"
            ],
            [
                'label' => 'without_envelope_sender',
                'envelopeSender' => null
            ]
        ];

        $attemptResults = [];

        if (defined('DEBUG_MODE') && constant('DEBUG_MODE')) {
            LogService::debug('AuthService', 'MAIL_DEBUG: Preparing to send', [
                'to' => $to,
                'subject_raw' => $subject,
                'subject_encoded' => $encodedSubject,
                'from_email' => $fromEmail,
                'from_header' => $fromHeader,
                'configured_from' => $configuredFrom ?: '(not set, using HTTP_HOST)',
                'headers_raw' => str_replace("\r\n", ' | ', $headers),
                'message_length' => strlen($message),
                'message_preview' => mb_substr($message, 0, 200),
                'php_mail_path' => ini_get('sendmail_path') ?: '(not set)',
                'php_mail_from' => ini_get('sendmail_from') ?: '(not set)',
                'smtp_host' => ini_get('SMTP') ?: '(not set)',
                'smtp_port' => ini_get('smtp_port') ?: '(not set)'
            ]);
        }

        foreach ($attempts as $attempt) {
            error_clear_last();

            if (!empty($attempt['envelopeSender'])) {
                $result = @mail($to, $encodedSubject, $message, $headers, $attempt['envelopeSender']);
            } else {
                $result = @mail($to, $encodedSubject, $message, $headers);
            }

            $lastError = error_get_last();
            $attemptResults[] = [
                'from_email' => $fromEmail,
                'label' => $attempt['label'],
                'result' => $result,
                'php_error' => $lastError['message'] ?? null,
                'php_error_type' => $lastError['type'] ?? null
            ];

            if (defined('DEBUG_MODE') && constant('DEBUG_MODE')) {
                LogService::debug('AuthService', 'MAIL_DEBUG: mail() returned', [
                    'to' => $to,
                    'from_email' => $fromEmail,
                    'attempt' => $attempt['label'],
                    'result' => $result ? 'TRUE (accepted by local MTA)' : 'FALSE (rejected)',
                    'php_error' => $lastError['message'] ?? null,
                    'php_error_type' => $lastError['type'] ?? null
                ]);
            }

            if ($result) {
                if ($attempt['label'] === 'without_envelope_sender') {
                    LogService::warning('AuthService', 'mail() fallback without envelope sender succeeded', [
                        'to' => $to,
                        'from_email' => $fromEmail,
                        'failed_attempt' => $attemptResults[0] ?? null
                    ]);
                }

                return true;
            }
        }

        LogService::error('AuthService', 'mail() rejected all send attempts', [
            'to' => $to,
            'from_email' => $fromEmail,
            'configured_from' => $configuredFrom ?: '(not set, using HTTP_HOST)',
            'attempts' => $attemptResults
        ]);

        return false;
    }
    
    /**
     * Gibt verbleibende Session-Zeit zurück
     */
    public function getRemainingSessionTime(): int {
        if (!$this->isAuthenticated()) {
            return 0;
        }
        
        return $this->sessionExpiry - (time() - $_SESSION['auth_time']);
    }
    
    /**
     * Gibt Session-Timeout zurück (für JS)
     */
    public function getSessionTimeout(): int {
        return $this->sessionExpiry;
    }
    
    /**
     * Gibt Warnung-Vorlauf zurück (für JS)
     */
    public function getSessionWarningBefore(): int {
        return $this->warningBefore;
    }

    /**
     * Gibt Admin-Emails zurück
     */
    public function getAdminEmails(): array {
        $auth = $this->loadAuth();
        return $auth['emails'] ?? [];
    }

    /**
     * Gibt offene Einladungen zurück
     */
    public function getPendingInvites(): array {
        $auth = $this->loadAuth();
        return $auth['invites'] ?? [];
    }

    /**
     * Erstellt eine neue Einladung
     */
    public function createInvite(string $email, string $createdBy = ''): array {
        $auth = $this->loadAuth();
        $email = $this->normalizeEmail($email);

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Ungültige Email-Adresse'];
        }

        $emails = $auth['emails'] ?? [];
        $emailsNormalized = array_map([$this, 'normalizeEmail'], $emails);

        if (in_array($email, $emailsNormalized, true)) {
            return ['success' => false, 'message' => 'Diese Email ist bereits Admin'];
        }

        foreach ($auth['invites'] as $invite) {
            if ($this->normalizeEmail($invite['email'] ?? '') === $email) {
                return ['success' => false, 'message' => 'Für diese Email existiert bereits eine Einladung'];
            }
        }

        $createdAt = time();
        $expiresAt = $createdAt + $this->inviteExpiry;

        $auth['invites'][] = [
            'email' => $email,
            'createdAt' => $createdAt,
            'expiresAt' => $expiresAt,
            'createdBy' => $createdBy
        ];

        $this->authStorage->write($auth);

        // Einladung per Email versenden (Link mit Prefill)
        $expiryMinutes = ceil($this->inviteExpiry / 60);
        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        // Basispfad dynamisch ermitteln (funktioniert auch in Unterverzeichnissen)
        $scriptPath = $_SERVER['SCRIPT_NAME'] ?? '';
        $backendPos = strpos($scriptPath, '/backend/');
        $basePath = ($backendPos !== false) ? substr($scriptPath, 0, $backendPos) : '';
        $inviteLink = $scheme . '://' . $host . $basePath . '/backend/login.php?email=' . urlencode($email);

        $message = "Du wurdest als Admin eingeladen.\n\n" .
                   "Bitte besuche innerhalb von {$expiryMinutes} Minuten folgenden Link und melde dich mit dieser Adresse an, um deinen Zugang zu aktivieren:\n" .
                   "$inviteLink\n\n" .
                   "Wenn du diese Einladung nicht erwartest, kannst du diese Email ignorieren.";

        $siteName = $this->getSiteName();
        $mailSent = $this->sendMail($email, "$siteName - Admin Einladung", $message);

        if (!$mailSent) {
            LogService::error('AuthService', 'Failed to send invite email', ['email' => $email]);
            if (defined('DEBUG_MODE') && constant('DEBUG_MODE')) {
                return ['success' => true, 'message' => 'Einladung erstellt. DEBUG: ' . $inviteLink];
            }
            return ['success' => false, 'message' => 'Einladung erstellt, aber Email-Versand fehlgeschlagen'];
        }

        LogService::info('AuthService', 'Invite created', ['email' => $email, 'createdBy' => $createdBy]);
        return ['success' => true, 'message' => 'Einladung wurde versendet'];
    }

    /**
     * Entfernt eine Admin-Email (letzte darf nicht gelöscht werden)
     */
    public function removeAdminEmail(string $email): array {
        $auth = $this->loadAuth();
        $email = $this->normalizeEmail($email);
        $emails = $auth['emails'] ?? [];
        $emailsNormalized = array_map([$this, 'normalizeEmail'], $emails);

        if (!in_array($email, $emailsNormalized, true)) {
            return ['success' => false, 'message' => 'Email nicht gefunden'];
        }

        if (count($emails) <= 1) {
            return ['success' => false, 'message' => 'Die letzte Admin-Email kann nicht gelöscht werden'];
        }

        $auth['emails'] = array_values(array_filter(
            $emails,
            fn($e) => $this->normalizeEmail($e) !== $email
        ));

        $this->authStorage->write($auth);
        LogService::info('AuthService', 'Admin email removed', ['email' => $email]);

        return ['success' => true, 'message' => 'Admin entfernt'];
    }

    /**
     * Entfernt eine offene Einladung
     */
    public function removeInvite(string $email): array {
        $auth = $this->loadAuth();
        $email = $this->normalizeEmail($email);

        $before = count($auth['invites'] ?? []);
        $auth['invites'] = array_values(array_filter(
            $auth['invites'] ?? [],
            fn($i) => $this->normalizeEmail($i['email'] ?? '') !== $email
        ));

        if (count($auth['invites']) === $before) {
            return ['success' => false, 'message' => 'Einladung nicht gefunden'];
        }

        $this->authStorage->write($auth);
        LogService::info('AuthService', 'Invite removed', ['email' => $email]);

        return ['success' => true, 'message' => 'Einladung entfernt'];
    }
}
