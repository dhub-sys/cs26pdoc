<?php
namespace WooOffers;

defined('ABSPATH') || exit;

final class Install
{
    public static function offers(): string { global $wpdb; return $wpdb->prefix . 'woo_offers'; }
    public static function auth(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_auth'; }

    public static function maybe(): void
    {
        if (get_option('woo_offers_db') !== DB_VERSION) {
            self::run();
        }
    }

    public static function run(): void
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $c = $wpdb->get_charset_collate();
        dbDelta('CREATE TABLE ' . self::offers() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  number varchar(60) NOT NULL,
  code varchar(60) NOT NULL DEFAULT '',
  offer_date date NOT NULL,
  status varchar(12) NOT NULL DEFAULT 'draft',
  customer varchar(191) NOT NULL DEFAULT '',
  email varchar(191) NOT NULL DEFAULT '',
  title varchar(191) NOT NULL DEFAULT '',
  net decimal(14,2) NOT NULL DEFAULT 0,
  vat decimal(14,2) NOT NULL DEFAULT 0,
  gross decimal(14,2) NOT NULL DEFAULT 0,
  data longtext NOT NULL,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  sent_at datetime NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY number (number),
  KEY offer_date (offer_date),
  KEY status (status)
) $c;");
        // One small table for OTP steps, sessions and failed-attempt counters.
        dbDelta('CREATE TABLE ' . self::auth() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  kind varchar(10) NOT NULL,
  token char(64) NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  data varchar(191) NOT NULL DEFAULT '',
  attempts int(11) NOT NULL DEFAULT 0,
  sent_at int(10) unsigned NOT NULL DEFAULT 0,
  code_expires int(10) unsigned NOT NULL DEFAULT 0,
  expires int(10) unsigned NOT NULL,
  PRIMARY KEY  (id),
  KEY kind_token (kind,token),
  KEY expires (expires)
) $c;");
        update_option('woo_offers_db', DB_VERSION);
    }
}
