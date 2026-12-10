<?php
/**
 * Fires when the plugin is deleted from the dashboard.
 *
 * @package sem-grup-kvkk-uyumluluk-eklentisi
 */

if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

// KVKK Pro aynı ayar kaydını kullanır: Pro kuruluysa (etkin olsun olmasın) hiçbir şey silme.
if (is_dir(WP_PLUGIN_DIR . '/kvkk-uyumluluk-pro') || glob(WP_PLUGIN_DIR . '/*/kvkk-uyumluluk-pro.php')) {
    return;
}

delete_option('kvkk_plugin_settings');
