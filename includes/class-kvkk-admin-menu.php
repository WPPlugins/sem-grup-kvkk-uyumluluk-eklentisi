<?php
/**
 * Tek bir üst-seviye "KVKK" yönetim menüsü: dört ayrı Settings alt öğesi
 * yerine, tek sayfa + üstte sekmeler (Ayarlar / Rıza Kayıtları / Veri
 * Talepleri / Çerez Taraması). Her sekmenin içeriği ilgili sınıfın
 * `render_page()`/`render_settings_page()` metodundan gelir — bu sınıflar
 * artık kendi menü kaydını yapmıyor, sadece içerik üretiyor.
 *
 * @package sem-grup-kvkk-uyumluluk-eklentisi
 */

if (!defined('ABSPATH')) {
    exit;
}

class KVKK_Admin_Menu {
    const PAGE_SLUG = 'kvkk-eklentisi';

    /** (2.0.0) Eski sayfa adları: KVKK Pro 1.x (`kvkk-pro`) ve ücretsiz 1.0.x ayar sayfası. */
    const OLD_PRO_SLUG = 'kvkk-pro';
    const OLD_FREE_SLUG = 'sem-grup-kvkk-uyumluluk-eklentisi';

    public static function init() {
        add_action('admin_menu', [__CLASS__, 'register_menu']);
        add_filter('plugin_action_links_' . plugin_basename(SEMGRUP_KVKK_FILE), [__CLASS__, 'add_settings_link']);
        add_action('admin_enqueue_scripts', [__CLASS__, 'enqueue_assets']);
        // (2.0.0) Eski adresler (yer imleri, kılavuz, DYS destek bağlantıları) yeni sayfaya gider.
        add_action('admin_init', [__CLASS__, 'redirect_old_slugs']);
        // WordPress, kayıtsız sayfa için admin_init'ten ÖNCE 404/403 ile çıkar (menu.php); bu iki kanca yönlendirmeyi o ana taşır.
        add_action('wp_admin_page_not_found', [__CLASS__, 'redirect_old_slugs']); // WP 7.2+
        add_action('admin_page_access_denied', [__CLASS__, 'redirect_old_slugs']);
    }

    /**
     * (2.0.0) `admin.php?page=kvkk-pro&tab=…` (KVKK Pro 1.x) ve
     * `options-general.php?page=sem-grup-kvkk-uyumluluk-eklentisi` (ücretsiz
     * 1.0.x) isteklerini yeni sayfaya yönlendirir. `admin_init`, WordPress'in
     * sayfa erişim denetiminden (wp-admin/admin.php) önce çalıştığı için
     * "Bu sayfaya erişim izniniz yok" ekranı hiç görünmez. Kaldırılan
     * `lisans` sekmesi Ayarlar'a düşer.
     */
    public static function redirect_old_slugs() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- yalnız yönlendirme; durum değiştirmez.
        $page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : '';
        if (self::OLD_PRO_SLUG !== $page && self::OLD_FREE_SLUG !== $page) {
            return;
        }
        if (!current_user_can('manage_options')) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- yalnız yönlendirme; durum değiştirmez.
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'settings';
        if (!array_key_exists($tab, self::get_tabs())) {
            $tab = 'settings';
        }
        wp_safe_redirect(self::tab_url($tab));
        exit;
    }

    public static function enqueue_assets($hook) {
        if ('toplevel_page_' . self::PAGE_SLUG !== $hook) {
            return;
        }
        wp_enqueue_style(
            'sem-grup-kvkk-admin',
            plugin_dir_url(__DIR__) . 'assets/kvkk-admin.css',
            [],
            SEMGRUP_KVKK_VERSION
        );
        wp_enqueue_style('wp-color-picker');
        wp_enqueue_script(
            'sem-grup-kvkk-admin',
            plugin_dir_url(__DIR__) . 'assets/kvkk-admin.js',
            ['jquery', 'wp-color-picker'],
            SEMGRUP_KVKK_VERSION,
            true
        );
    }

    /** Eklentiler listesinde "Etkisizleştir"in yanına "Ayarlar" bağlantısı. */
    public static function add_settings_link($links) {
        array_unshift($links, '<a href="' . esc_url(self::tab_url('settings')) . '">' . esc_html__('Ayarlar', 'sem-grup-kvkk-uyumluluk-eklentisi') . '</a>');
        return $links;
    }

    public static function register_menu() {
        add_menu_page(
            __('KVKK', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            __('KVKK', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'manage_options',
            self::PAGE_SLUG,
            [__CLASS__, 'render_page'],
            'dashicons-privacy',
            80
        );
    }

    private static function get_tabs() {
        return [
            'settings' => __('Ayarlar', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'consent-log' => __('Rıza Kayıtları', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'data-requests' => __('Veri Talepleri', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'cookie-scan' => __('Çerez Taraması', 'sem-grup-kvkk-uyumluluk-eklentisi'),
        ];
    }

    public static function tab_url($tab) {
        return add_query_arg(['page' => self::PAGE_SLUG, 'tab' => $tab], admin_url('admin.php'));
    }

    public static function render_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        $tabs = self::get_tabs();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab navigation (GET), no state change.
        $current = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'settings';
        if (!isset($tabs[$current])) {
            $current = 'settings';
        }

        ?>
        <div class="wrap">
            <h1 style="display:flex;align-items:center;gap:10px;">
                <?php esc_html_e('KVKK', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
                <a href="#kvkk-changelog" class="kvkk-version" title="<?php esc_attr_e('Sürüm geçmişine git', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>"><?php echo esc_html(SEMGRUP_KVKK_VERSION); ?></a>
            </h1>

            <h2 class="nav-tab-wrapper" style="margin-bottom: 20px;">
                <?php foreach ($tabs as $tab_key => $tab_label) : ?>
                    <a href="<?php echo esc_url(self::tab_url($tab_key)); ?>" class="nav-tab <?php echo $current === $tab_key ? 'nav-tab-active' : ''; ?>">
                        <?php echo esc_html($tab_label); ?>
                    </a>
                <?php endforeach; ?>
            </h2>

            <?php
            switch ($current) {
                case 'consent-log':
                    KVKK_Consent_Admin::render_page();
                    break;
                case 'data-requests':
                    KVKK_Data_Requests_Admin::render_page();
                    break;
                case 'cookie-scan':
                    KVKK_Cookie_Scanner_Admin::render_page();
                    break;
                case 'settings':
                default:
                    /**
                     * KVKK_Plugin::render_settings_page() burayı dinler (bkz.
                     * kvkk-plugin.php constructor) — bu sınıf o sınıfın bir
                     * örneğine doğrudan erişemediği için action hook üzerinden
                     * çağrılır.
                     */
                    do_action('kvkk_render_settings_tab');
                    break;
            }

            self::render_changelog();
            ?>
        </div>
        <?php
    }

    /**
     * Sayfanın dibinde "Sürüm geçmişi": CHANGELOG.md'den okunur (elle tekrar
     * yazılmaz). En güncel sürüm açık, eskiler katlı. Markdown'ın yalnız
     * kullandığımız küçük bir kısmı (### başlık, - madde, **kalın**, `kod`)
     * çevrilir; metin önce kaçışlanır, sonra yalnız bu etiketler eklenir.
     */
    private static function render_changelog() {
        $file = dirname(__DIR__) . '/CHANGELOG.md';
        if (!is_readable($file)) {
            return;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- eklentinin kendi yerel dosyası.
        $markdown = (string) file_get_contents($file);
        $sections = self::parse_changelog($markdown);
        if (!$sections) {
            return;
        }
        echo '<div class="kvkk-card kvkk-changelog" id="kvkk-changelog">';
        echo '<h2>' . esc_html__('Sürüm geçmişi', 'sem-grup-kvkk-uyumluluk-eklentisi') . '</h2>';
        foreach ($sections as $i => $section) {
            echo '<details class="kvkk-changelog__version"' . (0 === $i ? ' open' : '') . '>';
            echo '<summary>' . esc_html($section['title']) . '</summary>';
            echo wp_kses($section['html'], [
                'p' => [],
                'ul' => [],
                'li' => [],
                'strong' => [],
                'code' => [],
            ]);
            echo '</details>';
        }
        echo '</div>';
    }

    /** CHANGELOG.md → [['title' => '1.3.1', 'html' => '…'], …] (yeniden eskiye). */
    public static function parse_changelog($markdown) {
        $sections = [];
        $current = null;
        $in_list = false;
        $close_list = function () use (&$current, &$in_list) {
            if ($in_list) {
                $current['html'] .= '</ul>';
                $in_list = false;
            }
        };
        foreach (preg_split('/\r\n|\r|\n/', $markdown) as $line) {
            if (preg_match('/^###\s+(.+)$/', $line, $m)) {
                if ($current) {
                    $close_list();
                    $sections[] = $current;
                }
                $current = ['title' => trim($m[1]), 'html' => ''];
                continue;
            }
            if (!$current || '' === trim($line) || preg_match('/^#{1,2}\s/', $line)) {
                if ($current && '' === trim($line)) {
                    $close_list();
                }
                continue;
            }
            if (preg_match('/^\s*[-*]\s+(.+)$/', $line, $m)) {
                if (!$in_list) {
                    $current['html'] .= '<ul>';
                    $in_list = true;
                }
                $current['html'] .= '<li>' . self::inline_markdown($m[1]) . '</li>';
            } else {
                $close_list();
                $current['html'] .= '<p>' . self::inline_markdown(trim($line)) . '</p>';
            }
        }
        if ($current) {
            $close_list();
            $sections[] = $current;
        }
        return $sections;
    }

    private static function inline_markdown($text) {
        $html = esc_html($text);
        $html = preg_replace('/`([^`]+)`/', '<code>$1</code>', $html);
        $html = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $html);
        return $html;
    }
}
