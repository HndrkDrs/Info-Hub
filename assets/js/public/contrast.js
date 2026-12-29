// Automatischer Text-Kontrast (WCAG-konform)
function adjustTextContrast() {
    function getLuminance(color) {
        let r, g, b;
        color = (color || '').trim();
        const rgbMatch = color.match(/rgba?\(\s*(\d+)\s*,\s*(\d+)\s*,\s*(\d+)/);
        if (rgbMatch) {
            r = parseInt(rgbMatch[1]); g = parseInt(rgbMatch[2]); b = parseInt(rgbMatch[3]);
            return (0.299 * r + 0.587 * g + 0.114 * b);
        }
        let hex = color.replace('#', '');
        if (hex.length === 3) hex = hex[0]+hex[0]+hex[1]+hex[1]+hex[2]+hex[2];
        if (hex.length !== 6) return 128;
        r = parseInt(hex.substr(0, 2), 16);
        g = parseInt(hex.substr(2, 2), 16);
        b = parseInt(hex.substr(4, 2), 16);
        if (isNaN(r) || isNaN(g) || isNaN(b)) return 128;
        return (0.299 * r + 0.587 * g + 0.114 * b);
    }
    function getCSSVar(name) {
        return getComputedStyle(document.documentElement).getPropertyValue(name).trim();
    }
    document.querySelectorAll('.tile.color-accent1, .tile.color-accent2, .tile.color-accent3').forEach(tile => {
        let bgColor = '#ffffff';
        if (tile.classList.contains('color-accent1')) {
            bgColor = getCSSVar('--accent-color');
        } else if (tile.classList.contains('color-accent2')) {
            bgColor = getCSSVar('--accent-color-2');
        } else if (tile.classList.contains('color-accent3')) {
            bgColor = getCSSVar('--accent-color-3');
        }
        const luminance = getLuminance(bgColor);
        if (luminance > 150) {
            tile.style.color = '#333333';
            tile.querySelectorAll('h3, p').forEach(el => el.style.color = '#333333');
        } else {
            tile.style.color = '#ffffff';
            tile.querySelectorAll('h3, p').forEach(el => el.style.color = '#ffffff');
        }
    });
}
