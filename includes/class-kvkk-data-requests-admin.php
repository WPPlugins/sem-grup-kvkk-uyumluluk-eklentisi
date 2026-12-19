<?php
/**
 * Yönetim ekranı: KVKK veri sahibi başvuruları (Ayarlar → KVKK Veri Talepleri).
 *
 * Her satır 30 günlük yasal yanıt süresini (KVKK_Data_Requests::SLA_DAYS)
 * gösterir; süresi geçmiş ama hâlâ "pending"/"in_progress" olan başvurular
 * görsel olarak vurgulanır.
 *
 * @package sem-grup-kvkk-uyumluluk-eklentisi
 */

if (!defined('ABSPATH')) {
    exit;
}

class KVKK_Data_Requests_Admin {
    const PER_PAGE = 20;

    public static function init() {
        add_action('admin_post_kvkk_update_request_status', [__CLASS__, 'handle_status_update']);
    }

    public static function handle_status_update() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Yetkiniz yok.', 'sem-grup-kvkk-uyumluluk-eklentisi'));
        }
        check_admin_referer('kvkk_update_request_status');

        $id = isset($_POST['request_id']) ? (int) $_POST['request_id'] : 0;
        $status = isset($_POST['status']) ? sanitize_key(wp_unslash($_POST['status'])) : '';
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized inside KVKK_Data_Requests::update_status() via wp_kses_post().
        $notes = isset($_POST['admin_notes']) ? wp_unslash($_POST['admin_notes']) : null;

        if ($id > 0 && $status) {
            KVKK_Data_Requests::update_status($id, $status, $notes);
        }

        wp_safe_redirect(add_query_arg(['page' => KVKK_Admin_Menu::PAGE_SLUG, 'tab' => 'data-requests', 'updated' => '1'], admin_url('admin.php')));
        exit;
    }

    public static function render_page() {
        if (!current_user_can('manage_options')) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only status filter (GET), no state change.
        $status_filter = isset($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only pagination (GET), no state change.
        $paged = isset($_GET['paged']) ? max(1, (int) $_GET['paged']) : 1;
        $offset = ($paged - 1) * self::PER_PAGE;

        $statuses = KVKK_Data_Requests::get_statuses();
        $types = KVKK_Data_Requests::get_request_types();

        $rows = KVKK_Data_Requests::find(self::PER_PAGE, $offset, $status_filter);
        $total = KVKK_Data_Requests::count($status_filter);
        $total_pages = (int) ceil($total / self::PER_PAGE);

        ?>
            <p class="description">
                <?php esc_html_e('KVKK Kurulu tebliği gereği, geçerli bir başvuruya en geç 30 gün içinde yanıt verilmelidir. "Son Tarih" sütunu bunu takip eder.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>
            </p>

            <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- presence-only flag to show a success banner, no state change. ?>
            <?php if (isset($_GET['updated'])) : ?>
                <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Güncellendi.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></p></div>
            <?php endif; ?>

            <ul class="subsubsub">
                <li><a href="<?php echo esc_url(remove_query_arg(['status', 'paged'])); ?>" <?php echo '' === $status_filter ? 'class="current"' : ''; ?>><?php esc_html_e('Tümü', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></a> |</li>
                <?php $i = 0; foreach ($statuses as $s_key => $s_label) : $i++; ?>
                    <li>
                        <a href="<?php echo esc_url(add_query_arg(['status' => $s_key], remove_query_arg('paged'))); ?>" <?php echo $status_filter === $s_key ? 'class="current"' : ''; ?>>
                            <?php echo esc_html($s_label); ?>
                        </a><?php echo $i < count($statuses) ? ' |' : ''; ?>
                    </li>
                <?php endforeach; ?>
            </ul>

            <table class="widefat striped" style="clear: both;">
                <thead>
                    <tr>
                        <th><?php esc_html_e('Başvuru Tarihi', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></th>
                        <th><?php esc_html_e('Tür', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></th>
                        <th><?php esc_html_e('Ad / E-posta', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></th>
                        <th><?php esc_html_e('Açıklama', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></th>
                        <th><?php esc_html_e('Son Tarih', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></th>
                        <th><?php esc_html_e('Durum / Not', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)) : ?>
                        <tr><td colspan="6"><?php esc_html_e('Kayıt bulunamadı.', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></td></tr>
                    <?php else : ?>
                        <?php foreach ($rows as $row) : ?>
                            <?php
                            $payload = KVKK_Data_Requests::decrypt($row->data_encrypted);
                            $overdue = in_array($row->status, ['pending', 'in_progress'], true)
                                && strtotime($row->due_at) < time();
                            ?>
                            <tr>
                                <td><?php echo esc_html($row->created_at); ?></td>
                                <td><?php echo esc_html(isset($types[$row->request_type]) ? $types[$row->request_type] : $row->request_type); ?></td>
                                <td>
                                    <?php echo esc_html($payload['name'] ?? ''); ?><br />
                                    <?php echo esc_html($payload['email'] ?? ''); ?>
                                    <?php if (!empty($payload['identity_note'])) : ?>
                                        <br /><small><?php echo esc_html($payload['identity_note']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_html($payload['description'] ?? ''); ?></td>
                                <td<?php echo $overdue ? ' style="color:#b32d2e;font-weight:600;"' : ''; ?>>
                                    <?php echo esc_html($row->due_at); ?>
                                    <?php if ($overdue) : ?><br /><?php esc_html_e('Süresi geçti', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?><?php endif; ?>
                                </td>
                                <td>
                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                        <?php wp_nonce_field('kvkk_update_request_status'); ?>
                                        <input type="hidden" name="action" value="kvkk_update_request_status" />
                                        <input type="hidden" name="request_id" value="<?php echo esc_attr($row->id); ?>" />
                                        <select name="status">
                                            <?php foreach ($statuses as $s_key => $s_label) : ?>
                                                <option value="<?php echo esc_attr($s_key); ?>" <?php selected($row->status, $s_key); ?>><?php echo esc_html($s_label); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <br />
                                        <textarea name="admin_notes" rows="2" style="width:100%;margin-top:4px;" placeholder="<?php esc_attr_e('Yönetici notu (görünür değil, sadece dahili)', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?>"><?php echo esc_textarea($row->admin_notes); ?></textarea>
                                        <button type="submit" class="button button-small" style="margin-top:4px;"><?php esc_html_e('Kaydet', 'sem-grup-kvkk-uyumluluk-eklentisi'); ?></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>

            <?php if ($total_pages > 1) : ?>
                <div class="tablenav"><div class="tablenav-pages">
                    <?php echo wp_kses_post(paginate_links(['base' => add_query_arg('paged', '%#%'), 'format' => '', 'current' => $paged, 'total' => $total_pages])); ?>
                </div></div>
            <?php endif; ?>
        <?php
    }
}
