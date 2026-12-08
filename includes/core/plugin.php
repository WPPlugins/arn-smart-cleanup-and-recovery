<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Contrast with the old includes/core/plugin.php: that file was 1,350 lines
 * and contained 40+ AJAX handler methods with business logic inline. This
 * class does exactly three things: build the command bus, register every
 * command, register the module registry. Nothing else belongs here - if
 * you're about to add a method that touches $_POST, it's a Command, not a
 * Plugin method.
 */
class ARNSMTCLARC_Plugin {

    private static $instance = null;

    public static function instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function run() {
        $admin_router = new ARNSMTCLARC_Admin_Router();
        $assets_manager = new ARNSMTCLARC_Assets_Manager();

        add_action('admin_menu', array($admin_router, 'register_menu'));
        add_action('admin_enqueue_scripts', array($assets_manager, 'enqueue_admin_assets'));

        /**
         * A network-level menu so a Super Admin can reach Cleanup and Recovery from
         * Network Admin (see Admin_Router::register_network_menu()'s own
         * docblock), plus auto-provisioning so a site created AFTER Cleanup and Recovery
         * is network-activated gets its own tables/settings immediately
         * instead of fataling on its first scan (Activator::activate() only
         * covers sites that already existed at the moment of network-activation).
         */
        if (is_multisite()) {
            add_action('network_admin_menu', array($admin_router, 'register_network_menu'));
            add_action('wp_initialize_site', array($this, 'provision_new_site'), 100);
            // A deleted site takes the plugin's tables and its central log folder with it.
            add_filter('wpmu_drop_tables', array($this, 'drop_site_tables'), 10, 2);
            add_action('wp_uninitialize_site', array($this, 'remove_site_logs'), 5);
        }

        $bus = new ARNSMTCLARC_Command_Bus();
        $this->register_commands($bus);
        $bus->register_hooks();

        $this->register_scannable_modules();
        $this->register_background_jobs();

        // Plain strings (= ARNSMTCLARC_Backup_Scheduler::HOOK / CONTINUE_HOOK and
        // ARNSMTCLARC_Auto_Mode_Manager::HOOK / CONTINUE_HOOK): reading the class
        // constants would load both classes on every request.
        add_filter('cron_schedules', array($this, 'add_monthly_schedule'));
        add_action('arnsmtclarc_scheduled_backup_event', array('ARNSMTCLARC_Backup_Scheduler', 'run_scheduled_backup'));
        add_action('arnsmtclarc_scheduled_backup_continue', array('ARNSMTCLARC_Backup_Scheduler', 'continue_scheduled_backup'));
        add_action('arnsmtclarc_auto_mode_event', array('ARNSMTCLARC_Auto_Mode_Manager', 'run_scheduled_auto_mode'));
        add_action('arnsmtclarc_auto_mode_continue', array('ARNSMTCLARC_Auto_Mode_Manager', 'continue_scheduled_auto_mode'));
        add_action('admin_post_arnsmtclarc_download_backup', array($this, 'handle_download_backup'));
        add_action('admin_post_arnsmtclarc_export_config', array($this, 'handle_export_config'));
        ARNSMTCLARC_Emergency_Maintenance_Mode::register_hooks();
    }

    /**
     * Scheduled backups and Auto Mode offer "monthly", which WordPress itself
     * does not define: without it wp_schedule_event() refuses the event and
     * nothing runs. Another plugin's "monthly" is kept.
     */
    public function add_monthly_schedule($schedules) {
        if (!isset($schedules['monthly'])) {
            $schedules['monthly'] = array(
                'interval' => MONTH_IN_SECONDS,
                'display' => __('Once a month', 'arn-smart-cleanup-and-recovery'),
            );
        }

        return $schedules;
    }

    public function handle_download_backup() {
        check_admin_referer('arnsmtclarc_download_backup');
        // backup_id is mixed-case (wp_generate_password() output) - use
        // sanitize_text_field(), not sanitize_key() (which lowercases and
        // would break the lookup against the real stored/on-disk id).
        $backup_id = isset($_GET['backup_id']) ? sanitize_text_field(wp_unslash($_GET['backup_id'])) : '';
        ARNSMTCLARC_Backup_Manager::stream_download($backup_id);
    }

    /**
     * Same thin-passthrough pattern as handle_download_backup() above -
     * check_admin_referer() is required here since Config_Portability::stream_export()
     * only checks capability, not nonce, and this is a real file-download
     * admin_post_* handler (CSRF-able without it).
     */
    public function handle_export_config() {
        check_admin_referer('arnsmtclarc_export_config');
        ARNSMTCLARC_Config_Portability::stream_export();
    }

    /**
     * Fires when a new site is created on the network (WP core's modern
     * replacement for wpmu_new_blog). Only relevant if Cleanup and Recovery is itself
     * network-activated - a per-site activation on an existing site already
     * runs Activator::activate() normally when that site's admin turns it
     * on, so provisioning here would be redundant (and wrong) for that case.
     */
    public function provision_new_site($new_site) {
        if (!function_exists('is_plugin_active_for_network')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        if (!is_plugin_active_for_network(ARNSMTCLARC_BASENAME)) {
            return;
        }

        $site_id = $new_site instanceof WP_Site ? (int) $new_site->blog_id : (int) $new_site;

        if ($site_id <= 0) {
            return;
        }

        switch_to_blog($site_id);
        ARNSMTCLARC_Schema::create_tables();
        ARNSMTCLARC_Settings_Manager::ensure_defaults();
        restore_current_blog();
    }

    /**
     * wpmu_drop_tables: WordPress drops only the tables it knows when a site is
     * deleted; the plugin's own tables of that site go with them. Uninstall
     * later walks only the sites that still exist and would never find them.
     */
    public function drop_site_tables($tables, $site_id) {
        global $wpdb;

        $prefix = $wpdb->get_blog_prefix((int) $site_id);
        foreach (ARNSMTCLARC_Schema::TABLES as $table) {
            $tables[] = $prefix . $table;
        }

        return $tables;
    }

    /**
     * wp_uninitialize_site, before WordPress drops the site's tables (the log
     * folder name comes from one of its options): removes the site's log
     * folders. WordPress deletes the site's own uploads folder itself, but not
     * the central log copy in the main site's uploads folder. The site's
     * backups in a backup or mirror folder set in Settings > Backup stay there
     * for recovery by hand (user decision 2026-11-13).
     */
    public function remove_site_logs($site) {
        $site_id = $site instanceof WP_Site ? (int) $site->blog_id : (int) $site;
        if ($site_id <= 0) {
            return;
        }

        switch_to_blog($site_id);
        ARNSMTCLARC_Logger::remove_log_directories();
        restore_current_blog();
    }

    private function register_commands(ARNSMTCLARC_Command_Bus $bus) {
        $bus->register('run_scan', 'ARNSMTCLARC_Run_Scan_Command');
        $bus->register('start_scan_batch', 'ARNSMTCLARC_Start_Scan_Batch_Command');
        $bus->register('process_scan_batch', 'ARNSMTCLARC_Process_Scan_Batch_Command');
        $bus->register('confirm_profile', 'ARNSMTCLARC_Confirm_Profile_Command');
        $bus->register('run_environment_detection', 'ARNSMTCLARC_Run_Environment_Detection_Command');
        $bus->register('save_environment_config', 'ARNSMTCLARC_Save_Environment_Config_Command');
        $bus->register('request_preview', 'ARNSMTCLARC_Request_Preview_Command');
        $bus->register('run_verify', 'ARNSMTCLARC_Request_Verify_Command');
        $bus->register('run_cleanup', 'ARNSMTCLARC_Request_Cleanup_Command');
        $bus->register('run_audit', 'ARNSMTCLARC_Request_Audit_Command');
        $bus->register('create_backup', 'ARNSMTCLARC_Create_Backup_Command');
        $bus->register('start_backup_batch', 'ARNSMTCLARC_Start_Backup_Batch_Command');
        $bus->register('process_backup_batch', 'ARNSMTCLARC_Process_Backup_Batch_Command');
        $bus->register('verify_backup', 'ARNSMTCLARC_Verify_Backup_Command');
        $bus->register('delete_backup', 'ARNSMTCLARC_Delete_Backup_Command');
        $bus->register('prepare_restore', 'ARNSMTCLARC_Prepare_Restore_Command');
        $bus->register('restore_backup', 'ARNSMTCLARC_Restore_Backup_Command');
        $bus->register('restore_snapshot', 'ARNSMTCLARC_Restore_Snapshot_Command');
        $bus->register('save_backup_policy', 'ARNSMTCLARC_Save_Backup_Policy_Command');
        $bus->register('check_backup_access', 'ARNSMTCLARC_Check_Backup_Access_Command');
        $bus->register('run_hardening_audit', 'ARNSMTCLARC_Run_Hardening_Audit_Command');
        $bus->register('system_cleanup', 'ARNSMTCLARC_System_Cleanup_Command');
        $bus->register('generate_report', 'ARNSMTCLARC_Generate_Report_Command');
        $bus->register('test_notification', 'ARNSMTCLARC_Test_Notification_Command');
        $bus->register('save_settings', 'ARNSMTCLARC_Save_Settings_Command');
        $bus->register('preview_config_import', 'ARNSMTCLARC_Preview_Config_Import_Command');
        $bus->register('apply_config_import', 'ARNSMTCLARC_Apply_Config_Import_Command');
        // Single 'refresh' action + 'target' payload field, replacing 4
        // near-identical refresh_* commands (see includes/commands/refresh-command.php).
        $bus->register('refresh', 'ARNSMTCLARC_Refresh_Command');

    }

    /**
     * Async (queue-backed) job handlers. ARNSMTCLARC_Async_Queue_Runner is an
     * open handler registry - each background job registers its own
     * callable here, rather than a hardcoded dispatch() switch.
     */
    private function register_background_jobs() {
        ARNSMTCLARC_Async_Queue_Runner::register_hooks();
        ARNSMTCLARC_Async_Queue_Runner::register_handler('external_backup_sync', function (array $payload) {
            return ARNSMTCLARC_External_Backup_Manager::sync_backup($payload['backup_id'] ?? '');
        });

        add_action(ARNSMTCLARC_Async_Queue_Runner::HOOK, array('ARNSMTCLARC_Orphan_Cleanup_Manager', 'run_retention_pass'));
    }

    /**
     * Each scanner declares owning_scope() and scan($scope) per
     * ARNSMTCLARC_Scannable_Module_Interface: the ten general 'wordpress-cleanup'
     * scanners below. scope=all resolves to every registered module.
     *
     * Registered by class name and scope only: a scanner file is loaded and
     * its object built when a scan, preview or Auto Mode run needs that scope,
     * not on every request.
     */
    private function register_scannable_modules() {
        ARNSMTCLARC_Module_Registry::register_class('ARNSMTCLARC_Scanner_Revisions', 'wordpress-cleanup');
        ARNSMTCLARC_Module_Registry::register_class('ARNSMTCLARC_Scanner_Autosaves', 'wordpress-cleanup');
        ARNSMTCLARC_Module_Registry::register_class('ARNSMTCLARC_Scanner_Trash_Posts', 'wordpress-cleanup');
        ARNSMTCLARC_Module_Registry::register_class('ARNSMTCLARC_Scanner_Expired_Transients', 'wordpress-cleanup');
        ARNSMTCLARC_Module_Registry::register_class('ARNSMTCLARC_Scanner_Orphan_Post_Meta', 'wordpress-cleanup');
        ARNSMTCLARC_Module_Registry::register_class('ARNSMTCLARC_Scanner_Orphan_Comment_Meta', 'wordpress-cleanup');
        ARNSMTCLARC_Module_Registry::register_class('ARNSMTCLARC_Scanner_Orphan_User_Meta', 'wordpress-cleanup');
        ARNSMTCLARC_Module_Registry::register_class('ARNSMTCLARC_Scanner_Cron_Residue', 'wordpress-cleanup');
        ARNSMTCLARC_Module_Registry::register_class('ARNSMTCLARC_Scanner_Widget_Residue', 'wordpress-cleanup');
        ARNSMTCLARC_Module_Registry::register_class('ARNSMTCLARC_Scanner_Options_Autoload', 'wordpress-cleanup');
    }
}
