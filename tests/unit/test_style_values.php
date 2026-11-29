<?php

declare(strict_types=1);

require_once __DIR__ . '/../../backend/core/StyleValues.php';

function styleCheck(string $name, bool $condition): bool {
    echo ($condition ? '  ✅ ' : '  ❌ ') . $name . "\n";
    return $condition;
}

$keys = [
    'image' => 'img',
    'display' => 'display',
    'motionPercent' => 'motion',
    'overlayEnabled' => 'overlay',
    'overlayColorEnabled' => 'overlayColorOn',
    'overlayColor' => 'overlayColor',
    'overlayOpacity' => 'opacity',
    'overlayBlurEnabled' => 'blurOn',
    'overlayBlurStrength' => 'blur',
];

$full = StyleValues::imageBackground(
    ['img' => ' /backend/media/backgrounds/a.jpg ', 'display' => 'tile', 'motion' => '40', 'overlay' => true, 'overlayColor' => '#112233', 'opacity' => 50, 'blurOn' => true, 'blur' => 70],
    $keys,
    true,
    0
);
$invalid = StyleValues::imageBackground(
    ['img' => '/backend/media/../config.php', 'display' => 'x', 'motion' => 101, 'overlay' => true, 'overlayColorOn' => false, 'overlayColor' => 'red', 'opacity' => -1, 'blur' => 500],
    $keys,
    true,
    60
);
$notImageMode = StyleValues::imageBackground(['overlay' => true, 'blurOn' => true], $keys, false, 100);

$checks = [
    'Hex colors need exactly six hex digits' => StyleValues::isHexColor('#a1B2c3') && !StyleValues::isHexColor('#abc') && !StyleValues::isHexColor('red') && !StyleValues::isHexColor(null),
    'hexColor falls back for invalid values' => StyleValues::hexColor('nope', '#000000') === '#000000' && StyleValues::hexColor('#ffffff', '#000000') === '#ffffff',
    'percent accepts 0..100 and falls back otherwise' => StyleValues::percent('0', 35) === 0 && StyleValues::percent(100, 35) === 100 && StyleValues::percent(101, 35) === 35 && StyleValues::percent(null, 24) === 24,
    'Legacy motion maps viewport/fixed, parallax and the rest' => StyleValues::legacyMotionPercent('viewport') === 100 && StyleValues::legacyMotionPercent('fixed') === 100
        && StyleValues::legacyMotionPercent('parallax') === 60 && StyleValues::legacyMotionPercent('stretch') === 0,
    'Valid background keeps all values' => $full === [
        'image' => '/backend/media/backgrounds/a.jpg', 'display' => 'tile', 'motionPercent' => 40, 'overlayEnabled' => true,
        'overlayColorEnabled' => true, 'overlayBlurEnabled' => true, 'overlayColor' => '#112233', 'overlayOpacity' => 50, 'overlayBlurStrength' => 70,
    ],
    'Missing overlayColorEnabled counts as enabled (older data)' => $full['overlayColorEnabled'] === true,
    'Path traversal is rejected' => $invalid['image'] === '',
    'Invalid display falls back to cover' => $invalid['display'] === 'cover',
    'Out-of-range motion falls back to the legacy value' => $invalid['motionPercent'] === 60,
    'Explicitly disabled overlay color stays disabled' => $invalid['overlayColorEnabled'] === false,
    'Invalid overlay values fall back to defaults' => $invalid['overlayColor'] === '#000000' && $invalid['overlayOpacity'] === 35 && $invalid['overlayBlurStrength'] === 24,
    'Missing motion uses the legacy value' => $notImageMode['motionPercent'] === 100,
    'Overlay is off unless the background mode is image' => !$notImageMode['overlayEnabled'] && !$notImageMode['overlayColorEnabled'] && !$notImageMode['overlayBlurEnabled'],
];

echo "=== STYLE VALUES UNIT TEST ===\n\n";

$allPass = true;
foreach ($checks as $name => $result) {
    if (!styleCheck($name, $result)) {
        $allPass = false;
    }
}

echo "\n" . ($allPass ? '🎉 ALL CHECKS PASSED!' : '⚠️ SOME CHECKS FAILED!') . "\n";
exit($allPass ? 0 : 1);
