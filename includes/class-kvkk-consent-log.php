<?php
/**
 * Şifreli, ekleme-amaçlı (append-only) rıza günlüğü.
 *
 * Bir müşteri kurulumunda üretimde çalışan gdpr-suite-sem-grup eklentisiyle aynı
 * AES-256-CBC + tuzlanmış AUTH_KEY yaklaşımını kullanır (anahtar hiçbir yerde
 * ayrıca saklanmaz, WordPress'in kendi tuzlarından türetilir; wp-config.php
 * sızarsa günlük de çözülebilir hale gelir — bu, kabul edilen bir risktir,
 * çünkü aynı dosya zaten oturum çerezlerini de imzalar).
 *
 * @package sem-grup-kvkk-uyumluluk-eklentisi
 */

if (!defined('ABSPATH')) {
    exit;
}

class KVKK_Consent_Log {
    const TABLE = 'kvkk_consent_log';
    const DB_VERSION = '1';
    const DB_VERSION_OPTION = 'kvkk_plugin_consent_db_version';

    public static function table_name() {
        global $wpdb;
        return $wpdb->prefix . self::TABLE;
    }

    /**
     * Aktivasyon dışında da (ör. dosyaların üzerine yazılarak yapılan bir
     * güncellemede, eklenti yeniden aktive edilmeden) tablonun var/güncel
     * olduğundan emin olur. register_activation_hook zaten aktif olan bir
     * kurulumda tetiklenmediği için bu tamamlayıcı bir güvenlik ağıdır.
     */
    public static function maybe_upgrade() {
        if (get_option(self::DB_VERSION_OPTION) === self::DB_VERSION) {
            return;
        }
        self::install_table();
        update_option(self::DB_VERSION_OPTION, self::DB_VERSION);
    }

    /** Tabloyu oluşturur/günceller. Aktivasyonda ve gerekirse sürüm yükseltmede çağrılır. */
    public static function install_table() {
        global $wpdb;
        $table = self::table_name();
        $charset_collate = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $sql = "CREATE TABLE {$table} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            created_at DATETIME NOT NULL,
            user_id BIGINT(20) UNSIGNED NULL,
            email_hash CHAR(64) NULL,
            context VARCHAR(64) NOT NULL,
            text_version VARCHAR(64) NULL,
            ip_hash CHAR(64) NOT NULL,
            user_agent_hash CHAR(64) NOT NULL,
            data_encrypted LONGTEXT NOT NULL,
            PRIMARY KEY  (id),
            KEY created_at (created_at),
            KEY user_id (user_id),
            KEY email_hash (email_hash),
            KEY context (context)
        ) {$charset_collate};";

        dbDelta($sql);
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

    /** Sadece yönetim ekranında, kayıt sahibine kanıt sunmak için çözülür. */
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
            $segments = explode(':', $ip);
            $segments = array_pad($segments, 8, '0000');
            for ($i = 4; $i < 8; $i++) {
                $segments[$i] = '0000';
            }
            return implode(':', $segments);
        }

        return '';
    }

    /**
     * Bir rıza olayını günlüğe ekler. Sadece INSERT — hiçbir kayıt burada
     * güncellenmez veya silinmez (bkz. anonymize_* metotları: silme talebi
     * geldiğinde kaydı yok etmek yerine kimliği kaydından koparırız, çünkü
     * kaydın kendisi "rıza verildi" iddiasının kanıtıdır).
     *
     * @param string $context      Örn. 'cookie_banner', 'form_checkbox'.
     * @param array  $payload      Şifrelenip saklanacak, kişisel veri İÇERMEYEN
     *                             bağlam bilgisi (kategori listesi, checkbox
     *                             etiketi, sayfa URL'si vb.).
     * @param array  $args         'user_id' (int) ve/veya 'email' (string) ve
     *                             'text_version' (string) verilebilir. user_id
     *                             verilmezse mevcut oturumdan alınır.
     * @return int Eklenen satırın id'si, başarısızsa 0.
     */
    public static function log($context, array $payload, array $args = []) {
        $ip_raw = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        $ip_anon = self::anonymize_ip($ip_raw);
        $ip_hash = $ip_anon ? hash('sha256', $ip_anon) : '';

        $ua = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
        $ua_hash = $ua ? hash('sha256', $ua) : '';

        $user_id = isset($args['user_id']) ? (int) $args['user_id'] : 0;
        if (!$user_id && is_user_logged_in()) {
            $user_id = get_current_user_id();
        }

        $email = isset($args['email']) ? sanitize_email((string) $args['email']) : '';
        if (!$email && $user_id) {
            $user = get_userdata($user_id);
            $email = $user ? $user->user_email : '';
        }
        $email_hash = $email ? hash('sha256', strtolower(trim($email))) : '';

        $text_version = isset($args['text_version']) ? sanitize_text_field((string) $args['text_version']) : '';

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- custom table, no WP API for it; values below are all escaped via $wpdb->insert()'s own format array.
        $wpdb->insert(
            self::table_name(),
            [
                'created_at' => current_time('mysql', true),
                'user_id' => $user_id ?: null,
                'email_hash' => $email_hash ?: null,
                'context' => sanitize_key($context),
                'text_version' => $text_version,
                'ip_hash' => $ip_hash,
                'user_agent_hash' => $ua_hash,
                'data_encrypted' => self::encrypt($payload),
            ],
            ['%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s']
        );

        return (int) $wpdb->insert_id;
    }

    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    // Bu bölümdeki her sorgu $wpdb->prepare() ile hazırlanır; interpolasyona giren
    // tek değişken {$table} kullanıcı girdisi değil, self::table_name()'den ($wpdb->prefix
    // + sabit isim) gelir. Özel tablo olduğu için WP'nin nesne önbelleği kapsamı dışındadır
    // ve bir denetim/kanıt günlüğü için canlı sorgu zaten istenen davranıştır.

    public static function find_by_user($user_id, $limit = 200, $offset = 0) {
        global $wpdb;
        $table = self::table_name();
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE user_id = %d ORDER BY created_at DESC LIMIT %d OFFSET %d",
                (int) $user_id,
                (int) $limit,
                (int) $offset
            )
        );
    }

    public static function count_by_user($user_id) {
        global $wpdb;
        $table = self::table_name();
        return (int) $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE user_id = %d", (int) $user_id)
        );
    }

    public static function find_by_email($email, $limit = 200, $offset = 0) {
        $hash = hash('sha256', strtolower(trim((string) $email)));
        global $wpdb;
        $table = self::table_name();
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE email_hash = %s ORDER BY created_at DESC LIMIT %d OFFSET %d",
                $hash,
                (int) $limit,
                (int) $offset
            )
        );
    }

    public static function find_recent($limit = 50, $offset = 0) {
        global $wpdb;
        $table = self::table_name();
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} ORDER BY created_at DESC LIMIT %d OFFSET %d",
                (int) $limit,
                (int) $offset
            )
        );
    }

    public static function count_all() {
        global $wpdb;
        $table = self::table_name();
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
    }
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

    /**
     * Bir kişinin kayıtlarını "unutma" talebine karşılık kimliksizleştirir:
     * satırı silmez, sadece user_id/email_hash bağlarını koparır. Böylece
     * "şu tarihte, şu metin sürümüne rıza verildi" kanıtı kalıcı ve geriye
     * dönük ispatlanabilir kalır, ama kaydı artık o kişiyle eşleştirilemez.
     *
     * @return int Etkilenen satır sayısı.
     */
    public static function anonymize_by_user($user_id) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; values escaped via $wpdb->update()'s own format arrays.
        return (int) $wpdb->update(
            self::table_name(),
            ['user_id' => null, 'email_hash' => null],
            ['user_id' => (int) $user_id],
            ['%s', '%s'],
            ['%d']
        );
    }

    public static function anonymize_by_email($email) {
        $hash = hash('sha256', strtolower(trim((string) $email)));
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; values escaped via $wpdb->update()'s own format arrays.
        return (int) $wpdb->update(
            self::table_name(),
            ['user_id' => null, 'email_hash' => null],
            ['email_hash' => $hash],
            ['%s', '%s'],
            ['%s']
        );
    }

    /**
     * KVKK'nın "işleme amacıyla sınırlı, gerektiğinden uzun saklamama"
     * ilkesi gereği: yapılandırılan sürenin üzerindeki kayıtları kalıcı
     * olarak siler (bkz. kvkk_plugin_retention_months ayarı, günlük cron).
     * Anonimleştirme yetmez — bir noktada satırın kendisinin de yok olması
     * gerekir; anonim satırlar dahil hepsi tarih eşiğine göre silinir.
     *
     * @return int Silinen satır sayısı.
     */
    public static function purge_older_than($months) {
        $months = (int) $months;
        if ($months <= 0) {
            return 0;
        }

        $cutoff = gmdate('Y-m-d H:i:s', strtotime("-{$months} months"));

        global $wpdb;
        $table = self::table_name();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- {$table} is self::table_name(), not user input; %s is bound via prepare().
        return (int) $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE created_at < %s", $cutoff));
    }
}
