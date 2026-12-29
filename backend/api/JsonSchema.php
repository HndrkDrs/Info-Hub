<?php

/**
 * Prueft Werte gegen den Teil von JSON Schema, den die MCP-Werkzeuge benutzen:
 * type, enum, pattern, minimum, maximum, items, minItems, properties, required, additionalProperties: false.
 */
final class JsonSchema {

    /**
     * @return string[] Fehlermeldungen mit Pfad zum Wert, leer = gueltig
     */
    public static function errors(mixed $value, array $schema, string $path = ''): array {
        $label = $path === '' ? 'Eingabe' : $path;

        if (!self::hasType($value, $schema['type'])) {
            return ["$label: erwartet " . self::TYPE_NAMES[$schema['type']]];
        }
        if (isset($schema['enum']) && !in_array($value, $schema['enum'], true)) {
            return ["$label: erlaubt sind " . implode(', ', $schema['enum'])];
        }
        if (isset($schema['pattern']) && preg_match('/' . $schema['pattern'] . '/D', $value) !== 1) {
            return ["$label: ungültiges Format" . (isset($schema['description']) ? " ({$schema['description']})" : '')];
        }
        if ((isset($schema['minimum']) && $value < $schema['minimum']) || (isset($schema['maximum']) && $value > $schema['maximum'])) {
            return ["$label: muss zwischen {$schema['minimum']} und {$schema['maximum']} liegen"];
        }

        return match ($schema['type']) {
            'array' => self::listErrors($value, $schema, $label),
            'object' => self::objectErrors($value, $schema, $path),
            default => [],
        };
    }

    private const TYPE_NAMES = [
        'string' => 'Text',
        'boolean' => 'true oder false',
        'number' => 'eine Zahl',
        'integer' => 'eine ganze Zahl',
        'array' => 'eine Liste',
        'object' => 'ein Objekt',
    ];

    private static function hasType(mixed $value, string $type): bool {
        return match ($type) {
            'string' => is_string($value),
            'boolean' => is_bool($value),
            'number' => is_int($value) || is_float($value),
            'integer' => is_int($value),
            'array' => is_array($value) && self::isList($value),
            // json_decode() macht aus {} und [] dasselbe leere Array
            'object' => is_array($value) && ($value === [] || !self::isList($value)),
        };
    }

    /** Wie array_is_list(), das es erst ab PHP 8.1 gibt. */
    private static function isList(array $value): bool {
        return $value === [] || array_keys($value) === range(0, count($value) - 1);
    }

    private static function listErrors(array $list, array $schema, string $label): array {
        if (count($list) < ($schema['minItems'] ?? 0)) {
            return ["$label: darf nicht leer sein"];
        }

        $errors = [];
        foreach ($list as $index => $item) {
            $errors = array_merge($errors, self::errors($item, $schema['items'], "{$label}[$index]"));
        }

        return $errors;
    }

    private static function objectErrors(array $object, array $schema, string $path): array {
        $prefix = $path === '' ? '' : "$path.";
        $properties = $schema['properties'] ?? [];
        $errors = [];

        foreach ($schema['required'] ?? [] as $name) {
            if (!array_key_exists($name, $object)) {
                $errors[] = "$prefix$name: fehlt";
            }
        }
        foreach ($object as $name => $value) {
            if (isset($properties[$name])) {
                $errors = array_merge($errors, self::errors($value, $properties[$name], "$prefix$name"));
            } elseif (($schema['additionalProperties'] ?? true) === false) {
                $errors[] = "$prefix$name: unbekannt, möglich sind " . (implode(', ', array_keys($properties)) ?: 'keine Angaben');
            }
        }

        return $errors;
    }
}
