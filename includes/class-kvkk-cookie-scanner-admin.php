<?php
/**
 * Yönetim ekranı: Otomatik Çerez Taraması (Ayarlar → KVKK Çerez Taraması).
 *
 * @package sem-grup-kvkk-uyumluluk-eklentisi
 */

if (!defined('ABSPATH')) {
    exit;
}

class KVKK_Cookie_Scanner_Admin {
    public static function init() {
        add_action(KVKK_Cookie_Scanner::CRON_HOOK, ['KVKK_Cookie_Scanner', 'scan']);
    }

    private static function category_label($category) {
        $labels = [
            'necessary' => __('Zorunlu', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'analytics' => __('Analitik', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'marketing' => __('Pazarlama', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'external' => __('Harita ve harici içerik', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'unknown' => __('Belirsiz — elle kontrol edin', 'sem-grup-kvkk-uyumluluk-eklentisi'),
        ];
        return $labels[$category] ?? $category;
    }

    public static function render_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        if (isset($_POST['kvkk_scan_now']) && check_admin_referer('kvkk_cookie_scan_now')) {
            KVKK_Cookie_Scanner::scan();
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Tarama tamamlandı.', 'sem-grup-kvkk-uyumluluk-eklentisi') . '</p></div>';
        }

        $detected = KVKK_Cookie_Scanner::get_detected();
        $last_scan = KVKK_Cookie_Scanner::get_last_scan_time();

        ?>
            <p class="description">
                <?php esc_html_e('Bu araç, sitenizin anasayfasını ve birkaç sayfasını ziyaret ederek kullanılan çerezleri ve bilinen üçüncü taraf servisleri (Google Analytics, Meta Pixel vb.) tespit etmeye çalışır. Sonuçlar en iyi çaba (best-effort) niteliğindedir — özellikle "Belirsiz" olarak işaretlenenleri ve JavaScript ile sonradan eklenen entegrasyonları elle gözden geçirip çerez politikanıza yansıtın.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
            </p>

            <form method="post">
                <?php wp_nonce_field('kvkk_cookie_scan_now'); ?>
                <p>
                    <button type="submit" name="kvkk_scan_now" value="1" class="button button-primary"><?php esc_html_e('Şimdi Tara', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></button>
                    <?php if ($last_scan) : ?>
                        <span class="description" style="margin-left:8px;">
                            <?php
                            printf(
                                /* translators: %s: relative time, e.g. "2 hours ago" */
                                esc_html__('Son tarama: %s önce (ayrıca her gece otomatik çalışır)', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                                esc_html(human_time_diff($last_scan))
                            );
                            ?>
                        </span>
                    <?php endif; ?>
                </p>
            </form>

            <table class="widefat striped">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Ad', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></th>
                        <th><?php esc_html_e('Tür', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></th>
                        <th><?php esc_html_e('Önerilen Kategori', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></th>
                        <th><?php esc_html_e('Süre', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></th>
                        <th><?php esc_html_e('Son Görülme', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($detected)) : ?>
                        <tr><td colspan="5"><?php esc_html_e('Henüz tarama yapılmadı ya da hiçbir çerez/servis tespit edilmedi. "Şimdi Tara" ile deneyin.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></td></tr>
                    <?php else : ?>
                        <?php foreach ($detected as $item) : ?>
                            <tr>
                                <td><code><?php echo esc_html($item['name']); ?></code></td>
                                <td><?php echo esc_html('cookie' === $item['type'] ? __('Çerez', 'sem-grup-kvkk-uyumluluk-eklentisi') : __('Servis (JS ile yüklenir)', 'sem-grup-kvkk-uyumluluk-eklentisi')); ?></td>
                                <td><?php echo esc_html(self::category_label($item['category'])); ?></td>
                                <td><?php echo esc_html($item['duration'] ?: '—'); ?></td>
                                <td><?php echo esc_html(human_time_diff((int) $item['last_seen']) . ' ' . __('önce', 'sem-grup-kvkk-uyumluluk-eklentisi')); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        <?php
    }
}
