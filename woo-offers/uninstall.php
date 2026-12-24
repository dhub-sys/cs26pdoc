<?php
defined('WP_UNINSTALL_PLUGIN') || exit;
// Offers, packages, plans and settings are business records and are kept on purpose; only sign-in data is removed.
global $wpdb;
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}woo_offers_auth");
delete_option('woo_offers_db');
