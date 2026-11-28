<?php

/**
 * Schreibt JSON-Antworten der API.
 *
 * Vertrag: Jede Fehlerantwort ({"success": false}) enthaelt "error" als lesbaren Text.
 * Services liefern Fehler teils als "errors" (Liste, z.B. Validierung) oder "message";
 * diese Felder bleiben erhalten, "error" wird bei Bedarf daraus abgeleitet.
 */
class ApiResponder {

    public function json(array $payload, int $status = 200): void {
        if (($payload['success'] ?? null) === false && !$this->hasText($payload['error'] ?? null)) {
            $payload['error'] = $this->describeFailure($payload);
        }

        http_response_code($status);
        echo json_encode($payload);
    }

    public function success(array $payload = [], int $status = 200): void {
        $this->json(['success' => true] + $payload, $status);
    }

    public function result(array $result, int $failureStatus = 400): void {
        $this->json($result, !empty($result['success']) ? 200 : $failureStatus);
    }

    private function describeFailure(array $payload): string {
        $errors = array_values(array_filter((array) ($payload['errors'] ?? []), [$this, 'hasText']));
        if ($errors !== []) {
            return implode(', ', $errors);
        }

        if ($this->hasText($payload['message'] ?? null)) {
            return $payload['message'];
        }

        return 'Unbekannter Fehler';
    }

    private function hasText($value): bool {
        return is_string($value) && trim($value) !== '';
    }
}
