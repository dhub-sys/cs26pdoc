<?php
defined('WP_UNINSTALL_PLUGIN') || exit;
// Customers, documents, tasks and settings are business records and are kept on purpose; only sign-in data is removed. The role stays too, so that operators keep theirs if the plugin comes back.
global $wpdb;
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}woo_offers_auth");
delete_option('woo_offers_db');
wp_clear_scheduled_hook('woo_offers_tick');
