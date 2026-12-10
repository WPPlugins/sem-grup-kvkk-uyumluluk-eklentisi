<?php
/**
 * Plugin Name: SEM GRUP KVKK Uyumluluk Eklentisi
 * Description: Helps Turkish tourism sites publish KVKK (privacy) texts, cookie policy, cancellation terms, sustainability statement, and general sales terms via shortcodes, optional linked pages, a cookie notice bar, and a consent checkbox.
 * Version: 1.0.7
 * Author: SEM GRUP - Şafak TOPALLAR
 * Author URI: https://www.semgrup.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: sem-grup-kvkk-uyumluluk-eklentisi
 * Domain Path: /languages
 */

if (!defined('ABSPATH')) {
    exit;
}

add_action('init', static function () {
    // Eklentiyle gelen çeviriler (languages/). WordPress 6.7 öncesinde kendiliğinden yüklenmez.
    load_plugin_textdomain('sem-grup-kvkk-uyumluluk-eklentisi', false, dirname(plugin_basename(__FILE__)) . '/languages'); // phpcs:ignore PluginCheck.CodeAnalysis.DiscouragedFunctions.load_plugin_textdomainFound
});

/*
 * KVKK Pro ile çakışma koruması.
 *
 * Pro (kvkk-uyumluluk-pro) aynı KVKK_Plugin sınıfını tanımlar. Pro etkinse
 * ücretsiz sürüm hiçbir sınıf/işlev tanımlamaz, yalnız bir uyarı gösterir.
 * Sınıf bildirimi aşağıda koşulun İÇİNDE olmak zorunda: PHP koşulsuz sınıfı
 * dosyayı derlerken tanımlar, baştaki bir "return" bunu önleyemez.
 * Etkin eklenti listesine de bakılır, çünkü Pro her istekte bu dosyadan
 * önce yüklenmiş olmayabilir.
 */
if (
    defined('KVKK_PRO_VERSION')
    || preg_grep(
        '#(^|/)kvkk-uyumluluk-pro\.php$#',
        array_merge(
            (array) get_option('active_plugins', []),
            array_keys((array) get_site_option('active_sitewide_plugins', []))
        )
    )
) :

add_action('admin_notices', static function () {
    if (!current_user_can('activate_plugins')) {
        return;
    }
    echo '<div class="notice notice-warning is-dismissible"><p>'
        . esc_html__('The free version was not run because KVKK Pro is active. You can deactivate the free version; your settings are kept.', 'sem-grup-kvkk-uyumluluk-eklentisi')
        . '</p></div>';
});

elseif (!class_exists('KVKK_Plugin')) :

/**
 * Ana eklenti sınıfı.
 *
 * - Ayarları WordPress options tablosunda saklar.
 * - İçerikleri dil bazlı yönetir (tek veya çok dilli siteler).
 * - Kısa kodlar üzerinden seçili sayfa içeriğini veya ayarlardaki metni gösterir.
 * - Çerez bilgilendirme bandını ve KVKK onay kutusunu çıktılar.
 */
class KVKK_Plugin {
    /** Ayarların saklandığı option key. */
    const OPTION_NAME = 'kvkk_plugin_settings';
    /** Çerez bandı için kullanılan cookie adı. */
    const COOKIE_NAME = 'kvkk_cookie_consent';
    /** Eklenti sürümü (asset cache-busting için de kullanılır). */
    const VERSION = '1.0.7';

    /** Desteklenen diller: kod => etiket (filter ile genişletilebilir). */
    public static function get_available_languages() {
        return apply_filters('kvkk_plugin_languages', [
            'tr' => 'Türkçe',
            'en' => 'English',
        ]);
    }

    /** Sitede görüntüleme dilini döndürür (Polylang, WPML veya WordPress locale). */
    public function get_current_language() {
        if (function_exists('pll_current_language')) {
            $lang = pll_current_language();
            if (is_string($lang) && $lang !== '') {
                return $lang;
            }
        }
        if (defined('ICL_LANGUAGE_CODE') && ICL_LANGUAGE_CODE) {
            return ICL_LANGUAGE_CODE;
        }
        if (has_filter('wpml_current_language')) {
            $lang = apply_filters('wpml_current_language', null); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML'in kendi filtresi.
            if (is_string($lang) && $lang !== '') {
                return $lang;
            }
        }
        $locale = get_locale();
        return $locale === 'tr_TR' ? 'tr' : (substr($locale, 0, 2) ?: 'tr');
    }

    /** Admin panelde düzenlenen dili döndürür (üstteki dil seçim kutusuna göre). */
    public function get_editing_language() {
        if (is_admin() && isset($_REQUEST['kvkk_lang']) && is_string($_REQUEST['kvkk_lang'])) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- yalnız hangi dil sekmesinin gösterileceğini seçer, durum değiştirmez.
            $requested = sanitize_text_field(wp_unslash($_REQUEST['kvkk_lang'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- bkz. üst satır.
            $languages = self::get_available_languages();
            if (isset($languages[$requested])) {
                return $requested;
            }
        }
        return $this->get_current_language();
    }

    public function __construct() {
        add_action('init', [$this, 'register_shortcodes']);
        add_action('admin_menu', [$this, 'register_settings_page']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('wp_footer', [$this, 'render_cookie_banner']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    public function register_shortcodes() {
        add_shortcode('kvkk_aydinlatma', [$this, 'shortcode_aydinlatma']);
        add_shortcode('kvkk_checkbox', [$this, 'shortcode_checkbox']);
        add_shortcode('kvkk_gizlilik', [$this, 'shortcode_gizlilik']);
        add_shortcode('kvkk_iptal', [$this, 'shortcode_iptal']);
        add_shortcode('kvkk_cerez_politikasi', [$this, 'shortcode_cerez_politikasi']);
        add_shortcode('kvkk_surdurulebilirlik', [$this, 'shortcode_surdurulebilirlik']);
        add_shortcode('kvkk_genel_sozlesme', [$this, 'shortcode_genel_sozlesme']);
    }

    public function register_settings_page() {
        add_options_page(
            __('KVKK Ayarları', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            __('KVKK Ayarları', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'manage_options',
            'sem-grup-kvkk-uyumluluk-eklentisi',
            [$this, 'render_settings_page']
        );
    }

    public function register_settings() {
        register_setting(self::OPTION_NAME, self::OPTION_NAME, [
            'type' => 'array',
            'sanitize_callback' => [$this, 'sanitize_settings'],
        ]);

        add_settings_section(
            'kvkk_main',
            __('Genel Ayarlar', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            '__return_false',
            'sem-grup-kvkk-uyumluluk-eklentisi'
        );

        add_settings_field(
            'aydinlatma_metni',
            __('Aydınlatma Metni', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_aydinlatma_metni'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_main'
        );

        add_settings_field(
            'cookie_banner_text',
            __('Çerez Bandı Metni', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_cookie_banner_text'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_main'
        );

        add_settings_field(
            'checkbox_label',
            __('Onay Kutusu Metni', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_checkbox_label'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_main'
        );

        add_settings_field(
            'checkbox_required',
            __('Onay Kutusu Zorunlu mu?', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_checkbox_required'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_main'
        );

        add_settings_field(
            'enable_cookie_banner',
            __('Çerez Bandını Göster', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_enable_cookie_banner'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_main'
        );

        add_settings_field(
            'gizlilik_politikasi',
            __('Gizlilik Politikası Metni', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_gizlilik_politikasi'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_main'
        );

        add_settings_field(
            'iptal_iade_politikasi',
            __('İptal ve İade Koşulları Metni', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_iptal_iade_politikasi'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_main'
        );

        add_settings_field(
            'cerez_politikasi',
            __('Çerez Politikası Metni', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_cerez_politikasi'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_main'
        );

        add_settings_field(
            'surdurulebilirlik',
            __('Sürdürülebilirlik Metni (Turizm Bakanlığı)', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_surdurulebilirlik'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_main'
        );

        add_settings_field(
            'genel_satis_sozlesmesi',
            __('Genel Satış ve Hizmet Sözleşmesi (Turizm Bakanlığı)', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_genel_satis_sozlesmesi'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_main'
        );
    }

    public function get_default_settings() {
        return [
            'aydinlatma_metni' => __('Buraya KVKK aydınlatma metninizi girin.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'aydinlatma_page_id' => 0,
            'cookie_banner_text' => __('Sitemizde zorunlu çerezleri ve onayınız hâlinde diğer çerezleri kullanıyoruz.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'checkbox_label' => __('Aydınlatma Metni\'ni okudum.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'checkbox_required' => 'yes',
            'enable_cookie_banner' => 1,
            'gizlilik_politikasi' => __('Buraya gizlilik politikanızı girin.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'gizlilik_page_id' => 0,
            'iptal_iade_politikasi' => __('Buraya iptal ve iade koşullarınızı girin.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'iptal_page_id' => 0,
            'cerez_politikasi' => __('Buraya çerez politikanızı girin.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'cerez_page_id' => 0,
            'surdurulebilirlik' => __('Buraya Turizm Bakanlığı zorunlu sürdürülebilirlik metninizi girin.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'surdurulebilirlik_page_id' => 0,
            'genel_satis_sozlesmesi' => __('Buraya Genel Satış ve Hizmet Sözleşmesi metninizi girin.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'genel_sozlesme_page_id' => 0,
        ];
    }

    /** Dil bilgisi olmadan eski format (tek dil) – güncellemede içerik silinmesin diye korunur. */
    public function is_legacy_storage($raw) {
        return is_array($raw) && $raw !== [] && !isset($raw['locales']) && !isset($raw['default_locale']);
    }

    /**
     * Ayarları döndürür. $locale null ise: ön yüzde mevcut dil, adminde düzenlenen dil kullanılır.
     * Eski tek-dil formatı (1.0.0) otomatik korunur; yeni çok dilli yapıya ilk kayıtta taşınır.
     */
    public function get_settings($locale = null) {
        $defaults = $this->get_default_settings();
        $raw = get_option(self::OPTION_NAME, []);

        if ($this->is_legacy_storage($raw)) {
            return $this->replace_outdated_defaults(wp_parse_args($raw, $defaults));
        }

        if ($locale === null) {
            $locale = is_admin() ? $this->get_editing_language() : $this->get_current_language();
        }
        $locales = isset($raw['locales']) && is_array($raw['locales']) ? $raw['locales'] : [];
        $default_locale = isset($raw['default_locale']) && $raw['default_locale'] !== '' ? $raw['default_locale'] : 'tr';
        $fallback = isset($locales[$default_locale]) ? $locales[$default_locale] : [];
        $for_locale = isset($locales[$locale]) ? $locales[$locale] : $fallback;
        $merged = wp_parse_args($for_locale, $defaults);

        /*
         * wp_parse_args() yalnız eksik anahtarları tamamlar. 1.0.5'teki ilk-kayıt
         * hatası alanları boş string olarak bıraktığı için bant ve onay kutusu
         * kalıcı olarak boş görünüyordu. Boş metni de "girilmemiş" say,
         * varsayılana dön.
         */
        foreach ($defaults as $key => $default_value) {
            if (is_string($default_value) && $default_value !== '' && isset($merged[$key]) && $merged[$key] === '') {
                $merged[$key] = $default_value;
            }
        }

        return $this->replace_outdated_defaults($merged);
    }

    /**
     * Eski sürümlerin varsayılan metinleri hukuken sorunluydu: çerez bandı
     * örtülü rıza ("devam ederek kabul etmiş olursunuz"), onay kutusu ise
     * gereksiz açık rıza istiyordu. Ayar formu varsayılanla dolu geldiği için
     * bu metinler çoğu sitede olduğu gibi kaydedildi. Kayıtlı değer eski
     * varsayılanla birebir aynıysa güncel metni göster; yöneticinin kendi
     * yazdığı metne dokunma.
     */
    public function replace_outdated_defaults($settings) {
        $defaults = $this->get_default_settings();
        $outdated = [
            'cookie_banner_text' => 'Bu site çerez kullanmaktadır. Devam ederek çerez kullanımını kabul etmiş olursunuz.',
            'checkbox_label' => 'Kişisel verilerimin KVKK kapsamında işlenmesini kabul ediyorum.',
        ];
        foreach ($outdated as $key => $old_text) {
            if (isset($settings[$key]) && is_string($settings[$key]) && trim($settings[$key]) === $old_text) {
                $settings[$key] = $defaults[$key];
            }
        }
        return $settings;
    }

    /**
     * Tek bir dilin alanlarını temizler. Gönderilmeyen metin/sayfa alanları
     * $existing içindeki değeri korur (boşa yazılmaz); onay kutuları ise
     * işaretli değilken hiç gönderilmediği için yalnızca $input'tan okunur.
     */
    public function sanitize_locale_values($input, $existing = []) {
        $input = is_array($input) ? $input : [];
        $existing = is_array($existing) ? $existing : [];
        $html_fields = ['aydinlatma_metni', 'gizlilik_politikasi', 'iptal_iade_politikasi', 'cerez_politikasi', 'surdurulebilirlik', 'genel_satis_sozlesmesi'];
        $text_fields = ['cookie_banner_text', 'checkbox_label'];
        $page_fields = ['aydinlatma_page_id', 'gizlilik_page_id', 'iptal_page_id', 'cerez_page_id', 'surdurulebilirlik_page_id', 'genel_sozlesme_page_id'];

        $one = [];
        foreach ($html_fields as $key) {
            $value = isset($input[$key]) ? $input[$key] : (isset($existing[$key]) ? $existing[$key] : '');
            $one[$key] = wp_kses_post((string) $value);
        }
        foreach ($text_fields as $key) {
            $value = isset($input[$key]) ? $input[$key] : (isset($existing[$key]) ? $existing[$key] : '');
            $one[$key] = sanitize_text_field((string) $value);
        }
        foreach ($page_fields as $key) {
            $value = isset($input[$key]) ? $input[$key] : (isset($existing[$key]) ? $existing[$key] : 0);
            $one[$key] = (int) $value;
        }
        $one['checkbox_required'] = (isset($input['checkbox_required']) && $input['checkbox_required'] === 'no') ? 'no' : 'yes';
        $one['enable_cookie_banner'] = !empty($input['enable_cookie_banner']) ? 1 : 0;
        return $one;
    }

    public function sanitize_settings($input) {
        $input = is_array($input) ? $input : [];
        $languages = self::get_available_languages();

        /*
         * Seçenek veritabanında henüz yokken (ilk kayıt) WordPress update_option()
         * → add_option() zincirinde bu filtreyi İKİ KEZ çalıştırır; ikinci
         * çağrıya bu fonksiyonun kendi çıktısı (locales/default_locale) gelir.
         * Onu form verisi sanıp yeniden kurmak tüm alanları boşaltıyordu
         * (1.0.5: "Kaydet'e basınca içerik silindi"). İşlenmiş yapıyı tanı,
         * her dili yeniden temizleyerek olduğu gibi koru.
         */
        if (isset($input['locales']) && is_array($input['locales']) && !isset($input['kvkk_lang'])) {
            $clean = [];
            foreach ($input['locales'] as $code => $values) {
                if (isset($languages[$code]) && is_array($values)) {
                    $clean[$code] = $this->sanitize_locale_values($values, $values);
                }
            }
            $default_locale = isset($input['default_locale']) && is_string($input['default_locale']) && isset($languages[$input['default_locale']]) ? $input['default_locale'] : array_key_first($languages);
            return ['locales' => $clean, 'default_locale' => $default_locale];
        }

        $lang = isset($input['kvkk_lang']) && is_string($input['kvkk_lang']) ? sanitize_text_field($input['kvkk_lang']) : $this->get_current_language();
        if (!isset($languages[$lang])) {
            $lang = array_key_first($languages);
        }

        $raw = get_option(self::OPTION_NAME, []);
        $raw = is_array($raw) ? $raw : [];
        if ($this->is_legacy_storage($raw)) {
            // Eski tek-dil içerik sitenin kendi diliyle girilmişti; listedeki ilk dile değil o dile taşı.
            $site_lang = $this->get_current_language();
            $default_locale = isset($languages[$site_lang]) ? $site_lang : array_key_first($languages);
            $raw = [
                'locales' => [$default_locale => $raw],
                'default_locale' => $default_locale,
            ];
        }
        $locales = isset($raw['locales']) && is_array($raw['locales']) ? $raw['locales'] : [];
        $locales[$lang] = $this->sanitize_locale_values($input, isset($locales[$lang]) ? $locales[$lang] : []);
        $raw['locales'] = $locales;
        if (empty($raw['default_locale'])) {
            $raw['default_locale'] = array_key_first(self::get_available_languages());
        }
        return $raw;
    }

    public function field_aydinlatma_metni() {
        $settings = $this->get_settings();
        ?>
        <textarea name="<?php echo esc_attr(self::OPTION_NAME); ?>[aydinlatma_metni]" rows="8" cols="60" class="large-text"><?php echo esc_textarea($settings['aydinlatma_metni']); ?></textarea>
        <p class="description">
            <?php esc_html_e('Bu metin, [kvkk_aydinlatma] kısa kodu kullanıldığında görüntülenir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
        </p>
        <p>
            <label for="kvkk_aydinlatma_page">
                <?php esc_html_e('Alternatif olarak bir sayfa seçin (Gutenberg/Klasik editör kullanmak için):', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
            </label><br />
            <?php
            wp_dropdown_pages([
                'name' => esc_attr(self::OPTION_NAME . '[aydinlatma_page_id]'),
                'id' => 'kvkk_aydinlatma_page',
                'selected' => isset($settings['aydinlatma_page_id']) ? (int) $settings['aydinlatma_page_id'] : 0,
                'show_option_none' => esc_html__('— Bu alandaki metni kullan —', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                'option_none_value' => 0,
            ]);
            ?>
            <span class="description">
                <?php esc_html_e('Bir sayfa seçerseniz, kısa kod bu sayfanın içeriğini gösterir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
            </span>
        </p>
        <?php
    }

    public function field_cookie_banner_text() {
        $settings = $this->get_settings();
        ?>
        <input type="text"
               name="<?php echo esc_attr(self::OPTION_NAME); ?>[cookie_banner_text]"
               value="<?php echo esc_attr($settings['cookie_banner_text']); ?>"
               class="regular-text" />
        <p class="description">
            <?php esc_html_e('Sayfanın altında gösterilecek çerez bilgilendirme metni.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
        </p>
        <?php
    }

    public function field_checkbox_label() {
        $settings = $this->get_settings();
        ?>
        <input type="text"
               name="<?php echo esc_attr(self::OPTION_NAME); ?>[checkbox_label]"
               value="<?php echo esc_attr($settings['checkbox_label']); ?>"
               class="regular-text" />
        <p class="description">
            <?php esc_html_e('Formlarda kullanılacak KVKK onay kutusunun varsayılan metni.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
            <br />
            <?php esc_html_e('Bu kutu aydınlatmanın okunduğunu teyit eder. Pazarlama izni gibi gerçekten açık rıza gereken durumlar için ayrı bir kutu kullanın.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
        </p>
        <?php
    }

    public function field_checkbox_required() {
        $settings = $this->get_settings();
        ?>
        <label>
            <input type="checkbox"
                   name="<?php echo esc_attr(self::OPTION_NAME); ?>[checkbox_required]"
                   value="yes" <?php checked($settings['checkbox_required'], 'yes'); ?> />
            <?php esc_html_e('İşaretlenmesi zorunlu olsun', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
        </label>
        <?php
    }

    public function field_enable_cookie_banner() {
        $settings = $this->get_settings();
        ?>
        <label>
            <input type="checkbox"
                   name="<?php echo esc_attr(self::OPTION_NAME); ?>[enable_cookie_banner]"
                   value="1" <?php checked($settings['enable_cookie_banner'], 1); ?> />
            <?php esc_html_e('Sitede çerez bilgilendirme bandını göster', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
        </label>
        <?php
    }

    public function field_gizlilik_politikasi() {
        $settings = $this->get_settings();
        ?>
        <textarea name="<?php echo esc_attr(self::OPTION_NAME); ?>[gizlilik_politikasi]" rows="8" cols="60" class="large-text"><?php echo esc_textarea($settings['gizlilik_politikasi']); ?></textarea>
        <p class="description">
            <?php esc_html_e('Bu metin, [kvkk_gizlilik] kısa kodu kullanıldığında görüntülenir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
        </p>
        <p>
            <label for="kvkk_gizlilik_page">
                <?php esc_html_e('Alternatif olarak bir sayfa seçin:', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
            </label><br />
            <?php
            wp_dropdown_pages([
                'name' => esc_attr(self::OPTION_NAME . '[gizlilik_page_id]'),
                'id' => 'kvkk_gizlilik_page',
                'selected' => isset($settings['gizlilik_page_id']) ? (int) $settings['gizlilik_page_id'] : 0,
                'show_option_none' => esc_html__('— Bu alandaki metni kullan —', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                'option_none_value' => 0,
            ]);
            ?>
            <span class="description">
                <?php esc_html_e('Bir sayfa seçerseniz, kısa kod bu sayfanın içeriğini gösterir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
            </span>
        </p>
        <?php
    }

    public function field_iptal_iade_politikasi() {
        $settings = $this->get_settings();
        ?>
        <textarea name="<?php echo esc_attr(self::OPTION_NAME); ?>[iptal_iade_politikasi]" rows="8" cols="60" class="large-text"><?php echo esc_textarea($settings['iptal_iade_politikasi']); ?></textarea>
        <p class="description">
            <?php esc_html_e('Bu metin, [kvkk_iptal] kısa kodu kullanıldığında görüntülenir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
        </p>
        <p>
            <label for="kvkk_iptal_page">
                <?php esc_html_e('Alternatif olarak bir sayfa seçin:', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
            </label><br />
            <?php
            wp_dropdown_pages([
                'name' => esc_attr(self::OPTION_NAME . '[iptal_page_id]'),
                'id' => 'kvkk_iptal_page',
                'selected' => isset($settings['iptal_page_id']) ? (int) $settings['iptal_page_id'] : 0,
                'show_option_none' => esc_html__('— Bu alandaki metni kullan —', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                'option_none_value' => 0,
            ]);
            ?>
            <span class="description">
                <?php esc_html_e('Bir sayfa seçerseniz, kısa kod bu sayfanın içeriğini gösterir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
            </span>
        </p>
        <?php
    }

    public function field_cerez_politikasi() {
        $settings = $this->get_settings();
        ?>
        <textarea name="<?php echo esc_attr(self::OPTION_NAME); ?>[cerez_politikasi]" rows="8" cols="60" class="large-text"><?php echo esc_textarea($settings['cerez_politikasi']); ?></textarea>
        <p class="description">
            <?php esc_html_e('Bu metin, [kvkk_cerez_politikasi] kısa kodu kullanıldığında görüntülenir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
        </p>
        <p>
            <label for="kvkk_cerez_page">
                <?php esc_html_e('Alternatif olarak bir sayfa seçin:', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
            </label><br />
            <?php
            wp_dropdown_pages([
                'name' => esc_attr(self::OPTION_NAME . '[cerez_page_id]'),
                'id' => 'kvkk_cerez_page',
                'selected' => isset($settings['cerez_page_id']) ? (int) $settings['cerez_page_id'] : 0,
                'show_option_none' => esc_html__('— Bu alandaki metni kullan —', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                'option_none_value' => 0,
            ]);
            ?>
            <span class="description">
                <?php esc_html_e('Bir sayfa seçerseniz, kısa kod bu sayfanın içeriğini gösterir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
            </span>
        </p>
        <?php
    }

    public function field_surdurulebilirlik() {
        $settings = $this->get_settings();
        ?>
        <textarea name="<?php echo esc_attr(self::OPTION_NAME); ?>[surdurulebilirlik]" rows="8" cols="60" class="large-text"><?php echo esc_textarea($settings['surdurulebilirlik']); ?></textarea>
        <p class="description">
            <?php esc_html_e('Turizm Bakanlığı zorunlu sürdürülebilirlik metni. [kvkk_surdurulebilirlik] kısa kodu ile gösterilir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
        </p>
        <p>
            <label for="kvkk_surdurulebilirlik_page">
                <?php esc_html_e('Alternatif olarak bir sayfa seçin:', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
            </label><br />
            <?php
            wp_dropdown_pages([
                'name' => esc_attr(self::OPTION_NAME . '[surdurulebilirlik_page_id]'),
                'id' => 'kvkk_surdurulebilirlik_page',
                'selected' => isset($settings['surdurulebilirlik_page_id']) ? (int) $settings['surdurulebilirlik_page_id'] : 0,
                'show_option_none' => esc_html__('— Bu alandaki metni kullan —', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                'option_none_value' => 0,
            ]);
            ?>
            <span class="description">
                <?php esc_html_e('Bir sayfa seçerseniz, kısa kod bu sayfanın içeriğini gösterir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
            </span>
        </p>
        <?php
    }

    public function field_genel_satis_sozlesmesi() {
        $settings = $this->get_settings();
        ?>
        <textarea name="<?php echo esc_attr(self::OPTION_NAME); ?>[genel_satis_sozlesmesi]" rows="8" cols="60" class="large-text"><?php echo esc_textarea($settings['genel_satis_sozlesmesi']); ?></textarea>
        <p class="description">
            <?php esc_html_e('Turizm Bakanlığı zorunlu Genel Satış ve Hizmet Sözleşmesi. [kvkk_genel_sozlesme] kısa kodu ile gösterilir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
        </p>
        <p>
            <label for="kvkk_genel_sozlesme_page">
                <?php esc_html_e('Alternatif olarak bir sayfa seçin:', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
            </label><br />
            <?php
            wp_dropdown_pages([
                'name' => esc_attr(self::OPTION_NAME . '[genel_sozlesme_page_id]'),
                'id' => 'kvkk_genel_sozlesme_page',
                'selected' => isset($settings['genel_sozlesme_page_id']) ? (int) $settings['genel_sozlesme_page_id'] : 0,
                'show_option_none' => esc_html__('— Bu alandaki metni kullan —', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                'option_none_value' => 0,
            ]);
            ?>
            <span class="description">
                <?php esc_html_e('Bir sayfa seçerseniz, kısa kod bu sayfanın içeriğini gösterir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
            </span>
        </p>
        <?php
    }

    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            return;
        }
        $editing_lang = $this->get_editing_language();
        $languages = self::get_available_languages();
        $base_url = add_query_arg('page', 'sem-grup-kvkk-uyumluluk-eklentisi', admin_url('options-general.php'));
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('KVKK Ayarları', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></h1>
            <p class="kvkk-lang-selector" style="margin: 1em 0;">
                <label for="kvkk_lang_select"><?php esc_html_e('Düzenlenen dil:', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></label>
                <select id="kvkk_lang_select" onchange="window.location.href=this.value;">
                    <?php foreach ($languages as $code => $label) : ?>
                        <option value="<?php echo esc_attr(add_query_arg('kvkk_lang', $code, $base_url)); ?>" <?php selected($editing_lang, $code); ?>><?php echo esc_html($label); ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="description" style="margin-left: 8px;"><?php esc_html_e('İçerikleri dil bazlı girebilirsiniz. Sitede ziyaretçinin diliyle eşleşen metin gösterilir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></span>
            </p>
            <form method="post" action="options.php">
                <input type="hidden" name="<?php echo esc_attr(self::OPTION_NAME); ?>[kvkk_lang]" value="<?php echo esc_attr($editing_lang); ?>" />
                <?php
                settings_fields(self::OPTION_NAME);
                do_settings_sections('sem-grup-kvkk-uyumluluk-eklentisi');
                submit_button();
                ?>
            </form>
            <h2><?php esc_html_e('Kısa Kodlar', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></h2>
            <ul>
                <li><code>[kvkk_aydinlatma]</code> - <?php esc_html_e('Aydınlatma metnini gösterir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></li>
                <li><code>[kvkk_checkbox]</code> - <?php esc_html_e('Formlarda kullanılmak üzere KVKK onay kutusu gösterir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></li>
                <li><code>[kvkk_gizlilik]</code> - <?php esc_html_e('Gizlilik politikası metnini gösterir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></li>
                <li><code>[kvkk_iptal]</code> - <?php esc_html_e('İptal ve iade koşulları metnini gösterir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></li>
                <li><code>[kvkk_cerez_politikasi]</code> - <?php esc_html_e('Çerez politikası metnini gösterir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></li>
                <li><code>[kvkk_surdurulebilirlik]</code> - <?php esc_html_e('Sürdürülebilirlik metnini gösterir (Turizm Bakanlığı).', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></li>
                <li><code>[kvkk_genel_sozlesme]</code> - <?php esc_html_e('Genel Satış ve Hizmet Sözleşmesi metnini gösterir (Turizm Bakanlığı).', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></li>
            </ul>
        </div>
        <?php
    }

    public function shortcode_aydinlatma() {
        $settings = $this->get_settings();

        if (!empty($settings['aydinlatma_page_id'])) {
            $post = get_post((int) $settings['aydinlatma_page_id']);
            if ($post && $post->post_status === 'publish') {
                return apply_filters('the_content', $post->post_content); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress çekirdek filtresi (sayfa içeriğini biçimlendirir).
            }
        }

        return wpautop($settings['aydinlatma_metni']);
    }

    public function shortcode_checkbox($atts = [], $content = '') {
        $settings = $this->get_settings();

        $atts = shortcode_atts([
            'label' => $settings['checkbox_label'],
            'required' => $settings['checkbox_required'],
            'name' => 'kvkk_consent',
        ], $atts, 'kvkk_checkbox');

        $required_attr = $atts['required'] === 'yes' ? 'required' : '';

        ob_start();
        ?>
        <label class="kvkk-checkbox">
            <input type="checkbox" name="<?php echo esc_attr($atts['name']); ?>" <?php echo esc_attr($required_attr); ?> />
            <span><?php echo esc_html($atts['label']); ?></span>
        </label>
        <?php
        return ob_get_clean();
    }

    public function shortcode_gizlilik() {
        $settings = $this->get_settings();

        if (!empty($settings['gizlilik_page_id'])) {
            $post = get_post((int) $settings['gizlilik_page_id']);
            if ($post && $post->post_status === 'publish') {
                return apply_filters('the_content', $post->post_content); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress çekirdek filtresi (sayfa içeriğini biçimlendirir).
            }
        }

        return wpautop($settings['gizlilik_politikasi']);
    }

    public function shortcode_iptal() {
        $settings = $this->get_settings();

        if (!empty($settings['iptal_page_id'])) {
            $post = get_post((int) $settings['iptal_page_id']);
            if ($post && $post->post_status === 'publish') {
                return apply_filters('the_content', $post->post_content); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress çekirdek filtresi (sayfa içeriğini biçimlendirir).
            }
        }

        return wpautop($settings['iptal_iade_politikasi']);
    }

    public function shortcode_cerez_politikasi() {
        $settings = $this->get_settings();

        if (!empty($settings['cerez_page_id'])) {
            $post = get_post((int) $settings['cerez_page_id']);
            if ($post && $post->post_status === 'publish') {
                return apply_filters('the_content', $post->post_content); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress çekirdek filtresi (sayfa içeriğini biçimlendirir).
            }
        }

        return wpautop($settings['cerez_politikasi']);
    }

    public function shortcode_surdurulebilirlik() {
        $settings = $this->get_settings();

        if (!empty($settings['surdurulebilirlik_page_id'])) {
            $post = get_post((int) $settings['surdurulebilirlik_page_id']);
            if ($post && $post->post_status === 'publish') {
                return apply_filters('the_content', $post->post_content); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress çekirdek filtresi (sayfa içeriğini biçimlendirir).
            }
        }

        return wpautop($settings['surdurulebilirlik']);
    }

    public function shortcode_genel_sozlesme() {
        $settings = $this->get_settings();

        if (!empty($settings['genel_sozlesme_page_id'])) {
            $post = get_post((int) $settings['genel_sozlesme_page_id']);
            if ($post && $post->post_status === 'publish') {
                return apply_filters('the_content', $post->post_content); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress çekirdek filtresi (sayfa içeriğini biçimlendirir).
            }
        }

        return wpautop($settings['genel_satis_sozlesmesi']);
    }

    public function enqueue_assets() {
        wp_enqueue_style(
            'sem-grup-kvkk-uyumluluk-style',
            plugin_dir_url(__FILE__) . 'assets/kvkk-plugin.css',
            [],
            self::VERSION
        );

        wp_enqueue_script(
            'sem-grup-kvkk-uyumluluk-script',
            plugin_dir_url(__FILE__) . 'assets/kvkk-plugin.js',
            [],
            self::VERSION,
            true
        );

        wp_localize_script('sem-grup-kvkk-uyumluluk-script', 'KVKKPlugin', [
            'cookieName' => self::COOKIE_NAME,
            'expiresDays' => 365,
        ]);
    }

    public function render_cookie_banner() {
        $settings = $this->get_settings();

        if (empty($settings['enable_cookie_banner'])) {
            return;
        }

        if (isset($_COOKIE[self::COOKIE_NAME]) && $_COOKIE[self::COOKIE_NAME] === 'accepted') {
            return;
        }

        ?>
        <div class="kvkk-cookie-banner" id="kvkk-cookie-banner">
            <div class="kvkk-cookie-banner__content">
                <span class="kvkk-cookie-banner__text">
                    <?php echo esc_html($settings['cookie_banner_text']); ?>
                </span>
                <button class="kvkk-cookie-banner__button" id="kvkk-cookie-accept">
                    <?php esc_html_e('Kabul Ediyorum', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
                </button>
            </div>
        </div>
        <?php
    }
}

new KVKK_Plugin();

add_filter('plugin_row_meta', function ($links, $file) {
    if (plugin_basename(__FILE__) === $file) {
        $links[] = '<a href="https://semgrup.com/temalar-eklentiler/sem-grup-kvkk-uyumluluk-eklentisi-pro-surum/" target="_blank" rel="noopener noreferrer">' . esc_html__('Pro Sürüm', 'sem-grup-kvkk-uyumluluk-eklentisi') . '</a>';
    }
    return $links;
}, 10, 2);

endif;

