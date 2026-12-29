<?php

/**
 * PreviewService - kurz gueltige Adressen, unter denen die Vorschau ohne Login zu sehen ist.
 *
 * Noetig, weil ein Screenshot-Browser keine Session hat. Das Token ist mit dem API-Schluessel signiert, der es
 * angefordert hat, und muss deshalb nirgends gespeichert werden. Wird der Schluessel widerrufen, ist es wertlos.
 */
final class PreviewService {

    public const LIFETIME = 900;

    /** Bildausschnitte in CSS-Pixeln. Groesser waeren sie fuer eine KI nicht mehr lesbar. */
    public const VIEWS = [
        'desktop' => ['width' => 1280, 'height' => 1400, 'scale' => 1.0],
        'mobile' => ['width' => 390, 'height' => 1000, 'scale' => 1.5],
    ];

    /** Hoehe der Zeile unter dem Ausschnitt, die sagt, wo auf der Seite er liegt */
    public const CAPTION_HEIGHT = 28;

    private ApiKeyService $keys;

    public function __construct(ApiKeyService $keys) {
        $this->keys = $keys;
    }

    public function createToken(string $keyId, ?int $expires = null): string {
        $expires ??= time() + self::LIFETIME;
        $signature = $this->keys->sign($keyId, "preview.$expires")
            ?? throw new InvalidArgumentException('API-Schlüssel nicht gefunden');

        return "$keyId.$expires.$signature";
    }

    public function isValid(string $token): bool {
        if (preg_match('/^(\w+)\.(\d{1,12})\.([0-9a-f]{64})$/D', $token, $match) !== 1 || (int) $match[2] < time()) {
            return false;
        }
        $expected = $this->keys->sign($match[1], "preview.{$match[2]}");

        return $expected !== null && hash_equals($expected, $match[3]);
    }

    /**
     * Seite, die einen Ausschnitt der Vorschau in fester Groesse zeigt.
     *
     * Ein Browser ohne Fenster kann per Kommandozeile weder schmaler als 500 Pixel werden noch eine gescrollte
     * Seite aufnehmen. In einem iframe geht beides, und mit dem Screenshot-Dienst sieht es genauso aus.
     */
    public function renderFrame(string $token, string $view, string $slug, int $part): string {
        $size = self::VIEWS[$view] ?? self::VIEWS['desktop'];
        $config = json_encode([
            'src' => 'preview.php?token=' . rawurlencode($token) . '#/' . rawurlencode($slug),
            'height' => $size['height'],
            'part' => max(1, $part),
        ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE);
        $caption = self::CAPTION_HEIGHT;

        return <<<HTML
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width">
<title>Vorschau</title>
<style>
body { margin: 0; overflow: hidden; background: #222; }
iframe { display: block; border: 0; width: {$size['width']}px; height: {$size['height']}px; background: #fff; }
p { margin: 0; width: {$size['width']}px; height: {$caption}px; font: 14px/{$caption}px sans-serif; color: #fff; text-align: center; }
</style>
</head>
<body>
<iframe title="Vorschau"></iframe>
<p>Seite wird geladen</p>
<script>
const { src, height, part } = $config;
const frame = document.querySelector('iframe');
const pause = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
frame.addEventListener('load', async () => {
    const page = frame.contentWindow;
    const root = frame.contentDocument.documentElement;
    const style = frame.contentDocument.createElement('style');
    // Die Seite blendet ihren Inhalt nach zwei gezeichneten Bildern ein (page.js). Ein Browser ohne Fenster zeichnet
    // die nicht verlaesslich vor der Aufnahme, deshalb hier sofort und ohne Uebergang.
    root.classList.replace('page-enter', 'page-ready');
    style.textContent = '::-webkit-scrollbar { display: none } *, *::before, *::after { transition: none !important }';
    root.append(style);
    // Ausschnitte ueberlappen etwas, damit an der Kante nichts zerschnitten bleibt
    const step = Math.round(height * 0.9);
    const lastTop = () => Math.max(0, root.scrollHeight - height);
    await pause(300);
    page.scrollTo({ top: Math.min((part - 1) * step, lastTop()), behavior: 'instant' });
    // Zeit fuer Bilder, die erst beim Hinscrollen laden
    await pause(900);
    for (const animation of frame.contentDocument.getAnimations()) {
        // Endlose Animationen haben kein Ende, zu dem man springen koennte
        if (Number.isFinite(animation.effect.getComputedTiming().endTime)) animation.finish();
    }
    const parts = Math.ceil(lastTop() / step) + 1;
    document.querySelector('p').textContent = 'Ausschnitt ' + Math.min(part, parts) + ' von ' + parts;
    document.documentElement.dataset.ready = 'true';
}, { once: true });
frame.src = src;
</script>
</body>
</html>
HTML;
    }
}
