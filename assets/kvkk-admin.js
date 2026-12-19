/*
 * KVKK > Ayarlar: renk seçiciler + çerez bandı canlı önizlemesi.
 * Düğme yazı rengi ve hover tonu, ön yüzde PHP'nin kullandığı formülün
 * aynısıyla hesaplanır (KVKK_Plugin::readable_text_color() / shade_hex()).
 */
jQuery(function ($) {
    var preview = document.getElementById('kvkk-color-preview');

    function normalizeHex(hex) {
        hex = String(hex || '').replace('#', '');
        if (hex.length === 3) {
            hex = hex[0] + hex[0] + hex[1] + hex[1] + hex[2] + hex[2];
        }
        return /^[0-9a-f]{6}$/i.test(hex) ? hex.toLowerCase() : null;
    }

    function readableTextColor(hex) {
        var h = normalizeHex(hex);
        if (!h) return '#ffffff';
        var lum = 0;
        [0.2126, 0.7152, 0.0722].forEach(function (weight, i) {
            var c = parseInt(h.substr(i * 2, 2), 16) / 255;
            c = c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
            lum += weight * c;
        });
        return lum > 0.179 ? '#111111' : '#ffffff';
    }

    function shadeHex(hex, ratio) {
        var h = normalizeHex(hex);
        if (!h) return hex;
        var out = '#';
        for (var i = 0; i < 3; i++) {
            var c = parseInt(h.substr(i * 2, 2), 16);
            c = ratio < 0 ? c * (1 + ratio) : c + (255 - c) * ratio;
            out += ('0' + Math.round(Math.max(0, Math.min(255, c))).toString(16)).slice(-2);
        }
        return out;
    }

    // Boş alan = ön yüzdeki varsayılan (data-css-default), seçicinin "Varsayılan"ı değil.
    function valueOf(option) {
        var input = $('.kvkk-color-field[name="' + option + '"]');
        var v = normalizeHex(input.val());
        return v ? '#' + v : input.data('css-default');
    }

    function apply() {
        if (!preview) return;
        var accent = valueOf('kvkk_plugin_color_accent');
        var accentText = readableTextColor(accent);
        preview.style.setProperty('--kvkk-accent', accent);
        preview.style.setProperty('--kvkk-accent-hover', shadeHex(accent, -0.18));
        preview.style.setProperty('--kvkk-accent-text', accentText);
        preview.style.setProperty('--kvkk-banner-bg', valueOf('kvkk_plugin_color_banner_bg'));
        preview.style.setProperty('--kvkk-banner-text', valueOf('kvkk_plugin_color_banner_text'));
        var auto = document.getElementById('kvkk-color-auto-text');
        if (auto) {
            auto.textContent = accentText === '#ffffff' ? auto.getAttribute('data-white') : auto.getAttribute('data-black');
        }
    }

    $('.kvkk-color-field').wpColorPicker({
        // Iris değeri input'a yazdıktan sonra okumak için bir tık ertele.
        change: function () { setTimeout(apply, 0); },
        clear: function () { setTimeout(apply, 0); }
    });
    $('.kvkk-color-field').on('input change', apply);
    apply();
});
