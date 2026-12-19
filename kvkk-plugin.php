<?php
/**
 * Plugin Name: SEM GRUP KVKK Uyumluluk Eklentisi
 * Description: Free cookie-consent and KVKK toolkit: equal accept/reject, category-based consent, script and map/video blocking, Contact Form 7 consent, an encrypted consent log wired into WordPress's privacy tools, a KVKK data-request form with 30-day tracking, and KVKK texts via shortcodes.
 * Version: 2.0.0
 * Requires at least: 5.8
 * Requires PHP: 7.4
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

/*
 * (2.0.0) Eski "KVKK Pro" (kvkk-uyumluluk-pro) ile birlikte çalışma.
 *
 * 2.0.0, KVKK Pro 1.5.3'ün bütün özelliklerini ücretsiz olarak içerir ve
 * aynı sınıf/ayar/tablo adlarını kullanır. Eklentiler klasör adına göre
 * sırayla yüklendiğinden `kvkk-uyumluluk-pro` bu dosyadan ÖNCE yüklenir ve
 * KVKK_Plugin sınıfını tanımlar; Pro 1.5.3 ayrıca bu eklentiyi etkin
 * listesinden çıkarır. Bu yüzden geçiş sırası ELLE: önce Pro devre dışı,
 * sonra bu eklenti etkin. Sınıf zaten tanımlıysa aşağıdaki `else` dalı
 * yalnızca bir yönetim iletisi gösterir; ölümcül hata olmaz.
 *
 * Koşullu bildirim: PHP, koşulsuz sınıf bildirimlerini dosya derlenirken
 * erken bağlar; bu yüzden require_once'lardan kancalara kadar her şey
 * `if (!class_exists(...)) :` bloğunun içinde (Pro 1.5.x'teki gerekçeyle).
 */
if (!class_exists('KVKK_Plugin')) :

define('SEMGRUP_KVKK_DIR', __DIR__ . '/');
define('SEMGRUP_KVKK_FILE', __FILE__);

/** Eklenti sürümü — tek kaynak: bu dosyanın başlığındaki "Version:" satırı. */
define('SEMGRUP_KVKK_VERSION', get_file_data(__FILE__, ['Version' => 'Version'])['Version']);

require_once __DIR__ . '/includes/class-kvkk-consent-log.php';
require_once __DIR__ . '/includes/class-kvkk-privacy.php';
require_once __DIR__ . '/includes/class-kvkk-consent-admin.php';
require_once __DIR__ . '/includes/class-kvkk-data-requests.php';
require_once __DIR__ . '/includes/class-kvkk-data-requests-admin.php';
require_once __DIR__ . '/includes/class-kvkk-cookie-scanner.php';
require_once __DIR__ . '/includes/class-kvkk-cookie-scanner-admin.php';
require_once __DIR__ . '/includes/class-kvkk-admin-menu.php';
require_once __DIR__ . '/includes/class-kvkk-embed-blocker.php';
require_once __DIR__ . '/includes/class-kvkk-cf7.php';
require_once __DIR__ . '/includes/class-semgrup-kvkk-pro-gecis.php';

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

    /**
     * Çerez kategorileri: kod => [label, description, locked]. `locked`
     * true olan kategori (zorunlu/teknik) her zaman açıktır, kapatılamaz;
     * diğerleri varsayılan olarak kapalıdır (opt-in) — tek bir "kabul et"
     * ile hepsini bir arada onaylatmak KVKK'nın istediği amaca özgü/granüler
     * rıza tanımına aykırı. Filter ile genişletilebilir/özelleştirilebilir.
     */
    public static function get_cookie_categories() {
        return apply_filters('kvkk_plugin_cookie_categories', [
            'necessary' => [
                'label' => __('Necessary', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                'description' => __('Required for the site to work properly. Cannot be switched off.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                'locked' => true,
            ],
            'analytics' => [
                'label' => __('Analytics', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                'description' => __('Helps us understand how visitors use the site, so we can improve it.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                'locked' => false,
            ],
            'marketing' => [
                'label' => __('Marketing', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                'description' => __('Used to show ads and content that are more relevant to you.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                'locked' => false,
            ],
        ]);
    }

    /** Desteklenen diller: kod => etiket (filter ile genişletilebilir). */
    public static function get_available_languages() {
        return apply_filters('kvkk_plugin_languages', [
            'en' => 'English',
            'tr' => 'Türkçe',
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
        return $locale === 'tr_TR' ? 'tr' : (substr($locale, 0, 2) ?: 'en');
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

    /** Çalışan eklenti örneği (yardımcı sınıfların dil bazlı ayarları okuyabilmesi için). */
    public static $instance = null;

    public function __construct() {
        self::$instance = $this;
        KVKK_Consent_Log::maybe_upgrade();
        KVKK_Data_Requests::maybe_upgrade();
        // register_activation_hook zaten aktif olan bir kurulumda tetiklenmez
        // (ör. dosyalar aktivasyon olmadan güncellendiğinde); bu, cron'un
        // yine de zamanlanmış olmasını garanti eden bir güvenlik ağı.
        if (!wp_next_scheduled('kvkk_plugin_daily_cleanup')) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'kvkk_plugin_daily_cleanup');
        }
        if (!wp_next_scheduled(KVKK_Cookie_Scanner::CRON_HOOK)) {
            wp_schedule_event(time() + 2 * HOUR_IN_SECONDS, 'daily', KVKK_Cookie_Scanner::CRON_HOOK);
        }
        add_action('init', [$this, 'register_shortcodes']);
        add_action('kvkk_render_settings_tab', [$this, 'render_settings_page']);
        add_action('admin_init', [$this, 'register_settings']);
        add_action('wp_footer', [$this, 'render_cookie_banner']);
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
        add_action('wp_ajax_kvkk_log_consent', [$this, 'ajax_log_consent']);
        add_action('wp_ajax_nopriv_kvkk_log_consent', [$this, 'ajax_log_consent']);
        add_filter('script_loader_tag', [$this, 'gate_script_tag'], 10, 3);
        add_action('wp_head', [$this, 'render_consent_mode_bootstrap'], 1);
        add_action('wp_head', [$this, 'render_ga4_snippet']);
        add_action('wp_ajax_kvkk_submit_data_request', [$this, 'ajax_submit_data_request']);
        add_action('wp_ajax_nopriv_kvkk_submit_data_request', [$this, 'ajax_submit_data_request']);
        add_action('kvkk_plugin_daily_cleanup', [$this, 'run_retention_cleanup']);
        add_action('admin_notices', [$this, 'maybe_show_cross_border_notice']);

        // Aydınlatma/rıza metni sürüm damgası — diğer eklentiler (ör. dernek üye
        // modülü) rıza kaydını bu değerle damgalar. Metin esaslı değişince elle
        // bumplanır; boşsa filtre boş döner.
        add_filter('dernek_kvkk_metin_surumu', function ($v) {
            $s = $this->get_settings();
            $m = isset($s['metin_surumu']) ? trim((string) $s['metin_surumu']) : '';
            return $m !== '' ? $m : $v;
        });
    }

    public function register_shortcodes() {
        add_shortcode('kvkk_aydinlatma', [$this, 'shortcode_aydinlatma']);
        add_shortcode('kvkk_checkbox', [$this, 'shortcode_checkbox']);
        add_shortcode('kvkk_gizlilik', [$this, 'shortcode_gizlilik']);
        add_shortcode('kvkk_iptal', [$this, 'shortcode_iptal']);
        add_shortcode('kvkk_cerez_politikasi', [$this, 'shortcode_cerez_politikasi']);
        add_shortcode('kvkk_surdurulebilirlik', [$this, 'shortcode_surdurulebilirlik']);
        add_shortcode('kvkk_genel_sozlesme', [$this, 'shortcode_genel_sozlesme']);
        add_shortcode('kvkk_yurtdisi_aktarim', [$this, 'shortcode_yurtdisi_aktarim']);
        add_shortcode('kvkk_veri_talep_formu', [$this, 'shortcode_veri_talep_formu']);
    }

    public function register_settings() {
        register_setting(self::OPTION_NAME, self::OPTION_NAME, [
            'type' => 'array',
            'sanitize_callback' => [$this, 'sanitize_settings'],
        ]);

        // Bölümler ayarlar sekmesinde kart olarak çizilir (bkz. render_settings_page()).
        foreach ([
            'kvkk_legal_primary' => __('Aydınlatma ve Yurt Dışı Aktarım', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'kvkk_banner' => __('Çerez Bandı', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'kvkk_forms' => __('Formlar', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'kvkk_integrations' => __('Entegrasyonlar ve Saklama', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'kvkk_legal_other' => __('Diğer Yasal Metinler', 'sem-grup-kvkk-uyumluluk-eklentisi'),
        ] as $section_id => $section_title) {
            add_settings_section($section_id, $section_title, '__return_false', 'sem-grup-kvkk-uyumluluk-eklentisi');
        }

        add_settings_field(
            'aydinlatma_metni',
            __('Aydınlatma Metni', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_aydinlatma_metni'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_legal_primary'
        );

        add_settings_field(
            'cookie_banner_text',
            __('Çerez Bandı Metni', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_cookie_banner_text'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_banner'
        );

        add_settings_field(
            'checkbox_label',
            __('Onay Kutusu Metni', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_checkbox_label'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_forms'
        );

        add_settings_field(
            'metin_surumu',
            __('Aydınlatma / Rıza Metni Sürümü', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_metin_surumu'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_forms'
        );

        add_settings_field(
            'checkbox_required',
            __('Onay Kutusu Zorunlu mu?', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_checkbox_required'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_forms'
        );

        add_settings_field(
            'enable_cookie_banner',
            __('Çerez Bandını Göster', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_enable_cookie_banner'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_banner'
        );

        add_settings_field(
            'gizlilik_politikasi',
            __('Gizlilik Politikası Metni', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_gizlilik_politikasi'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_legal_other'
        );

        add_settings_field(
            'iptal_iade_politikasi',
            __('İptal ve İade Koşulları Metni', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_iptal_iade_politikasi'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_legal_other'
        );

        add_settings_field(
            'cerez_politikasi',
            __('Çerez Politikası Metni', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_cerez_politikasi'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_legal_other'
        );

        add_settings_field(
            'surdurulebilirlik',
            __('Sürdürülebilirlik Metni (Turizm Bakanlığı)', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_surdurulebilirlik'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_legal_other'
        );

        add_settings_field(
            'genel_satis_sozlesmesi',
            __('Genel Satış ve Hizmet Sözleşmesi (Turizm Bakanlığı)', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_genel_satis_sozlesmesi'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_legal_other'
        );

        add_settings_field(
            'yurtdisi_aktarim',
            __('Yurt Dışına Veri Aktarımı Bildirimi', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_yurtdisi_aktarim'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_legal_primary'
        );

        // Dil bazlı içerik ayarlarından bağımsız, tek bir operasyonel ayar
        // olduğu için ayrı bir option olarak (ama aynı ayar grubu/form
        // içinde) kaydedilir.
        register_setting(self::OPTION_NAME, 'kvkk_plugin_delete_data_on_uninstall', [
            'type' => 'string',
            'sanitize_callback' => function ($v) {
                return 'yes' === $v ? 'yes' : 'no';
            },
            'default' => 'no',
        ]);

        add_settings_field(
            'delete_data_on_uninstall',
            __('Eklenti Kaldırılınca Rıza Kayıtları', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_delete_data_on_uninstall'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_integrations'
        );

        register_setting(self::OPTION_NAME, 'kvkk_plugin_ga4_measurement_id', [
            'type' => 'string',
            'sanitize_callback' => function ($v) {
                $v = trim((string) $v);
                return preg_match('/^G-[A-Z0-9]+$/', $v) ? $v : '';
            },
            'default' => '',
        ]);

        add_settings_field(
            'ga4_measurement_id',
            __('Google Analytics (GA4) Ölçüm Kimliği', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_ga4_measurement_id'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_integrations'
        );

        foreach ([KVKK_Embed_Blocker::OPTION_ENABLED, KVKK_Embed_Blocker::OPTION_VIDEOS] as $embed_option) {
            register_setting(self::OPTION_NAME, $embed_option, [
                'type' => 'string',
                'sanitize_callback' => function ($v) {
                    return 'yes' === $v ? 'yes' : 'no';
                },
                'default' => 'yes',
            ]);
        }

        foreach (array_keys(self::get_color_options()) as $color_option) {
            register_setting(self::OPTION_NAME, $color_option, [
                'type' => 'string',
                'sanitize_callback' => function ($v) {
                    return (string) sanitize_hex_color((string) $v);
                },
                'default' => '',
            ]);
        }

        add_settings_field(
            'banner_colors',
            __('Renkler', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_banner_colors'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_banner'
        );

        add_settings_field(
            'block_embeds',
            __('Harita ve Harici İçerik', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_block_embeds'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_banner'
        );

        register_setting(self::OPTION_NAME, 'kvkk_plugin_retention_months', [
            'type' => 'string',
            'sanitize_callback' => function ($v) {
                $v = (int) $v;
                return (string) max(0, min(120, $v));
            },
            'default' => '24',
        ]);

        add_settings_field(
            'retention_months',
            __('Rıza Kayıtlarını Saklama Süresi', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            [$this, 'field_retention_months'],
            'sem-grup-kvkk-uyumluluk-eklentisi',
            'kvkk_integrations'
        );

        add_settings_section(
            'kvkk_visitor_texts',
            __('Çerez Bandı ve Yer Tutucu Metinleri', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            function () {
                echo '<p>' . esc_html__('Ziyaretçinin gördüğü düğme ve kategori metinleri. Üstteki "Düzenlenen dil" seçimine göre her dil için ayrı kaydedilir; boş bırakılan alan o dilin varsayılan metnine döner.', 'sem-grup-kvkk-uyumluluk-eklentisi') . '</p>';
            },
            'sem-grup-kvkk-uyumluluk-eklentisi'
        );

        foreach ($this->get_visitor_text_labels() as $key => $label) {
            add_settings_field(
                $key,
                $label,
                [$this, 'field_visitor_text'],
                'sem-grup-kvkk-uyumluluk-eklentisi',
                'kvkk_visitor_texts',
                ['key' => $key, 'label_for' => 'kvkk-' . $key]
            );
        }
    }

    /** Ziyaretçi metni alanlarının yönetim panelindeki etiketleri. */
    public function get_visitor_text_labels() {
        return [
            'btn_manage' => __('Düğme: Tercihleri yönet', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'btn_reject' => __('Düğme: Reddet', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'btn_accept' => __('Düğme: Kabul et', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'btn_save' => __('Düğme: Tercihleri kaydet', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'btn_reopen' => __('Düğme: Çerez ayarları (köşedeki)', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'cat_necessary_label' => __('Kategori: Zorunlu — ad', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'cat_necessary_desc' => __('Kategori: Zorunlu — açıklama', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'cat_analytics_label' => __('Kategori: Analiz — ad', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'cat_analytics_desc' => __('Kategori: Analiz — açıklama', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'cat_marketing_label' => __('Kategori: Pazarlama — ad', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'cat_marketing_desc' => __('Kategori: Pazarlama — açıklama', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'cat_external_label' => __('Kategori: Harita ve harici içerik — ad', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'cat_external_desc' => __('Kategori: Harita ve harici içerik — açıklama', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'embed_notice' => __('Harita/video yer tutucu metni', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'embed_button' => __('Harita/video yer tutucu düğmesi', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_name' => __('Başvuru formu: Ad soyad etiketi', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_email' => __('Başvuru formu: E-posta etiketi', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_type' => __('Başvuru formu: Başvuru türü etiketi', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_type_access' => __('Başvuru türü: Bilgi talebi', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_type_correction' => __('Başvuru türü: Düzeltme', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_type_erasure' => __('Başvuru türü: Silme', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_type_objection' => __('Başvuru türü: İtiraz', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_type_other' => __('Başvuru türü: Diğer', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_identity' => __('Başvuru formu: Kimlik doğrulama etiketi', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_identity_help' => __('Başvuru formu: Kimlik doğrulama açıklaması', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_details' => __('Başvuru formu: Ayrıntılar etiketi', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_submit' => __('Başvuru formu: Gönder düğmesi', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_success' => __('Başvuru formu: Başarı mesajı', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_error_fields' => __('Başvuru formu: Eksik alan uyarısı', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_error_generic' => __('Başvuru formu: Genel hata mesajı', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_error_connection' => __('Başvuru formu: Bağlantı hatası mesajı', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'cf7_required_msg' => __('Contact Form 7: KVKK kutusu işaretlenmedi uyarısı', 'sem-grup-kvkk-uyumluluk-eklentisi'),
        ];
    }

    public function field_visitor_text($args) {
        $key = $args['key'];
        $settings = $this->get_settings();
        $is_long = '_desc' === substr($key, -5) || 'embed_notice' === $key || 0 === strpos($key, 'req_type_')
            || in_array($key, ['req_identity', 'req_identity_help', 'req_success', 'req_error_fields', 'cf7_required_msg'], true);
        ?>
        <input type="text"
               id="<?php echo esc_attr('kvkk-' . $key); ?>"
               name="<?php echo esc_attr(self::OPTION_NAME . '[' . $key . ']'); ?>"
               value="<?php echo esc_attr($settings[$key]); ?>"
               class="<?php echo esc_attr($is_long ? 'large-text' : 'regular-text'); ?>" />
        <?php if ('embed_notice' === $key) : ?>
            <p class="description"><?php
                /* translators: the literal "%s" placeholder the admin types into the notice; it is not replaced here. */
                esc_html_e('%s yerine sağlayıcının adı (Google Maps, YouTube, Vimeo) gelir.', 'sem-grup-kvkk-uyumluluk-eklentisi');
            ?></p>
        <?php endif; ?>
        <?php
    }

    public function field_retention_months() {
        $value = get_option('kvkk_plugin_retention_months', '24');
        ?>
        <input type="number" min="0" max="120" name="kvkk_plugin_retention_months" value="<?php echo esc_attr($value); ?>" class="small-text" />
        <?php esc_html_e('ay', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
        <p class="description">
            <?php esc_html_e('Bu sürenin dolmasından sonra rıza kayıtları kalıcı olarak silinir (her gece otomatik çalışır). 0 = süresiz sakla — KVKK\'nın "işleme amacıyla sınırlı, gerektiği kadar saklama" ilkesi nedeniyle önerilmez. Varsayılan: 24 ay.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
        </p>
        <?php
    }

    public function field_ga4_measurement_id() {
        $value = get_option('kvkk_plugin_ga4_measurement_id', '');
        ?>
        <input type="text" name="kvkk_plugin_ga4_measurement_id" value="<?php echo esc_attr($value); ?>" class="regular-text" placeholder="G-XXXXXXXXXX" />
        <p class="description">
            <?php esc_html_e('İsteğe bağlı. Girilirse Google Analytics otomatik eklenir; "Analiz" çerez kategorisine bağlıdır, yani yalnızca ziyaretçi onay verdikten sonra çalışır.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
        </p>
        <?php
    }

    /**
     * Renk ayarları: option adı => [etiket, seçicinin "Varsayılan" rengi,
     * ön yüzdeki CSS varsayılanı (alan boşken), neyi boyadığı]. Boş = varsayılan.
     */
    public static function get_color_options() {
        return [
            'kvkk_plugin_color_accent' => [
                __('Düğme rengi', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                '#1e7e34',
                '#1e7e34',
                __('"Kabul et", "Reddet", "Tercihleri kaydet" ve harita/video yer tutucusundaki "İçeriği göster" düğmelerinin zemini ve kenarı. Üzerine gelince otomatik biraz koyulaşır.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            ],
            'kvkk_plugin_color_banner_bg' => [
                __('Bant zemini', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                '#1d2327',
                'rgba(0, 0, 0, 0.85)',
                __('Çerez bandının arka planı ve sayfanın köşesindeki "Çerez ayarları" düğmesinin zemini.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            ],
            'kvkk_plugin_color_banner_text' => [
                __('Bant yazısı', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                '#ffffff',
                '#ffffff',
                __('Bant metni, "Tercihleri yönet" düğmesinin yazısı ve çerçevesi, köşedeki "Çerez ayarları" düğmesinin yazısı.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            ],
        ];
    }

    public function field_banner_colors() {
        $texts = $this->get_settings();
        ?>
        <div class="kvkk-color-preview" id="kvkk-color-preview" aria-hidden="true">
            <div class="kvkk-color-preview__label"><?php esc_html_e('Canlı önizleme', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></div>
            <div class="kvkk-color-preview__page">
                <div class="kvkk-color-preview__banner">
                    <span class="kvkk-color-preview__text"><?php echo esc_html(wp_trim_words($texts['cookie_banner_text'], 14)); ?></span>
                    <span class="kvkk-color-preview__actions">
                        <span class="kvkk-color-preview__manage"><?php echo esc_html($texts['btn_manage']); ?></span>
                        <span class="kvkk-color-preview__button"><?php echo esc_html($texts['btn_reject']); ?></span>
                        <span class="kvkk-color-preview__button"><?php echo esc_html($texts['btn_accept']); ?></span>
                    </span>
                </div>
                <span class="kvkk-color-preview__reopen"><?php echo esc_html($texts['btn_reopen']); ?></span>
            </div>
        </div>
        <?php
        foreach (self::get_color_options() as $option => $info) {
            $value = (string) get_option($option, '');
            // Etiket <label> DIŞINDA: wpColorPicker sarmalayan <label>'ı seçici
            // kapalıyken gizli kalan .wp-picker-input-wrap içine taşıyor.
            ?>
            <div class="kvkk-color-row">
                <span class="kvkk-color-row__label" id="<?php echo esc_attr($option . '-label'); ?>"><?php echo esc_html($info[0]); ?></span>
                <input type="text" class="kvkk-color-field" name="<?php echo esc_attr($option); ?>" value="<?php echo esc_attr($value); ?>"
                       data-default-color="<?php echo esc_attr($info[1]); ?>" data-css-default="<?php echo esc_attr($info[2]); ?>"
                       aria-labelledby="<?php echo esc_attr($option . '-label'); ?>" aria-describedby="<?php echo esc_attr($option . '-desc'); ?>" />
                <p class="description" id="<?php echo esc_attr($option . '-desc'); ?>"><?php echo esc_html($info[3]); ?></p>
            </div>
            <?php
        }
        ?>
        <div class="kvkk-color-row">
            <span class="kvkk-color-row__label"><?php esc_html_e('Düğme yazısı', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></span>
            <strong id="kvkk-color-auto-text" data-white="<?php esc_attr_e('otomatik: beyaz', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>" data-black="<?php esc_attr_e('otomatik: siyah', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>"></strong>
            <p class="description"><?php esc_html_e('Ayarlanmaz: okunurluk için düğme rengine göre siyah ya da beyaz seçilir. Kabul ve Reddet her zaman aynı renktedir (KVK Kurulu Çerez Rehberi: iki seçenek eşit belirginlikte olmalı). Alanı boş bırakmak eklentinin varsayılan rengini kullanır.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></p>
        </div>
        <?php
    }

    /**
     * Ayarlardan gelen renkleri CSS değişkenleri olarak basar (bkz.
     * assets/kvkk-plugin.css). Hiçbiri ayarlı değilse hiçbir şey eklemez.
     */
    private function get_color_css() {
        $accent = sanitize_hex_color((string) get_option('kvkk_plugin_color_accent', ''));
        $bg = sanitize_hex_color((string) get_option('kvkk_plugin_color_banner_bg', ''));
        $text = sanitize_hex_color((string) get_option('kvkk_plugin_color_banner_text', ''));
        $vars = '';
        if ($accent) {
            $vars .= '--kvkk-accent:' . $accent . ';--kvkk-accent-hover:' . self::shade_hex($accent, -0.18) . ';--kvkk-accent-text:' . self::readable_text_color($accent) . ';';
        }
        if ($bg) {
            $vars .= '--kvkk-banner-bg:' . $bg . ';';
        }
        if ($text) {
            $vars .= '--kvkk-banner-text:' . $text . ';';
        }
        return $vars ? '.kvkk-cookie-banner,.kvkk-cookie-reopen,.kvkk-embed{' . $vars . '}' : '';
    }

    /** #rrggbb rengi $ratio oranında koyulaştırır (negatif) ya da açar (pozitif). */
    public static function shade_hex($hex, $ratio) {
        $hex = ltrim($hex, '#');
        if (3 === strlen($hex)) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        $out = '#';
        foreach (str_split($hex, 2) as $part) {
            $c = hexdec($part);
            $c = $ratio < 0 ? $c * (1 + $ratio) : $c + (255 - $c) * $ratio;
            $out .= str_pad(dechex((int) round(max(0, min(255, $c)))), 2, '0', STR_PAD_LEFT);
        }
        return $out;
    }

    /** Arka plan rengine göre WCAG kontrastı daha yüksek olan yazı rengi (siyah/beyaz). */
    public static function readable_text_color($hex) {
        $hex = ltrim($hex, '#');
        if (3 === strlen($hex)) {
            $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
        }
        $lum = 0;
        foreach ([0.2126, 0.7152, 0.0722] as $i => $weight) {
            $c = hexdec(substr($hex, $i * 2, 2)) / 255;
            $c = $c <= 0.03928 ? $c / 12.92 : pow(($c + 0.055) / 1.055, 2.4);
            $lum += $weight * $c;
        }
        // Beyazla kontrast (1.05)/(L+0.05), siyahla (L+0.05)/0.05; eşitlik noktası L≈0.179.
        return $lum > 0.179 ? '#111111' : '#ffffff';
    }

    public function field_block_embeds() {
        $enabled = get_option(KVKK_Embed_Blocker::OPTION_ENABLED, 'yes');
        $videos = get_option(KVKK_Embed_Blocker::OPTION_VIDEOS, 'yes');
        ?>
        <input type="hidden" name="<?php echo esc_attr(KVKK_Embed_Blocker::OPTION_ENABLED); ?>" value="no" />
        <label>
            <input type="checkbox" name="<?php echo esc_attr(KVKK_Embed_Blocker::OPTION_ENABLED); ?>" value="yes" <?php checked($enabled, 'yes'); ?> />
            <?php esc_html_e('Google Haritalar gömmelerini ziyaretçi onay verene kadar yükleme', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
        </label>
        <br />
        <input type="hidden" name="<?php echo esc_attr(KVKK_Embed_Blocker::OPTION_VIDEOS); ?>" value="no" />
        <label>
            <input type="checkbox" name="<?php echo esc_attr(KVKK_Embed_Blocker::OPTION_VIDEOS); ?>" value="yes" <?php checked($videos, 'yes'); ?> />
            <?php esc_html_e('YouTube ve Vimeo videolarını da onaya bağla', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
        </label>
        <p class="description">
            <?php esc_html_e('Açıkken çerez tercihlerine "Harita ve harici içerik" kategorisi eklenir. Gömülü içeriğin yerinde bir uyarı ve "İçeriği göster" düğmesi görünür; ziyaretçi bu kategoriye onay verince içerik sayfa yenilenmeden yüklenir. Bu sağlayıcılar kendi çerezlerini bıraktığı için önerilen ayar: açık.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
        </p>
        <?php
    }

    public function field_delete_data_on_uninstall() {
        $value = get_option('kvkk_plugin_delete_data_on_uninstall', 'no');
        ?>
        <input type="hidden" name="kvkk_plugin_delete_data_on_uninstall" value="no" />
        <label>
            <input type="checkbox" name="kvkk_plugin_delete_data_on_uninstall" value="yes" <?php checked($value, 'yes'); ?> />
            <?php esc_html_e('Eklenti Eklentiler ekranından tamamen kaldırıldığında rıza günlüğü tablosu da silinsin.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
        </label>
        <p class="description">
            <?php esc_html_e('Varsayılan: kapalı. Rıza kayıtları KVKK kapsamında ispat yükümlülüğü taşıdığından, eklenti kaldırılsa bile saklanmaya devam eder; bu kutuyu işaretlerseniz kaldırma sırasında geri dönülemez şekilde silinir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
        </p>
        <?php
    }

    /**
     * Varsayılan (İngilizce) içerik: eklenti ilk kurulduğunda, henüz hiçbir
     * dil sekmesi doldurulmamışken tüm ziyaretçilere bu metinler gösterilir.
     * Türkçe (veya başka bir dil) içerik girmek isteyen yönetici, Ayarlar
     * ekranındaki dil seçiciden ilgili sekmeye geçip kendi metnini girer.
     */
    public function get_default_settings($locale = null) {
        $defaults = [
            'aydinlatma_metni' => __('Enter your privacy/KVKK notice text here.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'aydinlatma_page_id' => 0,
            'cookie_banner_text' => __('We use strictly necessary cookies and, with your consent, analytics and marketing cookies. You can change your choice at any time via "Cookie settings".', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'checkbox_label' => __('I have read the Privacy Notice.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'checkbox_required' => 'yes',
            'metin_surumu' => '',
            'enable_cookie_banner' => 1,
            'gizlilik_politikasi' => __('Enter your privacy policy text here.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'gizlilik_page_id' => 0,
            'iptal_iade_politikasi' => __('Enter your cancellation and refund terms here.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'iptal_page_id' => 0,
            'cerez_politikasi' => __('Enter your cookie policy text here.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'cerez_page_id' => 0,
            'surdurulebilirlik' => __('Enter your required sustainability statement text here.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'surdurulebilirlik_page_id' => 0,
            'genel_satis_sozlesmesi' => __('Enter your General Sales and Service Agreement text here.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'genel_sozlesme_page_id' => 0,
            'yurtdisi_aktarim' => __('We use third-party services (such as Google Analytics) that may process your data on servers located outside your country. Describe here which services you use, which countries the data goes to, and the legal safeguard relied on for that transfer.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'yurtdisi_page_id' => 0,
        ];
        $defaults = array_merge($defaults, $this->get_visitor_text_defaults());

        if ('tr' === $locale) {
            $defaults = array_merge($defaults, $this->get_turkish_defaults());
        }

        /** Başka diller için varsayılan metin sağlamak isteyenler bu filtreyi kullanır. */
        return apply_filters('kvkk_plugin_default_settings', $defaults, $locale);
    }

    /**
     * Ziyaretçinin gördüğü bant/kategori/yer tutucu metinleri. Ayarlarda dil
     * sekmesi bazında düzenlenebilir (kvkk_plugin_settings[locales][dil]).
     */
    public function get_visitor_text_defaults() {
        return [
            'btn_manage' => __('Manage preferences', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'btn_reject' => __('Reject', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'btn_accept' => __('Accept', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'btn_save' => __('Save preferences', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'btn_reopen' => __('Cookie settings', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'cat_necessary_label' => __('Necessary', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'cat_necessary_desc' => __('Required for the site to work properly. Cannot be switched off.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'cat_analytics_label' => __('Analytics', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'cat_analytics_desc' => __('Helps us understand how visitors use the site, so we can improve it.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'cat_marketing_label' => __('Marketing', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'cat_marketing_desc' => __('Used to show ads and content that are more relevant to you.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'cat_external_label' => __('Maps & external content', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'cat_external_desc' => __('Embedded content from other sites, such as Google Maps or videos. These providers may set their own cookies.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            /* translators: %s: provider name, e.g. Google Maps */
            'embed_notice' => __('This content is provided by %s. Loading it may let the provider set cookies.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'embed_button' => __('Show content', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_name' => __('Full name', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_email' => __('Email address', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_type' => __('Request type', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_type_access' => __('Access — I want to know what personal data you hold about me', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_type_correction' => __('Correction — my data is inaccurate or incomplete', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_type_erasure' => __('Erasure — I want my personal data deleted', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_type_objection' => __('Objection — I object to a specific processing activity', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_type_other' => __('Other', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_identity' => __('Identity verification (e.g. your account username, order number, or ID number)', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_identity_help' => __('Helps us confirm the request is really from you before we act on it.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_details' => __('Details of your request', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_submit' => __('Submit request', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_success' => __('Thank you, your request has been received. We will respond within 30 days.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_error_fields' => __('Please fill in your name, a valid email, and the details of your request.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_error_generic' => __('Something went wrong. Please try again.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'req_error_connection' => __('Connection error. Please try again.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'cf7_required_msg' => __('Please confirm that you have read the Privacy Notice.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
        ];
    }

    /**
     * Türkçe dil sekmesinin varsayılanları. Çeviri dosyası (.mo) yerine
     * doğrudan burada: metinler zaten dil bazlı ayar olarak düzenleniyor;
     * Türkçe bir sitede kurulur kurulmaz Türkçe görünmeleri için.
     */
    public function get_turkish_defaults() {
        return [
            'aydinlatma_metni' => 'Buraya KVKK aydınlatma metninizi girin.',
            'cookie_banner_text' => 'Sitemizde zorunlu çerezleri ve onayınız hâlinde analiz ve pazarlama çerezlerini kullanıyoruz. Tercihinizi istediğiniz zaman "Çerez ayarları" bölümünden değiştirebilirsiniz.',
            'checkbox_label' => 'Aydınlatma Metni\'ni okudum.',
            'gizlilik_politikasi' => 'Buraya gizlilik politikanızı girin.',
            'iptal_iade_politikasi' => 'Buraya iptal ve iade koşullarınızı girin.',
            'cerez_politikasi' => 'Buraya çerez politikanızı girin.',
            'surdurulebilirlik' => 'Buraya Turizm Bakanlığı zorunlu sürdürülebilirlik metninizi girin.',
            'genel_satis_sozlesmesi' => 'Buraya Genel Satış ve Hizmet Sözleşmesi metninizi girin.',
            'yurtdisi_aktarim' => 'Google Analytics gibi, verilerinizi yurt dışındaki sunucularda işleyebilecek üçüncü taraf hizmetler kullanıyoruz. Burada hangi hizmetleri kullandığınızı, verilerin hangi ülkelere aktarıldığını ve bu aktarımda dayanılan hukuki güvenceyi (KVKK md. 9) açıklayın.',
            'btn_manage' => 'Tercihleri yönet',
            'btn_reject' => 'Reddet',
            'btn_accept' => 'Kabul et',
            'btn_save' => 'Tercihleri kaydet',
            'btn_reopen' => 'Çerez ayarları',
            'cat_necessary_label' => 'Zorunlu',
            'cat_necessary_desc' => 'Sitenin düzgün çalışması için gereklidir. Kapatılamaz.',
            'cat_analytics_label' => 'Analiz',
            'cat_analytics_desc' => 'Ziyaretçilerin siteyi nasıl kullandığını anlamamıza ve siteyi geliştirmemize yardımcı olur.',
            'cat_marketing_label' => 'Pazarlama',
            'cat_marketing_desc' => 'Size daha ilgili reklam ve içerikler göstermek için kullanılır.',
            'cat_external_label' => 'Harita ve harici içerik',
            'cat_external_desc' => 'Google Haritalar veya videolar gibi başka sitelerden gömülen içerikler. Bu sağlayıcılar kendi çerezlerini bırakabilir.',
            'embed_notice' => 'Bu içerik %s tarafından sağlanmaktadır. Yüklendiğinde sağlayıcı çerez bırakabilir.',
            'embed_button' => 'İçeriği göster',
            'req_name' => 'Ad soyad',
            'req_email' => 'E-posta adresi',
            'req_type' => 'Başvuru türü',
            'req_type_access' => 'Bilgi talebi — hakkımda hangi kişisel verilerin işlendiğini öğrenmek istiyorum',
            'req_type_correction' => 'Düzeltme — verilerim eksik veya yanlış',
            'req_type_erasure' => 'Silme — kişisel verilerimin silinmesini istiyorum',
            'req_type_objection' => 'İtiraz — belirli bir işleme faaliyetine itiraz ediyorum',
            'req_type_other' => 'Diğer',
            'req_identity' => 'Kimlik doğrulama (ör. üyelik kullanıcı adınız, sipariş numaranız veya T.C. kimlik numaranız)',
            'req_identity_help' => 'Talebin gerçekten size ait olduğunu, işlem yapmadan önce doğrulamamıza yardımcı olur.',
            'req_details' => 'Talebinizin ayrıntıları',
            'req_submit' => 'Başvuruyu gönder',
            'req_success' => 'Teşekkürler, başvurunuz alındı. En geç 30 gün içinde yanıt vereceğiz.',
            'req_error_fields' => 'Lütfen adınızı, geçerli bir e-posta adresini ve talebinizin ayrıntılarını yazın.',
            'req_error_generic' => 'Bir sorun oluştu. Lütfen tekrar deneyin.',
            'req_error_connection' => 'Bağlantı hatası. Lütfen tekrar deneyin.',
            'cf7_required_msg' => 'Lütfen Aydınlatma Metni\'ni okuduğunuzu onaylayın.',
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
        if ($locale === null) {
            $locale = is_admin() ? $this->get_editing_language() : $this->get_current_language();
        }
        $defaults = $this->get_default_settings($locale);
        $raw = get_option(self::OPTION_NAME, []);

        if ($this->is_legacy_storage($raw)) {
            return $this->replace_outdated_defaults(wp_parse_args($raw, $defaults), $locale);
        }

        $locales = isset($raw['locales']) && is_array($raw['locales']) ? $raw['locales'] : [];
        $default_locale = isset($raw['default_locale']) && $raw['default_locale'] !== '' ? $raw['default_locale'] : 'en';
        $fallback = isset($locales[$default_locale]) ? $locales[$default_locale] : [];
        $for_locale = isset($locales[$locale]) ? $locales[$locale] : $fallback;
        $merged = wp_parse_args($for_locale, $defaults);

        /**
         * wp_parse_args() sadece eksik anahtarları varsayılana tamamlar; bir dil
         * sekmesi hiç doldurulmadan kaydedilirse (örn. yönetici o dile hiç
         * geçmeden formu gönderirse) metin alanları boş string olarak saklanır
         * ve banner/checkbox kalıcı olarak boş görünür. Serbest metin
         * alanlarında boş string'i de "girilmemiş" say, varsayılana dön.
         */
        foreach ($defaults as $key => $default_value) {
            if (is_string($default_value) && $default_value !== '' && isset($merged[$key]) && $merged[$key] === '') {
                $merged[$key] = $default_value;
            }
        }

        return $this->replace_outdated_defaults($merged, $locale);
    }

    /**
     * Eski sürümlerin varsayılan metinleri hukuken sorunluydu: çerez bandı
     * örtülü rıza ("devam ederek kabul etmiş olursunuz"), onay kutusu ise
     * gereksiz açık rıza istiyordu. Ayar formu varsayılanla dolu geldiği için
     * bu metinler çoğu sitede olduğu gibi kaydedildi. Kayıtlı değer eski
     * varsayılanla birebir aynıysa güncel metni göster; yöneticinin kendi
     * yazdığı metne dokunma.
     */
    public function replace_outdated_defaults($settings, $locale = null) {
        $outdated = [
            'cookie_banner_text' => [
                'This site uses cookies. By continuing to browse, you agree to our use of cookies.' => __('We use strictly necessary cookies and, with your consent, analytics and marketing cookies. You can change your choice at any time via "Cookie settings".', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                // Ücretsiz 1.0.6 varsayılanı: orada Reddet/Çerez ayarları yoktu; 2.0.0'da tam metin.
                'Sitemizde zorunlu çerezleri ve onayınız hâlinde diğer çerezleri kullanıyoruz.' => 'Sitemizde zorunlu çerezleri ve onayınız hâlinde analiz ve pazarlama çerezlerini kullanıyoruz. Tercihinizi istediğiniz zaman "Çerez ayarları" bölümünden değiştirebilirsiniz.',
                'Bu site çerez kullanmaktadır. Devam ederek çerez kullanımını kabul etmiş olursunuz.' => 'Sitemizde zorunlu çerezleri ve onayınız hâlinde analiz ve pazarlama çerezlerini kullanıyoruz. Tercihinizi istediğiniz zaman "Çerez ayarları" bölümünden değiştirebilirsiniz.',
            ],
            'checkbox_label' => [
                'I agree to the processing of my personal data as described in the privacy notice.' => __('I have read the Privacy Notice.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                'Kişisel verilerimin KVKK kapsamında işlenmesini kabul ediyorum.' => 'Aydınlatma Metni\'ni okudum.',
            ],
        ];
        foreach ($outdated as $key => $map) {
            if (isset($settings[$key]) && is_string($settings[$key]) && isset($map[trim($settings[$key])])) {
                $settings[$key] = $map[trim($settings[$key])];
            }
        }

        /*
         * 1.2.0'a kadar her dil sekmesi İngilizce varsayılanlarla dolu geldi;
         * Türkçe sekmede kaydedilen "Enter your…" yer tutucuları olduğu gibi
         * saklandı. Kayıtlı metin başka bir dilin varsayılanıyla birebir
         * aynıysa (yani elle yazılmamışsa) bu dilin kendi varsayılanını göster.
         */
        if (null !== $locale) {
            $own = $this->get_default_settings($locale);
            foreach (array_keys(self::get_available_languages()) as $code) {
                if ($code === $locale) {
                    continue;
                }
                foreach ($this->get_default_settings($code) as $key => $other_default) {
                    if (is_string($other_default) && '' !== $other_default && isset($settings[$key], $own[$key])
                        && is_string($settings[$key]) && trim($settings[$key]) === trim($other_default)) {
                        $settings[$key] = $own[$key];
                    }
                }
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
        $html_fields = ['aydinlatma_metni', 'gizlilik_politikasi', 'iptal_iade_politikasi', 'cerez_politikasi', 'surdurulebilirlik', 'genel_satis_sozlesmesi', 'yurtdisi_aktarim'];
        $text_fields = array_merge(['cookie_banner_text', 'checkbox_label', 'metin_surumu'], array_keys($this->get_visitor_text_defaults()));
        $page_fields = ['aydinlatma_page_id', 'gizlilik_page_id', 'iptal_page_id', 'cerez_page_id', 'surdurulebilirlik_page_id', 'genel_sozlesme_page_id', 'yurtdisi_page_id'];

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
         * ("Kaydet'e basınca içerik silindi"). İşlenmiş yapıyı tanı, her dili
         * yeniden temizleyerek olduğu gibi koru.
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

    /**
     * Yasal metin alanı için WordPress editörü (Görsel + Metin sekmeli):
     * başlık, kalın yazı, liste ve bağlantı verilebilsin. Kaydetme zaten
     * wp_kses_post() ile yapılıyor. Editör kimliği dile göre benzersiz.
     */
    private function render_rich_text_field($key, $value) {
        wp_editor((string) $value, 'kvkk_' . $key . '_' . sanitize_key($this->get_editing_language()), [
            'textarea_name' => self::OPTION_NAME . '[' . $key . ']',
            'textarea_rows' => 10,
            'media_buttons' => false,
            'teeny' => false,
            'quicktags' => true,
        ]);
    }

    public function field_aydinlatma_metni() {
        $settings = $this->get_settings();
        ?>
        <?php $this->render_rich_text_field('aydinlatma_metni', $settings['aydinlatma_metni']); ?>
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

    public function field_metin_surumu() {
        $settings = $this->get_settings();
        ?>
        <input type="text"
               name="<?php echo esc_attr(self::OPTION_NAME); ?>[metin_surumu]"
               value="<?php echo esc_attr($settings['metin_surumu'] ?? ''); ?>"
               class="regular-text"
               placeholder="2026-09-01" />
        <p class="description">
            <?php esc_html_e('Aydınlatma/rıza metnini esaslı değiştirdiğinizde bu değeri güncelleyin (ör. tarih). Üye rıza kayıtları bu sürümle damgalanır; böylece hangi metne rıza verildiği ispatlanabilir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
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
        <?php $this->render_rich_text_field('gizlilik_politikasi', $settings['gizlilik_politikasi']); ?>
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
        <?php $this->render_rich_text_field('iptal_iade_politikasi', $settings['iptal_iade_politikasi']); ?>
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
        <?php $this->render_rich_text_field('cerez_politikasi', $settings['cerez_politikasi']); ?>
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
        <?php $this->render_rich_text_field('surdurulebilirlik', $settings['surdurulebilirlik']); ?>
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
        <?php $this->render_rich_text_field('genel_satis_sozlesmesi', $settings['genel_satis_sozlesmesi']); ?>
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

    public function field_yurtdisi_aktarim() {
        $settings = $this->get_settings();
        ?>
        <?php $this->render_rich_text_field('yurtdisi_aktarim', $settings['yurtdisi_aktarim']); ?>
        <p class="description">
            <?php esc_html_e('KVKK Md. 9: yurt dışındaki bir hizmete (ör. Google Analytics) veri gönderiliyorsa bunun ayrıca bildirilmesi gerekir. [kvkk_yurtdisi_aktarim] kısa kodu ile gösterilir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
        </p>
        <p>
            <label for="kvkk_yurtdisi_page">
                <?php esc_html_e('Alternatif olarak bir sayfa seçin:', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
            </label><br />
            <?php
            wp_dropdown_pages([
                'name' => esc_attr(self::OPTION_NAME . '[yurtdisi_page_id]'),
                'id' => 'kvkk_yurtdisi_page',
                'selected' => isset($settings['yurtdisi_page_id']) ? (int) $settings['yurtdisi_page_id'] : 0,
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
        $base_url = add_query_arg(['page' => KVKK_Admin_Menu::PAGE_SLUG, 'tab' => 'settings'], admin_url('admin.php'));
        ?>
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
                ?>
                <div class="kvkk-settings-grid">
                    <div class="kvkk-settings-col">
                        <?php $this->render_settings_card('kvkk_legal_primary'); ?>
                        <?php $this->render_settings_card('kvkk_forms'); ?>
                    </div>
                    <div class="kvkk-settings-col">
                        <?php $this->render_settings_card('kvkk_banner'); ?>
                        <?php $this->render_settings_card('kvkk_integrations'); ?>
                    </div>
                </div>
                <?php $this->render_settings_card('kvkk_legal_other', 'kvkk-card--split'); ?>
                <details class="kvkk-card kvkk-card--split kvkk-card--details">
                    <summary><h2><?php esc_html_e('Ziyaretçi Metinleri (bant düğmeleri, kategoriler, yer tutucu, başvuru formu)', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></h2></summary>
                    <?php $this->render_settings_card('kvkk_visitor_texts', '', false); ?>
                </details>
                <?php submit_button(); ?>
            </form>
            <h2><?php esc_html_e('Kısa Kodlar', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></h2>
            <ul>
                <li><code>[kvkk_aydinlatma]</code> - <?php esc_html_e('Aydınlatma metnini gösterir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></li>
                <li><code>[kvkk_checkbox]</code> - <?php esc_html_e('Formlarda kullanılmak üzere KVKK onay kutusu gösterir. Contact Form 7 formlarının içine de aynen yazılabilir: orada sunucu tarafında zorunluluk denetlenir ve rıza, formdaki e-posta adresiyle ilişkilendirilerek kaydedilir. CF7\'de isteğe bağlı yapmak için: [kvkk_checkbox optional]', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></li>
                <li><code>[kvkk_gizlilik]</code> - <?php esc_html_e('Gizlilik politikası metnini gösterir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></li>
                <li><code>[kvkk_iptal]</code> - <?php esc_html_e('İptal ve iade koşulları metnini gösterir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></li>
                <li><code>[kvkk_cerez_politikasi]</code> - <?php esc_html_e('Çerez politikası metnini gösterir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></li>
                <li><code>[kvkk_surdurulebilirlik]</code> - <?php esc_html_e('Sürdürülebilirlik metnini gösterir (Turizm Bakanlığı).', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></li>
                <li><code>[kvkk_genel_sozlesme]</code> - <?php esc_html_e('Genel Satış ve Hizmet Sözleşmesi metnini gösterir (Turizm Bakanlığı).', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></li>
                <li><code>[kvkk_yurtdisi_aktarim]</code> - <?php esc_html_e('Yurt dışına veri aktarımı bildirimini gösterir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></li>
                <li><code>[kvkk_veri_talep_formu]</code> - <?php esc_html_e('KVKK veri sahibi başvuru formunu gösterir.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></li>
            </ul>
        <?php
    }

    /**
     * Bir ayar bölümünü kart olarak çizer: başlık + her alan için etiket ve
     * alanın kendi field_*() çıktısı. WordPress'in tablo düzeni (etiket solda,
     * alan sağda) yarım genişlikte çok dar kaldığı için etiket alanın üstünde.
     */
    private function render_settings_card($section_id, $extra_class = '', $wrap = true) {
        global $wp_settings_sections, $wp_settings_fields;
        $page = 'sem-grup-kvkk-uyumluluk-eklentisi';
        $section = isset($wp_settings_sections[$page][$section_id]) ? $wp_settings_sections[$page][$section_id] : null;
        $fields = isset($wp_settings_fields[$page][$section_id]) ? $wp_settings_fields[$page][$section_id] : [];
        if (!$section) {
            return;
        }
        if ($wrap) {
            echo '<div class="' . esc_attr(trim('kvkk-card ' . $extra_class)) . '">';
            echo '<h2>' . esc_html($section['title']) . '</h2>';
        }
        if (!empty($section['callback']) && is_callable($section['callback'])) {
            call_user_func($section['callback'], $section);
        }
        echo '<div class="kvkk-card__fields">';
        foreach ($fields as $field) {
            echo '<div class="kvkk-field">';
            if (!empty($field['args']['label_for'])) {
                echo '<label class="kvkk-field__title" for="' . esc_attr($field['args']['label_for']) . '">' . esc_html($field['title']) . '</label>';
            } else {
                echo '<div class="kvkk-field__title">' . esc_html($field['title']) . '</div>';
            }
            call_user_func($field['callback'], $field['args']);
            echo '</div>';
        }
        echo '</div>';
        if ($wrap) {
            echo '</div>';
        }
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
            <input type="checkbox" name="<?php echo esc_attr($atts['name']); ?>" <?php echo esc_attr($required_attr); ?>
                   class="kvkk-consent-checkbox"
                   data-kvkk-label="<?php echo esc_attr($atts['label']); ?>" />
            <span><?php echo wp_kses_post($this->get_checkbox_label_html($atts['label'], $settings)); ?></span>
        </label>
        <?php
        return ob_get_clean();
    }

    /**
     * Onay kutusu etiketi (HTML). Ayarlarda aydınlatma sayfası seçiliyse
     * etiketteki "Aydınlatma Metni" / "Privacy Notice" ifadesi o sayfaya
     * bağlanır; ifade yoksa sayfa bağlantısı sona eklenir. Ziyaretçi
     * teyit ettiği metne tek tıkla ulaşabilmeli.
     */
    public function get_checkbox_label_html($label, $settings) {
        $label_html = esc_html($label);
        $page_id = isset($settings['aydinlatma_page_id']) ? (int) $settings['aydinlatma_page_id'] : 0;
        if (!$page_id || 'publish' !== get_post_status($page_id)) {
            return $label_html;
        }
        $link_open = '<a href="' . esc_url(get_permalink($page_id)) . '" target="_blank" rel="noopener">';
        foreach (apply_filters('kvkk_plugin_checkbox_link_phrases', ['Aydınlatma Metni', 'Privacy Notice']) as $phrase) {
            $phrase_html = esc_html($phrase);
            $pos = strpos($label_html, $phrase_html);
            if (false !== $pos) {
                return substr_replace($label_html, $link_open . $phrase_html . '</a>', $pos, strlen($phrase_html));
            }
        }
        return $label_html . ' (' . $link_open . esc_html(get_the_title($page_id)) . '</a>)';
    }

    /**
     * Çerez bandı kabulünü ve [kvkk_checkbox] işaretlenip form gönderildiğinde
     * rıza olayını günlüğe yazar. Bilgi: checkbox'ın içine gömüldüğü form
     * (Contact Form 7, özel form vb.) hangi alanın e-posta olduğunu bilmediğimiz
     * için, oturum açmamış ziyaretçilerde kayıt kimliksiz (anonim) kalır —
     * kimlik eşlemesi ancak oturum açmış kullanıcılar için otomatik yapılabilir.
     */
    public function ajax_log_consent() {
        check_ajax_referer('kvkk_log_consent', 'nonce');

        $context = isset($_POST['context']) ? sanitize_key(wp_unslash($_POST['context'])) : '';
        if (!in_array($context, ['cookie_banner', 'form_checkbox'], true)) {
            wp_send_json_error(['message' => 'invalid_context'], 400);
        }

        if ('cookie_banner' === $context) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- json_decode()'un çıktısı aşağıda sadece bilinen kategori anahtarları için truthy/falsy olarak okunuyor (!empty($submitted[$cat_key])); gönderilen string değerin kendisi hiçbir yerde saklanmıyor/yazdırılmıyor.
            $submitted_raw = isset($_POST['categories']) ? wp_unslash($_POST['categories']) : '';
            $submitted = is_string($submitted_raw) ? json_decode($submitted_raw, true) : null;
            $categories = [];
            foreach (self::get_cookie_categories() as $cat_key => $cat) {
                $categories[$cat_key] = !empty($cat['locked'])
                    || (is_array($submitted) && !empty($submitted[$cat_key]));
            }
            $mode = isset($_POST['mode']) ? sanitize_key(wp_unslash($_POST['mode'])) : 'custom';
            if (!in_array($mode, ['accept_all', 'reject_all', 'custom'], true)) {
                $mode = 'custom';
            }
            $payload = ['event' => 'cookie_banner_choice', 'mode' => $mode, 'categories' => $categories];
        } else {
            $payload = [
                'label' => isset($_POST['label']) ? sanitize_text_field(wp_unslash($_POST['label'])) : '',
                'page_url' => isset($_POST['page_url']) ? esc_url_raw(wp_unslash($_POST['page_url'])) : '',
            ];
        }

        $settings = $this->get_settings();
        $id = KVKK_Consent_Log::log($context, $payload, [
            'text_version' => isset($settings['metin_surumu']) ? $settings['metin_surumu'] : '',
        ]);

        wp_send_json_success(['stored' => $id > 0]);
    }

    /**
     * Bir banner göstermek yetmez: rıza verilmeden üçüncü taraf script'lerin
     * (Analytics, reklam pikselleri vb.) hiç ÇALIŞMAMASI gerekir. Bunun için
     * `wp_enqueue_script()` ile kaydedilmiş bir handle, şu filtreyle bir
     * kategoriye bağlanabilir:
     *
     *     add_filter('kvkk_plugin_gated_scripts', function ($gated) {
     *         $gated['my-analytics-handle'] = 'analytics';
     *         return $gated;
     *     });
     *
     * Bağlanan script <script type="text/plain" data-kvkk-category="...">
     * olarak basılır (tarayıcı çalıştırmaz); assets/kvkk-plugin.js, ilgili
     * kategoriye rıza verildiğinde bunu gerçek bir <script>'e çevirip
     * etkinleştirir — sayfa yenilenmeden, rıza verildiği an.
     *
     * Enqueue edilmeyen satır-içi script'ler (ör. elle basılan bir izleme
     * kodu) için aynı öznitelikler doğrudan yazılabilir; bkz. render_ga4_snippet().
     */
    public function gate_script_tag($tag, $handle, $src) {
        $gated = apply_filters('kvkk_plugin_gated_scripts', []);
        if (!isset($gated[$handle])) {
            return $tag;
        }

        $category = sanitize_key($gated[$handle]);
        $tag = preg_replace('/\ssrc=([\'"]).*?\1/', '', $tag, 1);
        $tag = preg_replace(
            '/<script\b/',
            '<script type="text/plain" data-kvkk-category="' . esc_attr($category) . '" data-kvkk-src="' . esc_url($src) . '"',
            $tag,
            1
        );

        return $tag;
    }

    /**
     * Google Consent Mode v2: gtag.js kendisi (aşağıdaki render_ga4_snippet())
     * rıza gelmeden hiç çalışmayacak şekilde zaten engellendiği için bu adım
     * bizim tasarımımızda zorunlu değil, ama Google Ads/Analytics tarafında
     * dönüşüm izlemenin doğru çalışması için artık fiilen beklenen bir sinyal;
     * ayrıca ileride sayfaya eklenebilecek başka Google etiketleri de bu
     * sinyali okuyabilir. `wp_head`'de EN ERKEN (öncelik 1) basılır ve her
     * zaman (gated değil) çalışır — sadece dataLayer/gtag'i tanımlayıp mevcut
     * (varsa) kaydedilmiş tercihe göre varsayılan rıza durumunu bildirir.
     */
    public function render_consent_mode_bootstrap() {
        $ga4_id = trim((string) get_option('kvkk_plugin_ga4_measurement_id', ''));
        if ('' === $ga4_id) {
            return;
        }

        $saved = $this->get_saved_categories_from_cookie();
        $granted_analytics = !empty($saved['analytics']);
        $granted_marketing = !empty($saved['marketing']);

        $consent_map = [
            'analytics_storage' => $granted_analytics ? 'granted' : 'denied',
            'ad_storage' => $granted_marketing ? 'granted' : 'denied',
            'ad_user_data' => $granted_marketing ? 'granted' : 'denied',
            'ad_personalization' => $granted_marketing ? 'granted' : 'denied',
        ];
        ?>
        <script>
            window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}
            gtag('consent', 'default', <?php echo wp_json_encode($consent_map); ?>);
        </script>
        <?php
    }

    /**
     * Hazır (opsiyonel) bir GA4 entegrasyonu: ayarlara ölçüm kimliği girilirse,
     * rıza olmadan çalışmayan, "analytics" kategorisine bağlı bir gtag.js
     * parçası basar. Bu hem gerçek bir kullanım örneği hem de tek satırlık
     * kurulum isteyen sitelerin (rakiplerin sunduğu gibi) ihtiyacı için.
     */
    public function render_ga4_snippet() {
        $id = trim((string) get_option('kvkk_plugin_ga4_measurement_id', ''));
        if ('' === $id) {
            return;
        }
        ?>
        <?php // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript -- deliberately NOT a real, browser-executable <script src> tag: type="text/plain" + data-kvkk-src (not src=) makes it inert until assets/kvkk-plugin.js activates it post-consent; wp_enqueue_script() would load it unconditionally and defeat the whole point of gating it. ?>
        <script type="text/plain" data-kvkk-category="analytics" data-kvkk-src="<?php echo esc_url('https://www.googletagmanager.com/gtag/js?id=' . rawurlencode($id)); ?>"></script>
        <script type="text/plain" data-kvkk-category="analytics">
            window.dataLayer = window.dataLayer || [];
            function gtag(){dataLayer.push(arguments);}
            gtag('js', new Date());
            gtag('config', '<?php echo esc_js($id); ?>');
        </script>
        <?php
    }

    /**
     * KVKK'ya özgü ilgili kişi başvuru formu. WordPress'in kendi Export/Erase
     * aracından farkı: kimlik doğrulama notu alanı ve 30 günlük yasal yanıt
     * süresi takibi (bkz. class-kvkk-data-requests.php).
     */
    public function shortcode_veri_talep_formu() {
        wp_enqueue_script('sem-grup-kvkk-uyumluluk-script');
        $settings = $this->get_settings();

        ob_start();
        ?>
        <form class="kvkk-request-form" id="kvkk-request-form">
            <p>
                <label for="kvkk-request-name"><?php echo esc_html($settings['req_name']); ?></label><br />
                <input type="text" id="kvkk-request-name" name="name" required class="regular-text" />
            </p>
            <p>
                <label for="kvkk-request-email"><?php echo esc_html($settings['req_email']); ?></label><br />
                <input type="email" id="kvkk-request-email" name="email" required class="regular-text" />
            </p>
            <p>
                <label for="kvkk-request-type"><?php echo esc_html($settings['req_type']); ?></label><br />
                <select id="kvkk-request-type" name="request_type" required>
                    <?php foreach (KVKK_Data_Requests::get_request_types() as $type_key => $type_label) : ?>
                        <option value="<?php echo esc_attr($type_key); ?>"><?php echo esc_html(!empty($settings['req_type_' . $type_key]) ? $settings['req_type_' . $type_key] : $type_label); ?></option>
                    <?php endforeach; ?>
                </select>
            </p>
            <p>
                <label for="kvkk-request-identity"><?php echo esc_html($settings['req_identity']); ?></label><br />
                <input type="text" id="kvkk-request-identity" name="identity_note" class="regular-text" />
                <span class="description"><?php echo esc_html($settings['req_identity_help']); ?></span>
            </p>
            <p>
                <label for="kvkk-request-description"><?php echo esc_html($settings['req_details']); ?></label><br />
                <textarea id="kvkk-request-description" name="description" rows="4" class="large-text" required></textarea>
            </p>
            <p>
                <button type="submit"><?php echo esc_html($settings['req_submit']); ?></button>
            </p>
            <p class="kvkk-request-result" id="kvkk-request-result" hidden></p>
        </form>
        <?php
        return ob_get_clean();
    }

    public function ajax_submit_data_request() {
        check_ajax_referer('kvkk_log_consent', 'nonce');

        $name = isset($_POST['name']) ? sanitize_text_field(wp_unslash($_POST['name'])) : '';
        $email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';
        $identity_note = isset($_POST['identity_note']) ? sanitize_text_field(wp_unslash($_POST['identity_note'])) : '';
        $description = isset($_POST['description']) ? sanitize_textarea_field(wp_unslash($_POST['description'])) : '';
        $request_type = isset($_POST['request_type']) ? sanitize_key(wp_unslash($_POST['request_type'])) : 'other';

        if ('' === $name || !is_email($email) || '' === $description) {
            $settings = $this->get_settings();
            wp_send_json_error(['message' => $settings['req_error_fields']], 400);
        }

        $id = KVKK_Data_Requests::create(
            ['name' => $name, 'email' => $email, 'identity_note' => $identity_note, 'description' => $description],
            $request_type
        );

        if ($id > 0) {
            $types = KVKK_Data_Requests::get_request_types();
            $type_label = isset($types[$request_type]) ? $types[$request_type] : $request_type;
            $admin_email = get_option('admin_email');
            wp_mail(
                $admin_email,
                sprintf(
                    /* translators: %s: site name */
                    __('[%s] Yeni KVKK veri sahibi başvurusu', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                    get_bloginfo('name')
                ),
                sprintf(
                    /* translators: 1: request type, 2: name, 3: email, 4: admin URL */
                    __("Yeni bir KVKK veri sahibi başvurusu alındı. Yasal yanıt süresi 30 gündür.\n\nTür: %1\$s\nBaşvuran: %2\$s <%3\$s>\n\nİncelemek için: %4\$s", 'sem-grup-kvkk-uyumluluk-eklentisi'),
                    $type_label,
                    $name,
                    $email,
                    admin_url('admin.php?page=' . KVKK_Admin_Menu::PAGE_SLUG . '&tab=data-requests')
                )
            );
        }

        wp_send_json_success(['stored' => $id > 0]);
    }

    /**
     * GA4 açık ama yurt dışı aktarım metni hâlâ hiç düzenlenmemiş varsayılan
     * placeholder ise, eklentinin kendi ayarlar ekranında hatırlatır (KVKK
     * Md. 9). Sadece bu eklentinin sayfalarında gösterilir, site genelinde
     * rahatsız etmez.
     */
    public function maybe_show_cross_border_notice() {
        $screen = get_current_screen();
        if (!$screen || false === strpos((string) $screen->id, KVKK_Admin_Menu::PAGE_SLUG)) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab check (GET), no state change.
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'settings';
        if ('settings' !== $tab) {
            return; // sadece Ayarlar sekmesinde, ilgili alanın hemen üstünde göster
        }
        if (!current_user_can('manage_options')) {
            return;
        }

        $ga4_id = trim((string) get_option('kvkk_plugin_ga4_measurement_id', ''));
        if ('' === $ga4_id) {
            return;
        }

        $settings = $this->get_settings();
        $default = $this->get_default_settings($this->get_editing_language());
        if (($settings['yurtdisi_aktarim'] ?? '') !== ($default['yurtdisi_aktarim'] ?? '')) {
            return; // zaten düzenlenmiş
        }

        printf(
            '<div class="notice notice-warning"><p>%s</p></div>',
            esc_html__('Google Analytics açık — bu, verilerin yurt dışındaki sunuculara aktarılması demektir. Aşağıdaki "Yurt Dışına Veri Aktarımı Bildirimi" alanını kendi metninizle güncellemeyi unutmayın.', 'sem-grup-kvkk-uyumluluk-eklentisi')
        );
    }

    /** Her gece çalışan zamanlanmış görev: bkz. field_retention_months(). */
    public function run_retention_cleanup() {
        $months = (int) get_option('kvkk_plugin_retention_months', '24');
        KVKK_Consent_Log::purge_older_than($months);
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

    public function shortcode_yurtdisi_aktarim() {
        $settings = $this->get_settings();

        if (!empty($settings['yurtdisi_page_id'])) {
            $post = get_post((int) $settings['yurtdisi_page_id']);
            if ($post && $post->post_status === 'publish') {
                return apply_filters('the_content', $post->post_content); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress çekirdek filtresi (sayfa içeriğini biçimlendirir).
            }
        }

        return wpautop($settings['yurtdisi_aktarim']);
    }

    public function enqueue_assets() {
        wp_enqueue_style(
            'sem-grup-kvkk-uyumluluk-style',
            plugin_dir_url(__FILE__) . 'assets/kvkk-plugin.css',
            [],
            SEMGRUP_KVKK_VERSION
        );

        $color_css = $this->get_color_css();
        if ('' !== $color_css) {
            wp_add_inline_style('sem-grup-kvkk-uyumluluk-style', $color_css);
        }

        wp_enqueue_script(
            'sem-grup-kvkk-uyumluluk-script',
            plugin_dir_url(__FILE__) . 'assets/kvkk-plugin.js',
            [],
            SEMGRUP_KVKK_VERSION,
            true
        );

        $locked_categories = [];
        foreach (self::get_cookie_categories() as $cat_key => $cat) {
            if (!empty($cat['locked'])) {
                $locked_categories[] = $cat_key;
            }
        }

        $visitor_texts = $this->get_settings();
        wp_localize_script('sem-grup-kvkk-uyumluluk-script', 'KVKKPlugin', [
            'cookieName' => self::COOKIE_NAME,
            'expiresDays' => 365,
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('kvkk_log_consent'),
            'categories' => array_keys(self::get_cookie_categories()),
            'lockedCategories' => $locked_categories,
            'requestSuccessText' => $visitor_texts['req_success'],
            'requestErrorText' => $visitor_texts['req_error_generic'],
            'requestConnectionErrorText' => $visitor_texts['req_error_connection'],
        ]);
    }

    /**
     * Kaydedilmiş çerez tercihini cookie'den okur (kategori => bool). Hem
     * yeni (kategori bazlı JSON) hem eski (düz 'accepted'/'rejected' string,
     * Legal-3 öncesinden kalma) biçimi tanır. Hiç karar yoksa null döner.
     */
    private function get_saved_categories_from_cookie() {
        if (!isset($_COOKIE[self::COOKIE_NAME])) {
            return null;
        }
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sadece sabit değerlerle karşılaştırılıyor ya da json_decode edilip bilinen kategori anahtarları için truthy/falsy okunuyor; ham değer hiçbir yerde saklanmıyor/yazdırılmıyor.
        $raw = wp_unslash($_COOKIE[self::COOKIE_NAME]);

        if (in_array($raw, ['accepted', 'rejected'], true)) {
            $state = [];
            foreach (self::get_cookie_categories() as $cat_key => $cat) {
                $state[$cat_key] = !empty($cat['locked']) || 'accepted' === $raw;
            }
            return $state;
        }

        $decoded = json_decode((string) $raw, true);
        return (is_array($decoded) && isset($decoded['necessary'])) ? $decoded : null;
    }

    /**
     * Kaydedilmiş çerez tercihi karar verilmiş mi (banner'ı gizlemek için)?
     */
    private function cookie_decision_exists() {
        return null !== $this->get_saved_categories_from_cookie();
    }

    public function render_cookie_banner() {
        $settings = $this->get_settings();

        if (empty($settings['enable_cookie_banner'])) {
            return;
        }

        // Karar verildikten sonra banner gizlenir ama kalıcı bir "çerez
        // tercihleri" düğmesi kalır — KVKK Md. 11 rızanın verildiği kadar
        // kolay geri çekilebilmesini/değiştirilebilmesini ister; bunu
        // sağlayacak bir yol olmadan sadece banner'ı kapatmak yetmez.
        $decided = $this->cookie_decision_exists();
        $categories = self::get_cookie_categories();

        ?>
        <div class="kvkk-cookie-banner" id="kvkk-cookie-banner" <?php echo $decided ? 'hidden' : ''; ?>>
            <div class="kvkk-cookie-banner__content">
                <div class="kvkk-cookie-banner__simple" id="kvkk-cookie-simple">
                    <span class="kvkk-cookie-banner__text">
                        <?php echo esc_html($settings['cookie_banner_text']); ?>
                    </span>
                    <span class="kvkk-cookie-banner__actions">
                        <button type="button" class="kvkk-cookie-banner__link" id="kvkk-cookie-manage">
                            <?php echo esc_html($settings['btn_manage']); ?>
                        </button>
                        <button type="button" class="kvkk-cookie-banner__button kvkk-cookie-banner__button--reject" id="kvkk-cookie-reject">
                            <?php echo esc_html($settings['btn_reject']); ?>
                        </button>
                        <button type="button" class="kvkk-cookie-banner__button kvkk-cookie-banner__button--accept" id="kvkk-cookie-accept">
                            <?php echo esc_html($settings['btn_accept']); ?>
                        </button>
                    </span>
                </div>
                <div class="kvkk-cookie-banner__categories" id="kvkk-cookie-categories" hidden>
                    <?php foreach ($categories as $cat_key => $cat) : ?>
                        <label class="kvkk-cookie-category">
                            <input type="checkbox"
                                   class="kvkk-cookie-category__input"
                                   data-kvkk-cat="<?php echo esc_attr($cat_key); ?>"
                                <?php checked(!empty($cat['locked'])); ?>
                                <?php disabled(!empty($cat['locked'])); ?> />
                            <span>
                                <strong><?php echo esc_html(!empty($settings['cat_' . $cat_key . '_label']) ? $settings['cat_' . $cat_key . '_label'] : $cat['label']); ?></strong>
                                — <?php echo esc_html(!empty($settings['cat_' . $cat_key . '_desc']) ? $settings['cat_' . $cat_key . '_desc'] : $cat['description']); ?>
                            </span>
                        </label>
                    <?php endforeach; ?>
                    <span class="kvkk-cookie-banner__actions">
                        <button type="button" class="kvkk-cookie-banner__button kvkk-cookie-banner__button--accept" id="kvkk-cookie-save">
                            <?php echo esc_html($settings['btn_save']); ?>
                        </button>
                    </span>
                </div>
            </div>
        </div>
        <button type="button" class="kvkk-cookie-reopen" id="kvkk-cookie-reopen" <?php echo $decided ? '' : 'hidden'; ?>>
            <?php echo esc_html($settings['btn_reopen']); ?>
        </button>
        <?php
    }
}

new KVKK_Plugin();
KVKK_Privacy::init();
KVKK_Consent_Admin::init();
KVKK_Data_Requests_Admin::init();
KVKK_Cookie_Scanner_Admin::init();
KVKK_Admin_Menu::init();
KVKK_Embed_Blocker::init();
KVKK_CF7::init();
Semgrup_KVKK_Pro_Gecis::init();

register_activation_hook(__FILE__, ['KVKK_Consent_Log', 'install_table']);
register_activation_hook(__FILE__, ['KVKK_Data_Requests', 'install_table']);

register_activation_hook(__FILE__, function () {
    if (!wp_next_scheduled('kvkk_plugin_daily_cleanup')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'kvkk_plugin_daily_cleanup');
    }
    if (!wp_next_scheduled(KVKK_Cookie_Scanner::CRON_HOOK)) {
        wp_schedule_event(time() + 2 * HOUR_IN_SECONDS, 'daily', KVKK_Cookie_Scanner::CRON_HOOK);
    }
});

register_deactivation_hook(__FILE__, function () {
    $ts = wp_next_scheduled('kvkk_plugin_daily_cleanup');
    if ($ts) {
        wp_unschedule_event($ts, 'kvkk_plugin_daily_cleanup');
    }
    $ts2 = wp_next_scheduled(KVKK_Cookie_Scanner::CRON_HOOK);
    if ($ts2) {
        wp_unschedule_event($ts2, KVKK_Cookie_Scanner::CRON_HOOK);
    }
});

else :

    /*
     * KVKK_Plugin zaten tanımlı: büyük olasılıkla eski "KVKK Pro"
     * (kvkk-uyumluluk-pro) bu istekte etkin. Bu kopyadan hiçbir şey
     * yüklenmez; yalnızca yönetici bilgilendirilir.
     */
    add_action('admin_notices', function () {
        if (!current_user_can('activate_plugins')) {
            return;
        }
        echo '<div class="notice notice-warning"><p>' .
            esc_html__('Eski "KVKK Pro" eklentisi hâlâ etkin olduğu için SEM GRUP KVKK Uyumluluk Eklentisi yüklenmedi. Önce KVKK Pro\'yu devre dışı bırakın; ayarlarınız, rıza kayıtlarınız ve veri talepleriniz korunur.', 'sem-grup-kvkk-uyumluluk-eklentisi') .
            '</p></div>';
    });

endif;
