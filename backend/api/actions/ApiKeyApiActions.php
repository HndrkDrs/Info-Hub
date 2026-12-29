<?php

class ApiKeyApiActions implements ApiActionGroupInterface {

    public function register(ApiContext $context, ApiResponder $responder): array {
        $withKeys = static fn(array $result): array => $result + ['keys' => $context->apiKeyService()->list()];

        return [
            'get_api_keys' => static function() use ($responder, $withKeys): void {
                $responder->success($withKeys([]));
            },

            // Einzige Antwort, die den Schluessel im Klartext enthaelt
            'create_api_key' => static function() use ($context, $responder, $withKeys): void {
                $name = $context->requireStringParam([$_POST['name'] ?? null], 'Name erforderlich');
                $responder->result($withKeys($context->apiKeyService()->create($name, $context->authEmail())));
            },

            'revoke_api_key' => static function() use ($context, $responder, $withKeys): void {
                $id = $context->requireStringParam([$_POST['id'] ?? null], 'Schlüssel-ID erforderlich');
                $responder->result($withKeys($context->apiKeyService()->revoke($id)));
            },
        ];
    }
}
