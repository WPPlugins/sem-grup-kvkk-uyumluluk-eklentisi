<?php
/**
 * Harita ve harici içerik (Google Haritalar, YouTube, Vimeo) gömmelerini
 * rızaya bağlar. Bu gömmeler sayfa açılır açılmaz sağlayıcının çerezlerini
 * bırakır; çerez bandında "Reddet" seçilse bile yüklenmeleri rızayı
 * anlamsız kılar.
 *
 * Yöntem: ön yüz çıktısının tamamı tamponlanır (ob_start) — böylece yazı
 * içeriği, Elementor/tema widget'ları ve kısa kodlar aynı yerden yakalanır.
 * Eşleşen her <iframe>'in src'si data-kvkk-src'ye taşınır ve iframe bir yer
 * tutucuyla sarılır. assets/kvkk-plugin.js, `external` kategorisine rıza
 * verildiğinde (bant, tercihler ya da yer tutucudaki düğme) src'yi geri
 * koyar — sayfa yenilenmeden.
 *
 * Çerez durumundan bağımsız olarak HER ZAMAN engellenir: önbellek
 * eklentileri sayfayı bir kez üretip herkese sunduğu için, onay vermiş bir
 * ziyaretçi için üretilmiş engelsiz HTML onay vermemiş ziyaretçilere de
 * gidebilir. Etkinleştirme her zaman tarayıcıda yapılır.
 *
 * @package sem-grup-kvkk-uyumluluk-eklentisi
 */

if (!defined('ABSPATH')) {
    exit;
}

class KVKK_Embed_Blocker {
    const CATEGORY = 'external';
    const OPTION_ENABLED = 'kvkk_plugin_block_embeds';
    const OPTION_VIDEOS = 'kvkk_plugin_block_video_embeds';

    public static function init() {
        add_action('template_redirect', [__CLASS__, 'start_buffer'], 0);
        add_filter('kvkk_plugin_cookie_categories', [__CLASS__, 'register_category']);
    }

    public static function is_enabled() {
        return 'yes' === get_option(self::OPTION_ENABLED, 'yes');
    }

    public static function videos_enabled() {
        return self::is_enabled() && 'yes' === get_option(self::OPTION_VIDEOS, 'yes');
    }

    /**
     * Engellenen sağlayıcılar: ad => src içinde aranacak parçalar.
     * `kvkk_plugin_embed_providers` filtresiyle genişletilebilir.
     */
    public static function get_providers() {
        $providers = [
            'Google Maps' => ['google.com/maps', 'maps.google.', 'maps.googleapis.com'],
        ];
        if (self::videos_enabled()) {
            $providers['YouTube'] = ['youtube.com/embed', 'youtube-nocookie.com/embed'];
            $providers['Vimeo'] = ['player.vimeo.com/video'];
        }
        return apply_filters('kvkk_plugin_embed_providers', $providers);
    }

    public static function register_category($categories) {
        if (!self::is_enabled()) {
            return $categories;
        }
        $categories[self::CATEGORY] = [
            'label' => __('Maps & external content', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'description' => __('Embedded content from other sites, such as Google Maps or videos. These providers may set their own cookies.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'locked' => false,
        ];
        return $categories;
    }

    public static function start_buffer() {
        if (!self::is_enabled() || is_admin() || wp_doing_ajax() || wp_is_json_request() || is_feed() || is_embed()) {
            return;
        }
        if ((defined('REST_REQUEST') && REST_REQUEST) || is_customize_preview()) {
            return;
        }
        // Sayfa oluşturucu düzenleyici önizlemesinde (Elementor) içerik engellenmesin;
        // değer okunmuyor, yalnızca anahtarın varlığına bakılıyor.
        if (isset($_GET['elementor-preview'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            return;
        }
        if (!apply_filters('kvkk_plugin_embed_blocker_active', true)) {
            return;
        }
        ob_start([__CLASS__, 'filter_html']);
    }

    /**
     * HTML içindeki eşleşen iframe'leri yer tutucuyla sarar. Zaten işlenmiş
     * (data-kvkk-src) ya da `data-kvkk-ignore` taşıyan iframe'lere dokunmaz.
     */
    public static function filter_html($html) {
        if (!is_string($html) || false === stripos($html, '<iframe')) {
            return $html;
        }
        $providers = self::get_providers();
        if (empty($providers)) {
            return $html;
        }

        // Metinler dil bazlı ayarlardan (bkz. KVKK_Plugin::get_visitor_text_defaults()).
        $texts = KVKK_Plugin::$instance ? KVKK_Plugin::$instance->get_settings() : [];
        $texts += [
            'embed_notice' => 'This content is provided by %s. Loading it may let the provider set cookies.',
            'embed_button' => 'Show content',
        ];
        if (false === strpos($texts['embed_notice'], '%s')) {
            $texts['embed_notice'] .= ' (%s)';
        }

        $result = preg_replace_callback('/(<iframe\b[^>]*>)(.*?<\/iframe\s*>)/is', function ($m) use ($providers, $texts) {
            $tag = $m[1];
            if (false !== stripos($tag, 'data-kvkk-src') || false !== stripos($tag, 'data-kvkk-ignore')) {
                return $m[0];
            }
            if (!preg_match('/\ssrc\s*=\s*(["\'])(.*?)\1/i', $tag, $src_match)) {
                return $m[0];
            }
            $src = html_entity_decode($src_match[2], ENT_QUOTES);
            $provider = self::match_provider($src, $providers);
            if (null === $provider) {
                return $m[0];
            }

            // src → data-kvkk-src (orijinal kaçışlı değer olduğu gibi taşınır).
            $blocked = str_replace($src_match[0], ' data-kvkk-src=' . $src_match[1] . $src_match[2] . $src_match[1], $tag) . $m[2];

            $style = '';
            if (preg_match('/\swidth\s*=\s*(["\']?)(\d+)\1/i', $tag, $w)) {
                $style .= 'max-width:' . (int) $w[2] . 'px;';
            }
            if (preg_match('/\sheight\s*=\s*(["\']?)(\d+)\1/i', $tag, $h)) {
                $style .= 'min-height:' . (int) $h[2] . 'px;';
            }

            // Yöneticinin yazdığı metinde fazladan % olabilir; sprintf yerine düz değiştirme.
            $notice = str_replace('%s', $provider, $texts['embed_notice']);

            // <div> yerine display:block <span>: iframe çoğu zaman <p> içinde
            // durur, <div> orada paragrafı bölüp düzeni bozar.
            return '<span class="kvkk-embed" data-kvkk-category="' . esc_attr(self::CATEGORY) . '"' . ($style ? ' style="' . esc_attr($style) . '"' : '') . '>'
                . $blocked
                . '<span class="kvkk-embed__placeholder">'
                . '<span class="kvkk-embed__text">' . esc_html($notice) . '</span>'
                . '<button type="button" class="kvkk-embed__button">' . esc_html($texts['embed_button']) . '</button>'
                . '</span>'
                . '</span>';
        }, $html);

        // Çok büyük sayfada PCRE sınırı aşılırsa null döner: sayfayı boş bırakma.
        return null === $result ? $html : $result;
    }

    private static function match_provider($src, $providers) {
        foreach ($providers as $name => $needles) {
            foreach ((array) $needles as $needle) {
                if ('' !== $needle && false !== stripos($src, $needle)) {
                    return $name;
                }
            }
        }
        return null;
    }
}
