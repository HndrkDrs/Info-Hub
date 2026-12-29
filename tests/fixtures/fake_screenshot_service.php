<?php
// Router fuer php -S: verhaelt sich wie der Screenshot-Dienst von Cloudflare und merkt sich die Anfragen.
$log = getenv('FAKE_SERVICE_LOG');
if ($_SERVER['REQUEST_URI'] === '/ready') {
    echo 'ok';
    return;
}
$requests = is_file($log) ? json_decode(file_get_contents($log), true) : [];
$requests[] = ['uri' => $_SERVER['REQUEST_URI'], 'auth' => $_SERVER['HTTP_AUTHORIZATION'] ?? '', 'body' => json_decode(file_get_contents('php://input'), true)];
file_put_contents($log, json_encode($requests));

if (str_contains($_SERVER['REQUEST_URI'], '/konto-ungueltig/')) {
    http_response_code(403);
    header('Content-Type: application/json');
    echo '{"success":false,"errors":[{"code":10000,"message":"Authentication error"}]}';
    return;
}
if (count($requests) === 1) {
    // Gratis-Tarif: eine Anfrage alle 10 Sekunden
    http_response_code(429);
    header('Retry-After: 1');
    header('Content-Type: application/json');
    echo '{"success":false,"errors":[{"code":2001,"message":"Rate limit exceeded"}]}';
    return;
}
// Rauschen laesst sich schlecht komprimieren und erzwingt das Verkleinern
$image = imagecreatetruecolor(1280, 1428);
for ($y = 0; $y < 1428; $y += 2) {
    for ($x = 0; $x < 1280; $x += 2) {
        imagefilledrectangle($image, $x, $y, $x + 1, $y + 1, mt_rand(0, 0xFFFFFF));
    }
}
header('Content-Type: image/jpeg');
imagejpeg($image, null, 85);
