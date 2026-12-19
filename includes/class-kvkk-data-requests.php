<?php
/**
 * KVKK'ya özgü "ilgili kişi başvurusu" (veri sahibi talebi) akışı.
 *
 * Bu, WordPress'in kendi Araçlar → Kişisel Veriyi Dışa Aktar/Sil aracından
 * (class-kvkk-privacy.php, sadece bu eklentinin rıza günlüğünü kapsar) FARKLI
 * bir şey: KVKK Kurulu'nun "Veri Sorumlusuna Başvuru Usul ve Esasları
 * Hakkında Tebliğ"i, başvuranın kimliğinin doğrulanmasını ve başvurunun
 * en geç 30 gün içinde yanıtlanmasını şart koşar. WP çekirdeğinin aracı bu
 * süreci hiç bilmez — bu sınıf, kimlik bilgisi + talep türü + açıklama
 * toplayan bir ön yüz formu ve 30 günlük süreyi takip eden bir yönetim
 * ekranı sağlar.
 *
 * @package sem-grup-kvkk-uyumluluk-eklentisi
 */

if (!defined('ABSPATH')) {
    exit;
}

class KVKK_Data_Requests {
    const TABLE = 'kvkk_data_requests';
    const DB_VERSION = '1';
    const DB_VERSION_OPTION = 'kvkk_plugin_requests_db_version';
    const SLA_DAYS = 30;

    public static function table_name() {
        global $wpdb;
        return $wpdb->prefix . self::TABLE;
    }

    public static function install_table() {
        global $wpdb;
        $table = self::table_name();
        $charset_collate = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $sql = "CREATE TABLE {$table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            created_at DATETIME NOT NULL,
            due_at DATETIME NOT NULL,
            resolved_at DATETIME NULL,
            request_type VARCHAR(32) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            email_hash CHAR(64) NOT NULL,
            data_encrypted LONGTEXT NOT NULL,
            admin_notes LONGTEXT NULL,
            ip_hash CHAR(64) NOT NULL,
            PRIMARY KEY  (id),
            KEY created_at (created_at),
            KEY status (status),
            KEY email_hash (email_hash)
        ) {$charset_collate};";

        dbDelta($sql);
    }

    public static function maybe_upgrade() {
        if (get_option(self::DB_VERSION_OPTION) === self::DB_VERSION) {
            return;
        }
        self::install_table();
        update_option(self::DB_VERSION_OPTION, self::DB_VERSION);
    }

    public static function get_request_types() {
        return apply_filters('kvkk_plugin_request_types', [
            'access' => __('Access — I want to know what personal data you hold about me', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'correction' => __('Correction — my data is inaccurate or incomplete', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'erasure' => __('Erasure — I want my personal data deleted', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'objection' => __('Objection — I object to a specific processing activity', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'other' => __('Other', 'sem-grup-kvkk-uyumluluk-eklentisi'),
        ]);
    }

    public static function get_statuses() {
        return apply_filters('kvkk_plugin_request_statuses', [
            'pending' => __('Pending', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'in_progress' => __('In progress', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'completed' => __('Completed', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'rejected' => __('Rejected', 'sem-grup-kvkk-uyumluluk-eklentisi'),
        ]);
    }

    private static function crypto_key() {
        $salted = AUTH_KEY . SECURE_AUTH_KEY . LOGGED_IN_KEY . NONCE_KEY;
        return hash('sha256', $salted, true);
    }

    public static function encrypt($payload) {
        $json = wp_json_encode($payload);
        if (!$json) {
            return '';
        }
        $key = self::crypto_key();
        $iv = random_bytes(16);
        $cipher = openssl_encrypt($json, 'AES-256-CBC', $key, OPENSSL_RAW_DATA, $iv);
        if (false === $cipher) {
            return '';
        }
        return base64_encode($iv . $cipher);
    }

    public static function decrypt($encoded) {
        $raw = base64_decode((string) $encoded, true);
        if (false === $raw || strlen($raw) <= 16) {
            return null;
        }
        $iv = substr($raw, 0, 16);
        $cipher = substr($raw, 16);
        $json = openssl_decrypt($cipher, 'AES-256-CBC', self::crypto_key(), OPENSSL_RAW_DATA, $iv);
        if (false === $json) {
            return null;
        }
        $data = json_decode($json, true);
        return is_array($data) ? $data : null;
    }

    private static function anonymize_ip($ip) {
        if (empty($ip)) {
            return '';
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $ip);
            if (count($parts) === 4) {
                $parts[3] = '0';
                return implode('.', $parts);
            }
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            $segments = array_pad(explode(':', $ip), 8, '0000');
            for ($i = 4; $i < 8; $i++) {
                $segments[$i] = '0000';
            }
            return implode(':', $segments);
        }
        return '';
    }

    /**
     * Yeni bir başvuru kaydeder ve id'sini döndürür (başarısızsa 0).
     *
     * @param array $data ['name'=>, 'email'=>, 'identity_note'=>, 'description'=>]
     * @param string $request_type get_request_types() anahtarlarından biri.
     */
    public static function create($data, $request_type) {
        $types = self::get_request_types();
        if (!isset($types[$request_type])) {
            $request_type = 'other';
        }

        $email = isset($data['email']) ? sanitize_email($data['email']) : '';
        $email_hash = $email ? hash('sha256', strtolower(trim($email))) : '';

        $ip_raw = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        $ip_hash = self::anonymize_ip($ip_raw) ? hash('sha256', self::anonymize_ip($ip_raw)) : '';

        $now = current_time('mysql', true);
        $due = gmdate('Y-m-d H:i:s', strtotime($now . ' +' . self::SLA_DAYS . ' days'));

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, values escaped via $wpdb->insert()'s own format array.
        $wpdb->insert(
            self::table_name(),
            [
                'created_at' => $now,
                'due_at' => $due,
                'request_type' => $request_type,
                'status' => 'pending',
                'email_hash' => $email_hash,
                'data_encrypted' => self::encrypt($data),
                'ip_hash' => $ip_hash,
            ],
            ['%s', '%s', '%s', '%s', '%s', '%s', '%s']
        );

        return (int) $wpdb->insert_id;
    }

    public static function find($limit = 50, $offset = 0, $status = '') {
        global $wpdb;
        $table = self::table_name();
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- {$table} is self::table_name() ($wpdb->prefix + fixed string), not user input; every value below is bound via $wpdb->prepare() placeholders.
        if ('' !== $status) {
            return $wpdb->get_results($wpdb->prepare(
                "SELECT * FROM {$table} WHERE status = %s ORDER BY created_at DESC LIMIT %d OFFSET %d",
                $status,
                (int) $limit,
                (int) $offset
            ));
        }
        return $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table} ORDER BY created_at DESC LIMIT %d OFFSET %d",
            (int) $limit,
            (int) $offset
        ));
    }

    public static function count($status = '') {
        global $wpdb;
        $table = self::table_name();
        if ('' !== $status) {
            return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE status = %s", $status));
        }
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
        // phpcs:enable
    }

    public static function get($id) {
        global $wpdb;
        $table = self::table_name();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- {$table} is self::table_name(), not user input; %d is bound via prepare().
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", (int) $id));
    }

    public static function update_status($id, $status, $admin_notes = null) {
        $statuses = self::get_statuses();
        if (!isset($statuses[$status])) {
            return false;
        }

        $fields = ['status' => $status];
        $formats = ['%s'];

        if (in_array($status, ['completed', 'rejected'], true)) {
            $fields['resolved_at'] = current_time('mysql', true);
            $formats[] = '%s';
        }

        if (null !== $admin_notes) {
            $fields['admin_notes'] = wp_kses_post($admin_notes);
            $formats[] = '%s';
        }

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; values escaped via $wpdb->update()'s own format arrays.
        return false !== $wpdb->update(self::table_name(), $fields, ['id' => (int) $id], $formats, ['%d']);
    }
}
