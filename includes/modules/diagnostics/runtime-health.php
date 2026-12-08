<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Real, working as-is: the table-existence loop (`required_tables()`/
 * `schema_ok`/`missing_tables`), `php_version`/`wp_version`, and reading
 * settings via `ARNSMTCLARC_Settings_Manager` - all kept, just widened to
 * the full 17-table schema instead of 7.
 */
class ARNSMTCLARC_Runtime_Health {
    public static function report() {
        global $wpdb;

        $settings = ARNSMTCLARC_Settings_Manager::get_settings();
        $schema_version = get_option('arnsmtclarc_schema_version', '');
        $required_tables = self::required_tables();
        $table_status = array();
        $missing_tables = 0;

        foreach ($required_tables as $key => $table) {
            $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
            $table_status[$key] = array(
                'table' => $table,
                'exists' => $exists,
            );

            if (!$exists) {
                $missing_tables++;
            }
        }

        $state = ARNSMTCLARC_State_Manager::get_state();
        $batch_profile = ARNSMTCLARC_Batch_Profile_Manager::current();

        return array(
            'version' => ARNSMTCLARC_VERSION,
            'schema_version' => $schema_version,
            'schema_ok' => $missing_tables === 0,
            'missing_tables' => $missing_tables,
            'tables' => $table_status,
            'php_version' => PHP_VERSION,
            'wp_version' => get_bloginfo('version'),
            'debug_mode' => !empty($settings['debug_mode']),
            'auto_mode' => ($settings['auto_mode'] ?? 'disabled') !== 'disabled',
            'batch_size' => (int) $batch_profile['batch_size'],
            'batch_size_automatic' => !empty($batch_profile['automatic']),
            'state_ok' => self::state_has_required_keys($state),
            'scopes' => self::scope_summary(),
            'asset_guard' => class_exists('ARNSMTCLARC_Assets_Manager'),
            'module_isolation' => interface_exists('ARNSMTCLARC_Scannable_Module_Interface') && class_exists('ARNSMTCLARC_Module_Registry'),
            'cleanup_guard' => class_exists('ARNSMTCLARC_Cleanup_Guard') && class_exists('ARNSMTCLARC_Cleanup_Gate'),
            'checked_at' => current_time('mysql'),
        );
    }

    public static function required_tables() {
        global $wpdb;

        return array(
            'scan_sessions' => $wpdb->prefix . 'arnsmtclarc_scan_sessions',
            'results' => $wpdb->prefix . 'arnsmtclarc_results',
            'suggestions' => $wpdb->prefix . 'arnsmtclarc_suggestions',
            'previews' => $wpdb->prefix . 'arnsmtclarc_previews',
            'simulations' => $wpdb->prefix . 'arnsmtclarc_simulations',
            'cleanups' => $wpdb->prefix . 'arnsmtclarc_cleanups',
            'verifications' => $wpdb->prefix . 'arnsmtclarc_verifications',
            'snapshots' => $wpdb->prefix . 'arnsmtclarc_snapshots',
            'queue_jobs' => $wpdb->prefix . 'arnsmtclarc_queue_jobs',
            'locks' => $wpdb->prefix . 'arnsmtclarc_locks',
            'health_scores' => $wpdb->prefix . 'arnsmtclarc_health_scores',
            'advisor_issues' => $wpdb->prefix . 'arnsmtclarc_advisor_issues',
            'reports' => $wpdb->prefix . 'arnsmtclarc_reports',
            'history' => $wpdb->prefix . 'arnsmtclarc_history',
            'notifications' => $wpdb->prefix . 'arnsmtclarc_notifications',
            'backups' => $wpdb->prefix . 'arnsmtclarc_backups',
            'logs' => $wpdb->prefix . 'arnsmtclarc_logs',
        );
    }

    /**
     * Checks the actual new State_Manager shape (setup_completed,
     * profile_confirmed, flows, queue) instead of the old flat fields that
     * were never migrated forward.
     */
    public static function state_has_required_keys($state) {
        if (!is_array($state)) {
            return false;
        }

        $required = array('setup_completed', 'profile_confirmed', 'flows', 'queue');

        foreach ($required as $key) {
            if (!array_key_exists($key, $state)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Per-scope pipeline snapshot - the new architecture has no single
     * "last_scan_id" because every scope runs its own isolated flow, so a
     * flat field can't represent it. This surfaces the same information
     * shape (what stage each scope has reached) without inventing a fake
     * global value.
     */
    private static function scope_summary() {
        $summary = array();
        foreach (ARNSMTCLARC_Scope_Registry::all() as $scope) {
            $flow = ARNSMTCLARC_State_Manager::get_flow($scope);
            $summary[$scope] = array(
                'scan_completed' => !empty($flow['scan_completed']),
                'preview_id' => sanitize_text_field($flow['preview_id'] ?? ''),
                'verify_id' => sanitize_text_field($flow['verify_id'] ?? ''),
                'cleanup_id' => sanitize_text_field($flow['cleanup_id'] ?? ''),
                'audit_id' => sanitize_text_field($flow['audit_id'] ?? ''),
            );
        }
        return $summary;
    }
}
