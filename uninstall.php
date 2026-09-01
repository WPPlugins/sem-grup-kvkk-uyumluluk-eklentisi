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
