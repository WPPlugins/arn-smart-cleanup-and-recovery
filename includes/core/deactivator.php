<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Deactivation keeps every setting and record (uninstall.php decides what is
 * removed) but clears the plugin's cron events: nothing handles them while the
 * plugin is inactive. Activator::activate() schedules them again from the
 * saved settings.
 */
class ARNSMTCLARC_Deactivator {
    const CRON_HOOKS = array(
        'arnsmtclarc_async_queue_runner',
        'arnsmtclarc_scheduled_backup_event',
        'arnsmtclarc_scheduled_backup_continue',
        'arnsmtclarc_auto_mode_event',
        'arnsmtclarc_auto_mode_continue',
    );

    public static function deactivate($network_wide = false) {
        if (is_multisite() && $network_wide) {
            foreach (get_sites(array('fields' => 'ids', 'number' => 0)) as $site_id) {
                switch_to_blog((int) $site_id);
                self::clear_cron_events();
                restore_current_blog();
            }
            return;
        }

        self::clear_cron_events();
    }

    private static function clear_cron_events() {
        foreach (self::CRON_HOOKS as $hook) {
            wp_unschedule_hook($hook);
        }
    }
}
