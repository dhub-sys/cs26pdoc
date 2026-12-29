<?php
namespace WooOffers;

defined('ABSPATH') || exit;

final class Install
{
    const OPERATOR = 'woo_offers_operator';

    public static function offers(): string { global $wpdb; return $wpdb->prefix . 'woo_offers'; }
    public static function auth(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_auth'; }

    public static function plans(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_plans'; }
    public static function packages(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_packages'; }
    public static function estimates(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_estimates'; }
    public static function contracts(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_contracts'; }
    public static function works(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_works'; }
    public static function reports(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_reports'; }
    public static function clients(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_clients'; }
    public static function catalog(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_catalog'; }
    public static function services(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_services'; }
    public static function renewals(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_renewals'; }
    public static function reminders(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_reminders'; }
    public static function tasks(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_tasks'; }
    public static function assignees(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_assignees'; }
    public static function notes(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_notes'; }
    public static function comments(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_comments'; }
    public static function log(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_log'; }
    public static function mails(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_mails'; }
    public static function trash(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_trash'; }
    public static function entries(): string { global $wpdb; return $wpdb->prefix . 'woo_offers_entries'; }

    public static function maybe(): void
    {
        if (get_option('woo_offers_db') === DB_VERSION) {
            return;
        }
        // One request at a time does the upgrade; the others wait for it.
        global $wpdb;
        $wpdb->get_var("SELECT GET_LOCK('woo_offers_install', 20)");
        wp_cache_delete('alloptions', 'options');
        wp_cache_delete('woo_offers_db', 'options');
        if (get_option('woo_offers_db') !== DB_VERSION) {
            self::run();
        }
        $wpdb->query("SELECT RELEASE_LOCK('woo_offers_install')");
    }

    /** Only the label; users and rights of the role stay as they are. */
    private static function rename_role(): void
    {
        $r = wp_roles();
        if (($r->roles[self::OPERATOR]['name'] ?? '') === 'Χειριστής προσφορών') {
            $r->roles[self::OPERATOR]['name'] = $r->role_names[self::OPERATOR] = 'Χειριστής Co.In';
            update_option($r->role_key, $r->roles);
        }
    }

    public static function run(): void
    {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $c = $wpdb->get_charset_collate();
        dbDelta('CREATE TABLE ' . self::offers() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  client_id bigint(20) unsigned NOT NULL DEFAULT 0,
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
  client_id bigint(20) unsigned NOT NULL DEFAULT 0,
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
  client_id bigint(20) unsigned NOT NULL DEFAULT 0,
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
        dbDelta('CREATE TABLE ' . self::contracts() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  client_id bigint(20) unsigned NOT NULL DEFAULT 0,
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
        dbDelta('CREATE TABLE ' . self::clients() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(191) NOT NULL,
  vat_no varchar(40) NOT NULL DEFAULT '',
  contact varchar(191) NOT NULL DEFAULT '',
  address varchar(191) NOT NULL DEFAULT '',
  phone varchar(60) NOT NULL DEFAULT '',
  email varchar(191) NOT NULL DEFAULT '',
  status varchar(12) NOT NULL DEFAULT 'active',
  notes text NOT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY name (name),
  KEY vat_no (vat_no)
) $c;");
        dbDelta('CREATE TABLE ' . self::catalog() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  name varchar(191) NOT NULL,
  description text NOT NULL,
  price decimal(14,2) NOT NULL DEFAULT 0,
  months smallint(5) unsigned NOT NULL DEFAULT 12,
  remind varchar(100) NOT NULL DEFAULT '',
  expired_text varchar(1000) NOT NULL DEFAULT '',
  active tinyint(1) NOT NULL DEFAULT 1,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id)
) $c;");
        dbDelta('CREATE TABLE ' . self::services() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  client_id bigint(20) unsigned NOT NULL,
  catalog_id bigint(20) unsigned NOT NULL DEFAULT 0,
  name varchar(191) NOT NULL,
  label varchar(191) NOT NULL DEFAULT '',
  price decimal(14,2) NOT NULL DEFAULT 0,
  qty int(10) unsigned NOT NULL DEFAULT 1,
  months smallint(5) unsigned NOT NULL DEFAULT 12,
  start_date date NULL,
  expiry_date date NOT NULL,
  remind varchar(100) NOT NULL DEFAULT '',
  auto_remind tinyint(1) NOT NULL DEFAULT 1,
  status varchar(12) NOT NULL DEFAULT 'active',
  notes text NOT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY client_id (client_id),
  KEY expiry (status,expiry_date)
) $c;");
        dbDelta('CREATE TABLE ' . self::renewals() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  service_id bigint(20) unsigned NOT NULL,
  client_id bigint(20) unsigned NOT NULL,
  name varchar(191) NOT NULL DEFAULT '',
  old_expiry date NOT NULL,
  old_status varchar(12) NOT NULL DEFAULT 'active',
  new_expiry date NOT NULL,
  paid_on date NOT NULL,
  amount decimal(14,2) NOT NULL DEFAULT 0,
  qty int(10) unsigned NOT NULL DEFAULT 1,
  free tinyint(1) NOT NULL DEFAULT 0,
  note varchar(500) NOT NULL DEFAULT '',
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY service_id (service_id),
  KEY client_id (client_id),
  KEY paid_on (paid_on)
) $c;");
        dbDelta('CREATE TABLE ' . self::reminders() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  service_id bigint(20) unsigned NOT NULL,
  expiry_date date NOT NULL,
  offset_days smallint(6) NOT NULL,
  email varchar(191) NOT NULL DEFAULT '',
  sent_at datetime NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY once (service_id,expiry_date,offset_days)
) $c;");
        dbDelta('CREATE TABLE ' . self::tasks() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  kind varchar(12) NOT NULL DEFAULT 'task',
  title varchar(191) NOT NULL,
  description text NOT NULL,
  client_id bigint(20) unsigned NOT NULL DEFAULT 0,
  doc varchar(40) NOT NULL DEFAULT '',
  status varchar(12) NOT NULL DEFAULT 'todo',
  priority tinyint(1) NOT NULL DEFAULT 1,
  category varchar(12) NOT NULL DEFAULT 'other',
  place varchar(8) NOT NULL DEFAULT 'remote',
  location varchar(191) NOT NULL DEFAULT '',
  contact_name varchar(191) NOT NULL DEFAULT '',
  contact_phone varchar(60) NOT NULL DEFAULT '',
  day date NULL,
  time varchar(5) NOT NULL DEFAULT '',
  minutes int(10) unsigned NOT NULL DEFAULT 0,
  due date NULL,
  series bigint(20) unsigned NOT NULL DEFAULT 0,
  rule varchar(40) NOT NULL DEFAULT '',
  remind int(10) unsigned NOT NULL DEFAULT 0,
  reminded tinyint(1) NOT NULL DEFAULT 0,
  spent int(10) unsigned NOT NULL DEFAULT 0,
  cost decimal(12,2) NULL,
  logged tinyint(1) NOT NULL DEFAULT 0,
  done_at datetime NULL,
  created_by bigint(20) unsigned NOT NULL DEFAULT 0,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY day (day),
  KEY status (status),
  KEY client_id (client_id),
  KEY series (series)
) $c;");
        dbDelta('CREATE TABLE ' . self::assignees() . " (
  task_id bigint(20) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL,
  PRIMARY KEY  (task_id,user_id),
  KEY user_id (user_id)
) $c;");
        dbDelta('CREATE TABLE ' . self::comments() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  task_id bigint(20) unsigned NOT NULL DEFAULT 0,
  note_id bigint(20) unsigned NOT NULL DEFAULT 0,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  kind varchar(8) NOT NULL DEFAULT 'comment',
  body text NOT NULL,
  created_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY task_id (task_id),
  KEY note_id (note_id)
) $c;");
        dbDelta('CREATE TABLE ' . self::notes() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  day date NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  private tinyint(1) NOT NULL DEFAULT 0,
  kind varchar(10) NOT NULL DEFAULT 'note',
  title varchar(191) NOT NULL DEFAULT '',
  contact_name varchar(191) NOT NULL DEFAULT '',
  phone varchar(60) NOT NULL DEFAULT '',
  email varchar(191) NOT NULL DEFAULT '',
  client_id bigint(20) unsigned NOT NULL DEFAULT 0,
  assignee_id bigint(20) unsigned NOT NULL DEFAULT 0,
  followup date NULL,
  pinned tinyint(1) NOT NULL DEFAULT 0,
  status varchar(12) NOT NULL DEFAULT '',
  cost decimal(12,2) NULL,
  done_at datetime NULL,
  body text NOT NULL,
  created_at datetime NOT NULL,
  updated_at datetime NOT NULL,
  PRIMARY KEY  (id),
  KEY day (day),
  KEY followup (followup)
) $c;");
        dbDelta('CREATE TABLE ' . self::log() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  ip varchar(45) NOT NULL DEFAULT '',
  action varchar(12) NOT NULL,
  label varchar(500) NOT NULL DEFAULT '',
  n int(10) unsigned NOT NULL DEFAULT 1,
  ts int(10) unsigned NOT NULL,
  PRIMARY KEY  (id),
  KEY who (user_id,action,ts),
  KEY ts (ts)
) $c;");
        dbDelta('CREATE TABLE ' . self::mails() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  ts int(10) unsigned NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  client_id bigint(20) unsigned NOT NULL DEFAULT 0,
  kind varchar(12) NOT NULL DEFAULT 'other',
  doc_id bigint(20) unsigned NOT NULL DEFAULT 0,
  recipients varchar(1000) NOT NULL DEFAULT '',
  bcc varchar(500) NOT NULL DEFAULT '',
  subject varchar(255) NOT NULL DEFAULT '',
  body longtext NOT NULL,
  files varchar(500) NOT NULL DEFAULT '',
  status varchar(8) NOT NULL DEFAULT 'sent',
  error varchar(500) NOT NULL DEFAULT '',
  PRIMARY KEY  (id),
  KEY client_id (client_id),
  KEY ts (ts)
) $c;");
        dbDelta('CREATE TABLE ' . self::trash() . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  kind varchar(12) NOT NULL,
  label varchar(300) NOT NULL DEFAULT '',
  data longtext NOT NULL,
  user_id bigint(20) unsigned NOT NULL DEFAULT 0,
  ts int(10) unsigned NOT NULL,
  PRIMARY KEY  (id),
  KEY ts (ts)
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
        $old = (int) get_option('woo_offers_db');
        if ($old < 6) {
            // Operators sign in to the app only; the role gives nothing in WordPress itself.
            add_role(self::OPERATOR, 'Χειριστής Co.In', ['read' => true]);
            $access = get_option('woo_offers_access');
            if (is_array($access) && isset($access['roles'])) {
                $access['roles'] = array_values(array_unique(array_merge((array) $access['roles'], [self::OPERATOR])));
                update_option('woo_offers_access', $access);
            }
            Clients::import();
        }
        if ($old && $old < 9) {
            self::rename_role();
            Settings::hide_signature();
            Pdf::forget_old_cache();
        }
        if ($old && $old < 10) {
            Settings::renew_texts();
        }
        Scheduler::plan();
        update_option('woo_offers_db', DB_VERSION);
    }
}
