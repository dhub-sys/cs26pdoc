<?php
defined('WP_UNINSTALL_PLUGIN') || exit;
// Customers, documents, tasks and settings are business records: they stay, unless the owner asked in wp-admin → Co.In for everything to go.
global $wpdb;
$access = (array) get_option('woo_offers_access', []);
wp_clear_scheduled_hook('woo_offers_tick');
delete_option('woo_offers_db');
if (empty($access['wipe'])) {
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}woo_offers_auth");
    return;
}
$up = wp_get_upload_dir()['basedir'];
$settings = (array) get_option('woo_offers_settings', []);
foreach (['logo', 'sidebar_logo', 'signature', 'watermark'] as $k) {
    $path = !empty($settings[$k]) && is_string($settings[$k]) ? realpath($up . '/' . $settings[$k]) : false;
    if ($path && is_file($path) && strpos($path, realpath($up) . DIRECTORY_SEPARATOR) === 0) {
        wp_delete_file($path);
        wp_delete_file($path . '-mail.png');
    }
}
$cache = $up . '/woo-offers-cache-' . substr(wp_hash('woo-offers-cache'), 0, 20);
if (is_dir($cache)) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($cache, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($cache);
}
foreach (['', '_auth', '_plans', '_packages', '_entries', '_estimates', '_contracts', '_works', '_reports', '_clients', '_catalog', '_services', '_renewals', '_reminders', '_tasks', '_assignees', '_comments', '_notes', '_log', '_mails', '_trash'] as $t) {
    $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}woo_offers$t");
}
foreach (['settings', 'access', 'ips', 'signature', 'counters', 'digest', 'ran'] as $o) {
    delete_option('woo_offers_' . $o);
}
remove_role('woo_offers_operator');
