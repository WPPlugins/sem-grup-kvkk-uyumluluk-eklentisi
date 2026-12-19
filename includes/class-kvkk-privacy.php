<?php
/**
 * WordPress'in yerleşik "Kişisel Veri Dışa Aktar / Sil" araçlarına
 * (Araçlar → Kişisel Veriyi Dışa Aktar / Sil) entegrasyon.
 *
 * Bu sınıf sadece KENDİ rıza günlüğünü (KVKK_Consent_Log) export/erase
 * eder. Dikey eklentiler (ör. dernek üye modülü, ileride bir otel rezervasyon
 * eklentisi) kendi verilerini WordPress'in `wp_privacy_personal_data_*`
 * filtrelerine doğrudan kendileri de kaydedebilir — ama tekrar tekrar aynı
 * "email'den kullanıcı bul, sayfalama, WP'nin beklediği dizi biçimi" iskeletini
 * yazmak istemezlerse, burada açılan `kvkk_privacy_export_items` ve
 * `kvkk_privacy_erase_result` filtrelerine takılıp sadece kendi verilerini
 * eklemeleri/silmeleri yeterli.
 *
 * @package sem-grup-kvkk-uyumluluk-eklentisi
 */

if (!defined('ABSPATH')) {
    exit;
}

class KVKK_Privacy {
    const EXPORTER_ERASER_KEY = 'sem-grup-kvkk-uyumluluk-eklentisi';

    public static function init() {
        add_filter('wp_privacy_personal_data_exporters', [__CLASS__, 'register_exporter']);
        add_filter('wp_privacy_personal_data_erasers', [__CLASS__, 'register_eraser']);
    }

    public static function register_exporter($exporters) {
        $exporters[self::EXPORTER_ERASER_KEY] = [
            'exporter_friendly_name' => __('KVKK Rıza Kayıtları', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'callback' => [__CLASS__, 'export_consent_data'],
        ];
        return $exporters;
    }

    public static function register_eraser($erasers) {
        $erasers[self::EXPORTER_ERASER_KEY] = [
            'eraser_friendly_name' => __('KVKK Rıza Kayıtları', 'sem-grup-kvkk-uyumluluk-eklentisi'),
            'callback' => [__CLASS__, 'erase_consent_data'],
        ];
        return $erasers;
    }

    /**
     * @param string $email
     * @param int    $page WP core 1'den başlayarak sayfalar; günlük büyük
     *                     olmadığı sürece tek sayfada bitiririz.
     */
    public static function export_consent_data($email, $page = 1) {
        $page = (int) $page;
        $user = get_user_by('email', $email);
        $rows = $user ? KVKK_Consent_Log::find_by_user($user->ID) : KVKK_Consent_Log::find_by_email($email);

        $items = [];
        if (1 === $page) {
            foreach ($rows as $row) {
                $payload = KVKK_Consent_Log::decrypt($row->data_encrypted);
                $items[] = [
                    'group_id' => 'kvkk_consent',
                    'group_label' => __('KVKK Rıza Kayıtları', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                    'item_id' => 'kvkk-consent-' . $row->id,
                    'data' => [
                        [
                            'name' => __('Tarih (UTC)', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                            'value' => $row->created_at,
                        ],
                        [
                            'name' => __('Bağlam', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                            'value' => $row->context,
                        ],
                        [
                            'name' => __('Rıza Verilen Metin Sürümü', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                            'value' => $row->text_version ? $row->text_version : __('(belirtilmemiş)', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                        ],
                        [
                            'name' => __('Kayıt İçeriği', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                            'value' => $payload ? wp_json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : __('(çözülemedi)', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                        ],
                    ],
                ];
            }

            /**
             * Diğer eklentilerin, aynı export talebine kendi (KVKK ile ilgili)
             * verilerini eklemesi için. $items WP core'un beklediği dizi
             * biçiminde olmalı (bkz. yukarıdaki örnek).
             *
             * @param array       $items
             * @param string      $email
             * @param WP_User|false $user
             */
            $items = apply_filters('kvkk_privacy_export_items', $items, $email, $user);
        }

        return [
            'data' => $items,
            'done' => true,
        ];
    }

    public static function erase_consent_data($email, $page = 1) {
        unset($page);
        $user = get_user_by('email', $email);

        $removed = $user
            ? KVKK_Consent_Log::anonymize_by_user($user->ID)
            : KVKK_Consent_Log::anonymize_by_email($email);

        $messages = [];
        if ($removed > 0) {
            $messages[] = sprintf(
                /* translators: %d: kimliği kaldırılan rıza kaydı sayısı. */
                __('%d rıza kaydının kişi bağlantısı kaldırıldı. Kayıtların kendisi, hangi tarihte hangi metne rıza verildiğinin kanıtı olarak (kimliksiz biçimde) tutulmaya devam eder.', 'sem-grup-kvkk-uyumluluk-eklentisi'),
                $removed
            );
        }

        /**
         * Diğer eklentilerin aynı silme talebinde kendi verilerini
         * temizlemesi/anonimleştirmesi ve sonucu raporlaması için.
         *
         * @param array $result ['items_removed' => bool, 'messages' => string[]]
         * @param string $email
         * @param WP_User|false $user
         */
        $result = apply_filters(
            'kvkk_privacy_erase_result',
            ['items_removed' => $removed > 0, 'messages' => $messages],
            $email,
            $user
        );

        return [
            'items_removed' => !empty($result['items_removed']),
            'items_retained' => false,
            'messages' => isset($result['messages']) && is_array($result['messages']) ? $result['messages'] : $messages,
            'done' => true,
        ];
    }
}
