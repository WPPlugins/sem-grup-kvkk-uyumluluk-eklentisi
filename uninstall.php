<?php
/**
 * Fires when the plugin is deleted from the dashboard.
 *
 * @package sem-grup-kvkk-uyumluluk-eklentisi
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

delete_option('kvkk_plugin_settings');

// (2.0.0) Sürüm ve geçiş kayıtları.
delete_option('semgrup_kvkk_surum');
delete_option('semgrup_kvkk_gecis_bildirimi');
delete_option('semgrup_kvkk_pro_silme_ayar_yedegi');
delete_option('semgrup_kvkk_pro_silme_secenek_yedegi');

// Rıza günlüğü, kullanıcı ayarlarda açıkça istemedikçe silinmez: bu kayıtlar
// KVKK kapsamında "rıza verildi" iddiasının kanıtıdır, eklenti kaldırılsa
// bile saklanması gerekir. Bkz. kvkk-plugin.php: field_delete_data_on_uninstall().
if ('yes' === get_option('kvkk_plugin_delete_data_on_uninstall', 'no')) {
    global $wpdb;
    $kvkk_consent_table = $wpdb->prefix . 'kvkk_consent_log';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table identifier can't be a placeholder; built from $wpdb->prefix + a fixed string, not user input.
    $wpdb->query("DROP TABLE IF EXISTS {$kvkk_consent_table}");
    delete_option('kvkk_plugin_delete_data_on_uninstall');
    delete_option('kvkk_plugin_consent_db_version');
}
