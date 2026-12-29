<?php

/**
 * Beschreibt die Felder eines Kachel-Typs als JSON Schema. Quelle ist TileBase::getFieldMeta(),
 * neue Typen und Felder erscheinen dadurch ohne weitere Pflege in der MCP-Schnittstelle.
 */
final class TileDataSchema {

    private const PATTERNS = [
        'date' => ['^\d{4}-\d{2}-\d{2}$', 'JJJJ-MM-TT'],
        'time' => ['^\d{2}:\d{2}$', 'HH:MM'],
        'color' => ['^#[0-9a-fA-F]{6}$', '#rrggbb'],
    ];

    private const NOTES = [
        'url' => 'vollständige Adresse mit https://',
        'image' => 'Pfad aus list_media oder upload_image',
        'file' => 'Pfad aus list_media (type: downloads)',
        'page' => 'ID aus list_pages, "start" für die Startseite',
    ];

    /**
     * @return array<string, mixed> Schema fuer das Feld "data" einer Kachel
     */
    public static function forTile(TileBase $tile): array {
        $properties = [];
        $required = [];
        foreach ($tile->getFieldMeta() as $name => $meta) {
            $properties[$name] = self::forField($meta);
            if (!empty($meta['required'])) {
                $required[] = $name;
            }
        }

        return ['type' => 'object', 'properties' => $properties, 'required' => $required, 'additionalProperties' => false];
    }

    /**
     * Kurzfassung fuer Werkzeug-Beschreibungen: Feldnamen, Pflichtfelder mit *.
     */
    public static function summary(TileBase $tile): string {
        $schema = self::forTile($tile);
        $fields = array_map(
            static fn(string $name): string => in_array($name, $schema['required'], true) ? "$name*" : $name,
            array_keys($schema['properties'])
        );

        return $tile->getDescription() . ' (' . implode(', ', $fields) . ')';
    }

    /**
     * Startwerte der Felder, wie sie auch das Editor-Formular vorbelegt.
     */
    public static function defaults(TileBase $tile): array {
        $fields = array_filter($tile->getFieldMeta(), static fn(array $meta): bool => array_key_exists('default', $meta));

        return array_map(static fn(array $meta): mixed => $meta['default'], $fields);
    }

    private static function forField(array $meta): array {
        $type = $meta['type'] ?? 'text';
        $notes = [$meta['label'] ?? '', $meta['hint'] ?? '', self::NOTES[$type] ?? ''];

        if ($type === 'checkbox') {
            $schema = ['type' => 'boolean'];
        } elseif ($type === 'number' || $type === 'range') {
            $schema = ['type' => 'number'] + (isset($meta['min'], $meta['max']) ? ['minimum' => $meta['min'], 'maximum' => $meta['max']] : []);
        } elseif ($type === 'select') {
            // PHP macht aus Schluesseln wie "0" Zahlen, gespeichert wird Text
            $schema = ['type' => 'string', 'enum' => array_map('strval', array_keys($meta['options']))];
            $notes[] = implode(', ', array_map(static fn($value, string $label): string => "$value = $label", array_keys($meta['options']), $meta['options']));
        } elseif (isset(self::PATTERNS[$type])) {
            [$pattern, $example] = self::PATTERNS[$type];
            $schema = ['type' => 'string', 'pattern' => $pattern];
            $notes[] = $example;
        } else {
            $schema = ['type' => 'string'];
        }

        if (isset($meta['visibleWhen'])) {
            $notes[] = 'wirkt nur bei ' . implode(', ', array_map(
                static fn(string $field, mixed $value): string => $field . ' = ' . json_encode($value, JSON_UNESCAPED_UNICODE),
                array_keys($meta['visibleWhen']),
                $meta['visibleWhen']
            ));
        }

        return $schema + ['description' => implode('; ', array_filter($notes))] + (array_key_exists('default', $meta) ? ['default' => $meta['default']] : []);
    }
}
