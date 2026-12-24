<?php
namespace WooOffers;

defined('ABSPATH') || exit;

final class Install
{
    public static function offers(): string { global $wpdb; return $wpdb->prefix . 'woo_offers'; }
    public static function auth(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_auth'; }

    public static function plans(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_plans'; }
    public static function packages(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_packages'; }
    public static function estimates(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_estimates'; }
    public static function contracts(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_contracts'; }
    public static function works(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_works'; }
    public static function reports(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_reports'; }
    public static function entries(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_entries'; }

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
        dbDelta('CREATE TABLE ' . self::plans() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(191) NOT NULL,
  active tinyint(1) NOT NULL DEFAULT 1,
  data longtext NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id)
) $c;");
        dbDelta('CREATE TABLE ' . self::packages() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  number varchar(60) NOT NULL,
  plan_id bigint(20) unsigned NOT NULL,
  customer varchar(191) NOT NULL DEFAULT '',
  title varchar(191) NOT NULL DEFAULT '',
  status varchar(12) NOT NULL DEFAULT 'active',
  start_date date NOT NULL,
  mode varchar(12) NOT NULL,
  cost decimal(14,2) NOT NULL DEFAULT 0,
  minutes int(10) unsigned NOT NULL DEFAULT 0,
  data longtext NOT NULL,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  sent_at datetime NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY number (number),
  KEY plan_id (plan_id),
  KEY start_date (start_date)
) $c;");
        dbDelta('CREATE TABLE ' . self::entries() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  package_id bigint(20) unsigned NOT NULL,
  work_date date NOT NULL,
  place varchar(8) NOT NULL DEFAULT 'remote',
  travel tinyint(1) NOT NULL DEFAULT 0,
  title varchar(191) NOT NULL,
  description text NOT NULL,
  actual int(10) unsigned NOT NULL DEFAULT 0,
  billable int(10) unsigned NOT NULL DEFAULT 0,
  cost decimal(14,2) NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY package_id (package_id)
) $c;");
        dbDelta('CREATE TABLE ' . self::estimates() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  number varchar(60) NOT NULL,
  customer varchar(191) NOT NULL DEFAULT '',
  title varchar(191) NOT NULL DEFAULT '',
  status varchar(12) NOT NULL DEFAULT 'draft',
  estimate_date date NOT NULL,
  net decimal(14,2) NOT NULL DEFAULT 0,
  gross decimal(14,2) NOT NULL DEFAULT 0,
  data longtext NOT NULL,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  sent_at datetime NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY number (number),
  KEY estimate_date (estimate_date)
) $c;");
        // One small table for OTP steps, sessions and failed-attempt counters.
        dbDelta('CREATE TABLE ' . self::contracts() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  number varchar(60) NOT NULL,
  customer varchar(191) NOT NULL DEFAULT '',
  title varchar(191) NOT NULL DEFAULT '',
  status varchar(12) NOT NULL DEFAULT 'active',
  start_date date NOT NULL,
  fee decimal(14,2) NOT NULL DEFAULT 0,
  data longtext NOT NULL,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY number (number)
) $c;");
        dbDelta('CREATE TABLE ' . self::works() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  contract_id bigint(20) unsigned NOT NULL,
  work_date date NOT NULL,
  category varchar(12) NOT NULL DEFAULT 'other',
  place varchar(8) NOT NULL DEFAULT 'remote',
  status varchar(8) NOT NULL DEFAULT 'done',
  title varchar(191) NOT NULL,
  description text NOT NULL,
  minutes int(10) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY contract_date (contract_id,work_date)
) $c;");
        dbDelta('CREATE TABLE ' . self::reports() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  contract_id bigint(20) unsigned NOT NULL,
  month char(7) NOT NULL,
  summary text NOT NULL,
  next text NOT NULL,
  sent_at datetime NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY contract_month (contract_id,month)
) $c;");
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
