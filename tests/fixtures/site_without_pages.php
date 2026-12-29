<?php

/**
 * Feste Inhalte fuer den Vergleich "Website ohne Unterseiten" (tests/fixtures/site_without_pages.html).
 */
return [
    'settings' => [
        'site' => ['title' => 'Referenz', 'headerImage' => '/backend/media/header/kopf.jpg', 'footerText' => 'Fuß'],
        'theme' => ['backgroundColor' => '#f5f5f5', 'accentColor' => '#667eea', 'accentColor2' => '#48bb78', 'accentColor3' => '#ed8936', 'narrowLayout' => true, 'narrowWidth' => 960],
        'legal' => ['enabled' => true, 'imprint' => ['mode' => 'text', 'text' => '<p>Müller</p>'], 'privacy' => ['mode' => 'off']],
    ],
    'tiles' => [
        ['id' => 'tile_1', 'type' => 'infobox', 'position' => 10, 'size' => 'medium', 'style' => 'card', 'colorScheme' => 'accent1', 'data' => ['title' => 'Info', 'showTitle' => true, 'description' => 'Text']],
        ['id' => 'tile_2', 'type' => 'section', 'position' => 20, 'data' => ['title' => 'Abschnitt', 'backgroundMode' => 'accent2']],
        ['id' => 'tile_3', 'type' => 'link', 'position' => 30, 'size' => 'large', 'style' => 'flat', 'data' => ['title' => 'Link', 'url' => 'https://example.com']],
        ['id' => 'tile_4', 'type' => 'quote', 'position' => 40, 'visible' => false, 'data' => ['title' => 'Versteckt', 'quote' => 'x']],
    ],
];
