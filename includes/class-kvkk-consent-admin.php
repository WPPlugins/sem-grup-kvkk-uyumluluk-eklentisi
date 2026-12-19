<?php
/**
 * Yönetim ekranı: rıza günlüğünü görüntüleme (Ayarlar → KVKK Rıza Kayıtları).
 *
 * Sadece görüntüleme — kayıt silme/düzenleme arayüzü kasıtlı olarak yok,
 * çünkü günlük "rıza verildi" iddiasının kanıtıdır; elle müdahale edilebilir
 * olması bu kanıt değerini zayıflatır. Bir kişi verisinin silinmesini
 * isterse bunun tek yolu Araçlar → Kişisel Veriyi Sil akışıdır (bkz.
 * class-kvkk-privacy.php), o da satırı yok etmez, sadece kimliğini koparır.
 *
 * @package sem-grup-kvkk-uyumluluk-eklentisi
 */

if (!defined('ABSPATH')) {
    exit;
}

class KVKK_Consent_Admin {
    const PER_PAGE = 20;

    public static function init() {
        add_action('admin_init', [__CLASS__, 'maybe_render_print_view']);
    }

    /**
     * "Yazdır" bağlantısı wp-admin şablonunu tamamen atlayıp sade, tek bir
     * kayıt için yazdırmaya/PDF olarak kaydetmeye uygun bir sayfa üretir —
     * ek bir PDF kütüphanesi gerektirmeden, tarayıcının kendi "Yazdır → PDF
     * olarak kaydet" özelliğiyle. admin_init'te (wp-admin başlığı basılmadan
     * önce) yakalanmalı, aksi halde etrafına wp-admin çerçevesi eklenir.
     */
    public static function maybe_render_print_view() {
        if (!isset($_GET['page'], $_GET['print_id']) || KVKK_Admin_Menu::PAGE_SLUG !== $_GET['page']) {
            return;
        }
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Yetkiniz yok.', 'sem-grup-kvkk-uyumluluk-eklentisi'));
        }
        $id = (int) $_GET['print_id'];
        check_admin_referer('kvkk_print_consent_' . $id);
        self::render_print_view($id);
        exit;
    }

    private static function render_print_view($id) {
        global $wpdb;
        $table = KVKK_Consent_Log::table_name();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- {$table} is KVKK_Consent_Log::table_name(), not user input; %d is bound via prepare().
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", $id));
        if (!$row) {
            wp_die(esc_html__('Kayıt bulunamadı.', 'sem-grup-kvkk-uyumluluk-eklentisi'));
        }

        $user_label = __('Anonim (kimlik bağlantısı kaldırılmış)', 'sem-grup-kvkk-uyumluluk-eklentisi');
        if (!empty($row->user_id)) {
            $u = get_userdata((int) $row->user_id);
            $user_label = $u ? sprintf('%s (#%d, %s)', $u->user_login, $u->ID, $u->user_email) : sprintf('#%d (%s)', $row->user_id, __('silinmiş kullanıcı', 'sem-grup-kvkk-uyumluluk-eklentisi'));
        }
        $payload = KVKK_Consent_Log::decrypt($row->data_encrypted);

        ?><!DOCTYPE html>
        <html <?php language_attributes(); ?>>
        <head>
        <meta charset="<?php bloginfo('charset'); ?>" />
        <title><?php esc_html_e('KVKK Rıza Kanıtı', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?> #<?php echo (int) $row->id; ?></title>
        <style>
            body { font-family: -apple-system, Segoe UI, sans-serif; max-width: 700px; margin: 40px auto; color: #1d2327; }
            h1 { font-size: 20px; }
            table { width: 100%; border-collapse: collapse; margin-top: 16px; }
            th, td { text-align: left; padding: 8px; border-bottom: 1px solid #ddd; vertical-align: top; }
            th { width: 220px; color: #555; }
            pre { white-space: pre-wrap; word-break: break-word; background: #f6f7f7; padding: 10px; }
            .kvkk-print-only-note { margin-top: 24px; font-size: 12px; color: #666; }
            @media print { .no-print { display: none; } }
        </style>
        </head>
        <body>
            <h1><?php echo esc_html(get_bloginfo('name')); ?> — <?php esc_html_e('KVKK Rıza Kanıtı', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></h1>
            <p class="no-print"><button onclick="window.print()"><?php esc_html_e('Yazdır / PDF olarak kaydet', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></button></p>
            <table>
                <tr><th><?php esc_html_e('Kayıt No', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></th><td>#<?php echo (int) $row->id; ?></td></tr>
                <tr><th><?php esc_html_e('Tarih (UTC)', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></th><td><?php echo esc_html($row->created_at); ?></td></tr>
                <tr><th><?php esc_html_e('Kullanıcı', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></th><td><?php echo esc_html($user_label); ?></td></tr>
                <tr><th><?php esc_html_e('Bağlam', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></th><td><?php echo esc_html($row->context); ?></td></tr>
                <tr><th><?php esc_html_e('Rıza Verilen Metin Sürümü', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></th><td><?php echo esc_html($row->text_version ?: '—'); ?></td></tr>
                <tr><th><?php esc_html_e('Kayıt İçeriği', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></th><td><pre><?php echo esc_html($payload ? wp_json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) : '—'); ?></pre></td></tr>
            </table>
            <p class="kvkk-print-only-note">
                <?php
                printf(
                    /* translators: %s: site URL */
                    esc_html__('Bu belge %s tarafından, şifrelenmiş rıza günlüğünden otomatik oluşturulmuştur.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                    esc_html(home_url('/'))
                );
                ?>
            </p>
        </body>
        </html>
        <?php
    }

    /**
     * Son 30 gün için basit bir özet: kaç kabul/red/özel seçim, günlere
     * dağılım. Sadece cookie_banner bağlamındaki kayıtları sayar (form
     * checkbox'ları bir "mode" taşımıyor). Ek bir grafik kütüphanesi
     * gerektirmeden, düz HTML/CSS çubuklarıyla gösterilir.
     */
    private static function build_report() {
        global $wpdb;
        $table = KVKK_Consent_Log::table_name();
        $since = gmdate('Y-m-d H:i:s', strtotime('-30 days'));
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- {$table} is KVKK_Consent_Log::table_name(), not user input; every value is bound via prepare().
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT data_encrypted, created_at FROM {$table} WHERE context = %s AND created_at >= %s",
            'cookie_banner',
            $since
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        $counts = ['accept_all' => 0, 'reject_all' => 0, 'custom' => 0, 'other' => 0];
        $by_day = [];
        foreach ($rows as $row) {
            $payload = KVKK_Consent_Log::decrypt($row->data_encrypted);
            $mode = isset($payload['mode']) && isset($counts[$payload['mode']]) ? $payload['mode'] : 'other';
            $counts[$mode]++;
            $day = substr($row->created_at, 0, 10);
            $by_day[$day] = ($by_day[$day] ?? 0) + 1;
        }
        ksort($by_day);

        return ['counts' => $counts, 'by_day' => $by_day, 'total' => count($rows)];
    }

    private static function render_report() {
        $report = self::build_report();
        $labels = [
            'accept_all' => __('Tümünü kabul etti', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'reject_all' => __('Tümünü reddetti', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'custom' => __('Kısmi (özel seçim)', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'other' => __('Diğer', 'sem-grup-kvkk-uyumluluk-eklentisi'),
        ];
        ?>
        <div class="postbox" style="padding: 12px 16px; margin: 1em 0;">
            <h2><?php esc_html_e('Son 30 Gün — Çerez Bandı Özeti', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></h2>
            <?php if (0 === $report['total']) : ?>
                <p><?php esc_html_e('Bu dönemde çerez bandı üzerinden verilmiş bir rıza kaydı yok.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></p>
            <?php else : ?>
                <p>
                    <?php
                    printf(
                        /* translators: %d: total count */
                        esc_html__('Toplam %d karar.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                        (int) $report['total']
                    );
                    ?>
                </p>
                <?php foreach ($report['counts'] as $mode => $count) : ?>
                    <?php if (0 === $count) continue; ?>
                    <?php $pct = round(($count / $report['total']) * 100); ?>
                    <div style="margin: 6px 0;">
                        <span style="display:inline-block;width:160px;"><?php echo esc_html($labels[$mode]); ?></span>
                        <span style="display:inline-block;width:<?php echo (int) max(2, $pct); ?>%;background:#2271b1;height:14px;vertical-align:middle;"></span>
                        <span style="margin-left:6px;"><?php echo (int) $count; ?> (<?php echo (int) $pct; ?>%)</span>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
        <?php
    }

    private static function resolve_search_user($search) {
        $search = trim((string) $search);
        if ('' === $search) {
            return null;
        }
        if (is_email($search)) {
            $user = get_user_by('email', $search);
            return $user ?: false;
        }
        $user = get_user_by('login', $search);
        return $user ?: false;
    }

    public static function render_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter/pagination (GET), no state change; same pattern as core's own list-table screens.
        $search = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination (GET), no state change.
        $paged = isset($_GET['paged']) ? max(1, (int) $_GET['paged']) : 1;
        $offset = ($paged - 1) * self::PER_PAGE;

        $user_filter = null;
        if ('' !== $search) {
            $user_filter = self::resolve_search_user($search);
        }

        if (false === $user_filter) {
            $rows = [];
            $total = 0;
        } elseif ($user_filter) {
            $rows = KVKK_Consent_Log::find_by_user($user_filter->ID, self::PER_PAGE, $offset);
            $total = KVKK_Consent_Log::count_by_user($user_filter->ID);
        } else {
            $rows = KVKK_Consent_Log::find_recent(self::PER_PAGE, $offset);
            $total = KVKK_Consent_Log::count_all();
        }

        $total_pages = (int) ceil($total / self::PER_PAGE);
        ?>
            <p class="description">
                <?php esc_html_e('Bu liste sadece görüntülenir; kayıtlar eklenip hiçbir zaman değiştirilmez ya da silinmez. Bir kişinin talebiyle kimlik bağlantısı kaldırılan kayıtlar "Anonim" olarak görünür.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
            </p>

            <?php self::render_report(); ?>

            <form method="get" style="margin: 1em 0;">
                <input type="hidden" name="page" value="<?php echo esc_attr(KVKK_Admin_Menu::PAGE_SLUG); ?>" />
                <input type="hidden" name="tab" value="consent-log" />
                <input type="search" name="s" value="<?php echo esc_attr($search); ?>"
                       placeholder="<?php esc_attr_e('E-posta veya kullanıcı adı ile ara', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>"
                       class="regular-text" />
                <?php submit_button(__('Ara', 'sem-grup-kvkk-uyumluluk-eklentisi'), 'secondary', '', false); ?>
                <?php if ('' !== $search) : ?>
                    <a href="<?php echo esc_url(remove_query_arg(['s', 'paged'])); ?>" class="button-link" style="margin-left: 8px;">
                        <?php esc_html_e('Filtreyi temizle', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
                    </a>
                <?php endif; ?>
            </form>

            <?php if (false === $user_filter) : ?>
                <div class="notice notice-warning inline">
                    <p><?php esc_html_e('Bu e-posta veya kullanıcı adıyla eşleşen bir kullanıcı bulunamadı.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></p>
                </div>
            <?php endif; ?>

            <table class="widefat striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Tarih (UTC)', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></th>
                        <th><?php esc_html_e('Kullanıcı', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></th>
                        <th><?php esc_html_e('Bağlam', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></th>
                        <th><?php esc_html_e('Metin Sürümü', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></th>
                        <th><?php esc_html_e('İçerik', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)) : ?>
                        <tr><td colspan="6"><?php esc_html_e('Kayıt bulunamadı.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></td></tr>
                    <?php else : ?>
                        <?php foreach ($rows as $row) : ?>
                            <?php
                            $user_label = __('Anonim', 'sem-grup-kvkk-uyumluluk-eklentisi');
                            if (!empty($row->user_id)) {
                                $u = get_userdata((int) $row->user_id);
                                $user_label = $u ? sprintf('%s (#%d)', $u->user_login, $u->ID) : sprintf('#%d (%s)', $row->user_id, __('silinmiş kullanıcı', 'sem-grup-kvkk-uyumluluk-eklentisi'));
                            }
                            $payload = KVKK_Consent_Log::decrypt($row->data_encrypted);
                            $print_url = wp_nonce_url(
                                add_query_arg(['page' => KVKK_Admin_Menu::PAGE_SLUG, 'print_id' => $row->id], admin_url('admin.php')),
                                'kvkk_print_consent_' . $row->id
                            );
                            ?>
                            <tr>
                                <td><?php echo esc_html($row->created_at); ?></td>
                                <td><?php echo esc_html($user_label); ?></td>
                                <td><?php echo esc_html($row->context); ?></td>
                                <td><?php echo esc_html($row->text_version ?: '—'); ?></td>
                                <td><code style="white-space: pre-wrap; word-break: break-word;"><?php echo esc_html($payload ? wp_json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : '—'); ?></code></td>
                                <td><a href="<?php echo esc_url($print_url); ?>" target="_blank" rel="noopener"><?php esc_html_e('Yazdır', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></a></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>

            <?php if ($total_pages > 1) : ?>
                <div class="tablenav">
                    <div class="tablenav-pages">
                        <?php
                        echo wp_kses_post(paginate_links([
                            'base' => add_query_arg('paged', '%#%'),
                            'format' => '',
                            'current' => $paged,
                            'total' => $total_pages,
                        ]));
                        ?>
                    </div>
                </div>
            <?php endif; ?>
        <?php
    }
}
