<?php
/**
 * Contact Form 7 entegrasyonu. CF7 form içindeki WordPress kısa kodlarını
 * işlemediği için [kvkk_checkbox] orada düz metin olarak görünüyordu; bu
 * sınıf aynı adla bir CF7 *form etiketi* kaydeder:
 *
 *     [kvkk_checkbox]            ayarlardaki "zorunlu mu?" seçimine uyar
 *     [kvkk_checkbox optional]   her durumda isteğe bağlı
 *
 * - Onay kutusu işaretlenmeden gönderim sunucu tarafında reddedilir
 *   (tarayıcıdaki `required` atlatılsa bile).
 * - Posta başarıyla gönderilince rıza günlüğe yazılır; formdaki ilk e-posta
 *   alanıyla ilişkilendirilir, böylece veri sahibinin dışa aktarma/silme
 *   talebinde bu kayıt da bulunur.
 *
 * Alan adı sabittir (kvkk-onay); bir formda tek KVKK kutusu olması beklenir.
 *
 * @package sem-grup-kvkk-uyumluluk-eklentisi
 */

if (!defined('ABSPATH')) {
    exit;
}

class KVKK_CF7 {
    const TAG = 'kvkk_checkbox';
    const FIELD = 'kvkk-onay';

    public static function init() {
        add_action('wpcf7_init', [__CLASS__, 'register_tag']);
        add_filter('wpcf7_validate_' . self::TAG, [__CLASS__, 'validate'], 10, 2);
        add_action('wpcf7_mail_sent', [__CLASS__, 'log_consent']);
    }

    public static function register_tag() {
        if (function_exists('wpcf7_add_form_tag')) {
            wpcf7_add_form_tag(self::TAG, [__CLASS__, 'render_tag']);
        }
    }

    private static function is_required($tag) {
        if ($tag->has_option('optional')) {
            return false;
        }
        $plugin = KVKK_Plugin::$instance;
        $settings = $plugin ? $plugin->get_settings() : [];
        return !isset($settings['checkbox_required']) || 'no' !== $settings['checkbox_required'];
    }

    public static function render_tag($tag) {
        $plugin = KVKK_Plugin::$instance;
        if (!$plugin) {
            return '';
        }
        $settings = $plugin->get_settings();
        $required = self::is_required($tag);

        $validation_error = function_exists('wpcf7_get_validation_error') ? wpcf7_get_validation_error(self::FIELD) : '';

        $input_atts = [
            'type' => 'checkbox',
            'name' => self::FIELD,
            'value' => '1',
            'class' => 'kvkk-cf7-checkbox' . ($validation_error ? ' wpcf7-not-valid' : ''),
            'aria-required' => $required ? 'true' : 'false',
            'aria-invalid' => $validation_error ? 'true' : 'false',
        ];

        $html = '<span class="wpcf7-form-control-wrap" data-name="' . esc_attr(self::FIELD) . '">'
            . '<span class="wpcf7-form-control kvkk-checkbox">'
            . '<label><input ' . wpcf7_format_atts($input_atts) . ' /> '
            . '<span>' . $plugin->get_checkbox_label_html($settings['checkbox_label'], $settings) . '</span>'
            . '</label></span>'
            . $validation_error
            . '</span>';

        return $html;
    }

    public static function validate($result, $tag) {
        if (!self::is_required($tag)) {
            return $result;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- CF7 kendi nonce/spam denetimini yapıyor; değer yalnızca boş mu diye okunuyor.
        if (empty($_POST[self::FIELD])) {
            $plugin = KVKK_Plugin::$instance;
            $settings = $plugin ? $plugin->get_settings() : [];
            $message = !empty($settings['cf7_required_msg']) ? $settings['cf7_required_msg'] : __('Please confirm that you have read the Privacy Notice.', 'sem-grup-kvkk-uyumluluk-eklentisi');
            // Etiketin CF7'de adı yok (name-attr değil); hata alana bağlansın diye adlandırılmış kopya.
            $named = clone $tag;
            $named->name = self::FIELD;
            $result->invalidate($named, $message);
        }
        return $result;
    }

    public static function log_consent($contact_form) {
        if (!class_exists('WPCF7_Submission')) {
            return;
        }
        $submission = WPCF7_Submission::get_instance();
        if (!$submission || !$contact_form->scan_form_tags(['type' => self::TAG])) {
            return;
        }
        $posted = $submission->get_posted_data();
        if (empty($posted[self::FIELD])) {
            return; // isteğe bağlı kutu işaretlenmeden gönderildi
        }

        $email = '';
        foreach ($contact_form->scan_form_tags(['basetype' => 'email']) as $email_tag) {
            if (!empty($posted[$email_tag->name]) && is_email($posted[$email_tag->name])) {
                $email = $posted[$email_tag->name];
                break;
            }
        }

        $plugin = KVKK_Plugin::$instance;
        $settings = $plugin ? $plugin->get_settings() : [];
        KVKK_Consent_Log::log('form_checkbox', [
            'label' => isset($settings['checkbox_label']) ? $settings['checkbox_label'] : '',
            'source' => 'contact-form-7',
            'form' => $contact_form->title(),
            'page_url' => esc_url_raw((string) $submission->get_meta('url')),
        ], [
            'email' => $email,
            'text_version' => isset($settings['metin_surumu']) ? $settings['metin_surumu'] : '',
        ]);
    }
}
