<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * WordPress does not loop through every site and run register_activation_hook's
 * callback per site on a network activation - $network_wide must be handled
 * explicitly here, looping get_sites() ourselves, or every site but the one
 * active during that one request would fatal on its first scan (tables missing).
 */
class ARNSMTCLARC_Activator {
    public static function activate($network_wide = false) {
        // The activation request has passed plugins_loaded without running
        // ARNSMTCLARC_Plugin::run(), so the "monthly" recurrence the saved
        // schedules may use is added here too (the same callback, never twice).
        add_filter('cron_schedules', array(ARNSMTCLARC_Plugin::instance(), 'add_monthly_schedule'));

        if (is_multisite() && $network_wide) {
            self::activate_for_network();
            return;
        }

        self::activate_for_current_site();
    }

    /**
     * Runs on every site that already exists in the network at the moment
     * of network-activation. New sites created LATER are handled separately
     * by ARNSMTCLARC_Plugin::provision_new_site() (hooked to wp_initialize_site
     * in plugin.php) - this method only covers "already exists right now".
     */
    private static function activate_for_network() {
        $site_ids = get_sites(array('fields' => 'ids', 'number' => 0));

        foreach ($site_ids as $site_id) {
            switch_to_blog((int) $site_id);
            self::activate_for_current_site();
            restore_current_blog();
        }
    }

    private static function activate_for_current_site() {
        ARNSMTCLARC_Schema::create_tables();
        ARNSMTCLARC_Settings_Manager::ensure_defaults();

        // Deactivation clears the cron events; a reactivated plugin schedules
        // the enabled scheduled backup and Auto Mode again from saved settings.
        ARNSMTCLARC_Backup_Scheduler::sync();
        ARNSMTCLARC_Auto_Mode_Manager::sync_schedule();
    }
}
