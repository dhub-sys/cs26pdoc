<?php
namespace WooOffers;

defined('ABSPATH') || exit;

/** Work that runs by itself, every quarter of an hour through WP-Cron. */
final class Scheduler
{
    public static function plan(): void
    {
        if (!wp_next_scheduled('woo_offers_tick')) {
            wp_schedule_event(time() + 60, 'woo_offers_quarter', 'woo_offers_tick');
        }
    }

    public static function stop(): void { wp_clear_scheduled_hook('woo_offers_tick'); }

    public static function run(): void
    {
        global $wpdb;
        if (!function_exists('WC')) {
            return;
        }
        Install::maybe();
        if (!$wpdb->get_var("SELECT GET_LOCK('woo_offers_tick', 0)")) {
            return;
        }
        foreach (['extend', 'tasks', 'digest', 'renewals', 'clean'] as $job) {
            try {
                self::$job();
            } catch (\Throwable $e) {
                error_log('Woo Offers (' . $job . '): ' . $e->getMessage());
            }
        }
        update_option('woo_offers_ran', time(), false);
        $wpdb->query("SELECT RELEASE_LOCK('woo_offers_tick')");
    }

    private static function extend(): void { Tasks::extend_all(); }

    private static function clean(): void
    {
        Trash::clean();
        Log::clean();
        Mails::clean();
    }

    private static function tasks(): void { Tasks::remind(); }

    private static function digest(): void
    {
        $today = wp_date('Y-m-d');
        $h = (int) wp_date('G');
        $at = (int) Settings::get('digest_hour');
        // Not in the evening, if the site had no visits during the day.
        if (Settings::get('task_digest') && $h >= $at && $h < $at + 6 && get_option('woo_offers_digest') !== $today) {
            update_option('woo_offers_digest', $today, false);
            Tasks::digest();
        }
    }

    private static function renewals(): void
    {
        if (!Settings::get('renew_auto') || (int) wp_date('G') < Settings::get('renew_hour')) {
            return;
        }
        foreach (Services::pending() as [$services, $days]) {
            try {
                [$subject, $text] = Services::message($services);
                Services::remind($services, Mailer::addresses($services[0]['email']), $subject, $text, $days);
            } catch (\RuntimeException $e) {
                error_log('Woo Offers (renewals): ' . $e->getMessage());
            }
        }
    }
}
