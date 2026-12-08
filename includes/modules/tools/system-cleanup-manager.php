<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

/**
 * DB-truncation targets (locks/expired_locks/logs/reports/scan_history/
 * snapshots/backups/runtime) operate generically on real tables in
 * includes/storage/db/schema.php. The flow-related targets
 * (`flow_scope`/`flow_all`) reset each scope's flow via
 * `ARNSMTCLARC_State_Manager::reset_flow($scope)`, the real per-scope API -
 * there is no flat, single-flow state to reset here.
 */
class ARNSMTCLARC_System_Cleanup_Manager {
    public static function run($target, $scope = 'all') {
        if (!current_user_can('manage_options')) {
            return new WP_Error('arnsmtclarc_cleanup_permission', __('Permission denied.', 'arn-smart-cleanup-and-recovery'));
        }

        global $wpdb;
        $target = sanitize_key((string) $target);
        $scope = ARNSMTCLARC_Scope_Registry::normalize($scope);
        $result = array('target' => $target, 'scope' => $scope, 'deleted' => 0, 'message' => '');

        switch ($target) {
            case 'flow_scope':
                ARNSMTCLARC_State_Manager::reset_flow($scope);
                $result['deleted'] = 1;
                $result['message'] = sprintf(__('Flow state reset for %s.', 'arn-smart-cleanup-and-recovery'), ARNSMTCLARC_Scope_Registry::label($scope));
                break;
            case 'flow_all':
                $result['deleted'] = self::reset_all_flows();
                $result['message'] = __('All flow states were reset.', 'arn-smart-cleanup-and-recovery');
                break;
            case 'locks':
                $result['deleted'] = self::delete_from_table('arnsmtclarc_locks');
                $result['message'] = __('Queue and operation locks were cleared.', 'arn-smart-cleanup-and-recovery');
                break;
            case 'expired_locks':
                $table = $wpdb->prefix . 'arnsmtclarc_locks';
                $result['deleted'] = self::table_exists($table) ? (int) $wpdb->query($wpdb->prepare("DELETE FROM {$table} WHERE expires_at < %s", current_time('mysql'))) : 0;
                $result['message'] = __('Expired operation locks were cleared.', 'arn-smart-cleanup-and-recovery');
                break;
            case 'logs':
                $result['deleted'] = self::clear_logs();
                $result['message'] = __('Logs were cleared.', 'arn-smart-cleanup-and-recovery');
                break;
            case 'reports':
                $result['deleted'] = self::clear_reports();
                $result['message'] = __('Reports and report files were cleared.', 'arn-smart-cleanup-and-recovery');
                break;
            case 'scan_history':
                $result['deleted'] = self::clear_scan_history();
                $result['message'] = __('Scan history and scan-derived runtime records were cleared.', 'arn-smart-cleanup-and-recovery');
                break;
            case 'snapshots':
                $result['deleted'] = self::delete_from_table('arnsmtclarc_snapshots');
                $result['message'] = __('Snapshots and rollback records were cleared.', 'arn-smart-cleanup-and-recovery');
                break;
            case 'backups':
                $result['deleted'] = self::clear_backups();
                $result['message'] = __('Backups were deleted.', 'arn-smart-cleanup-and-recovery');
                break;
            case 'runtime':
                $result['deleted'] = self::clear_runtime_cache();
                $result['message'] = __('Temporary runtime cache was cleared.', 'arn-smart-cleanup-and-recovery');
                break;
            case 'all_runtime':
                $result['deleted'] = self::reset_all_flows();
                $result['deleted'] += self::delete_from_table('arnsmtclarc_locks');
                $result['deleted'] += self::clear_runtime_cache();
                $result['message'] = __('Runtime state, locks and temporary cache were cleared.', 'arn-smart-cleanup-and-recovery');
                break;
            default:
                return new WP_Error('arnsmtclarc_cleanup_unknown_target', __('Unknown cleanup target.', 'arn-smart-cleanup-and-recovery'));
        }

        ARNSMTCLARC_Logger::info('tools_cleanup', 'System cleanup target executed.', $result);

        return $result;
    }

    public static function stats() {
        return array(
            'logs' => self::count_table('arnsmtclarc_logs'),
            'reports' => self::count_table('arnsmtclarc_reports'),
            'snapshots' => self::count_table('arnsmtclarc_snapshots'),
            'backups' => self::count_table('arnsmtclarc_backups'),
            'scan_sessions' => self::count_table('arnsmtclarc_scan_sessions'),
            'scan_results' => self::count_table('arnsmtclarc_results'),
            'previews' => self::count_table('arnsmtclarc_previews'),
            'cleanups' => self::count_table('arnsmtclarc_cleanups'),
            'verifications' => self::count_table('arnsmtclarc_verifications'),
            'queue_jobs' => self::count_table('arnsmtclarc_queue_jobs'),
            'locks' => self::count_table('arnsmtclarc_locks'),
            'report_files' => self::count_files(self::reports_dir()),
        );
    }

    private static function reset_all_flows() {
        $scopes = ARNSMTCLARC_Scope_Registry::all();
        foreach ($scopes as $scope) {
            ARNSMTCLARC_State_Manager::reset_flow($scope);
        }
        return count($scopes);
    }

    private static function clear_logs() {
        $deleted = self::delete_from_table('arnsmtclarc_logs');
        delete_option(ARNSMTCLARC_Logger::FALLBACK_OPTION);
        delete_option(ARNSMTCLARC_Logger::SUPPRESSION_OPTION);
        foreach (ARNSMTCLARC_Logger::log_directories() as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            foreach (glob(trailingslashit($dir) . '*.jsonl') ?: array() as $file) {
                if (is_file($file)) {
                    wp_delete_file($file);
                    $deleted++;
                }
            }
        }
        return $deleted;
    }

    private static function clear_reports() {
        global $wpdb;
        $deleted = 0;
        $table = $wpdb->prefix . 'arnsmtclarc_reports';
        if (self::table_exists($table)) {
            $rows = $wpdb->get_results("SELECT file_path FROM {$table}", ARRAY_A);
            foreach ((array) $rows as $row) {
                if (!empty($row['file_path']) && file_exists($row['file_path'])) {
                    wp_delete_file($row['file_path']);
                    $deleted++;
                }
            }
            $deleted += self::delete_from_table('arnsmtclarc_reports');
        }
        self::remove_tree(self::reports_dir(), false);
        return $deleted;
    }

    /**
     * Truncates every scan-derived table AND resets all per-scope flows -
     * once scan/results/previews/cleanups/verifications are wiped, every
     * scope's flow (which points at ids in those now-gone tables) is stale
     * and must be reset too, not left dangling.
     */
    private static function clear_scan_history() {
        $deleted = 0;
        foreach (array(
            'arnsmtclarc_scan_sessions', 'arnsmtclarc_results', 'arnsmtclarc_suggestions',
            'arnsmtclarc_previews', 'arnsmtclarc_simulations', 'arnsmtclarc_cleanups', 'arnsmtclarc_verifications',
            'arnsmtclarc_health_scores', 'arnsmtclarc_advisor_issues', 'arnsmtclarc_history',
            'arnsmtclarc_notifications', 'arnsmtclarc_queue_jobs',
        ) as $table) {
            $deleted += self::delete_from_table($table);
        }
        self::reset_all_flows();
        return $deleted;
    }

    private static function clear_backups() {
        $deleted = 0;
        foreach (ARNSMTCLARC_Backup_Repository::latest(500) as $row) {
            // On a network, a site administrator's cleanup leaves the backups only a Super Admin may manage.
            if (!empty($row['backup_id']) && ARNSMTCLARC_Backup_Manager::current_user_can_manage_type($row['backup_type'] ?? '')) {
                $res = ARNSMTCLARC_Backup_Manager::delete($row['backup_id']);
                if (!is_wp_error($res)) {
                    $deleted++;
                }
            }
        }
        return $deleted;
    }

    private static function clear_runtime_cache() {
        $deleted = 0;
        foreach (array('arnsmtclarc_registry_store', 'arnsmtclarc_registry_cache', 'arnsmtclarc_backup_intelligence', 'arnsmtclarc_maintenance_center') as $option) {
            if (delete_option($option)) {
                $deleted++;
            }
        }
        return $deleted;
    }

    private static function delete_from_table($table_suffix) {
        global $wpdb;
        $table = $wpdb->prefix . sanitize_key($table_suffix);
        if (!self::table_exists($table)) {
            return 0;
        }
        $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
        $wpdb->query("TRUNCATE TABLE {$table}");
        return $count;
    }

    private static function count_table($table_suffix) {
        global $wpdb;
        $table = $wpdb->prefix . sanitize_key($table_suffix);
        if (!self::table_exists($table)) {
            return 0;
        }
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
    }

    private static function table_exists($table) {
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
    }

    private static function reports_dir() {
        $upload = wp_upload_dir(null, false);
        return !empty($upload['basedir']) ? trailingslashit($upload['basedir']) . 'arnsmtclarc/reports/' : '';
    }

    private static function count_files($dir) {
        if (!$dir || !is_dir($dir)) {
            return 0;
        }
        $count = 0;
        foreach (glob(trailingslashit($dir) . '*') ?: array() as $file) {
            if (is_file($file)) {
                $count++;
            }
        }
        return $count;
    }

    private static function remove_tree($dir, $remove_root = true) {
        if (!$dir || !file_exists($dir)) {
            return;
        }
        if (is_file($dir)) {
            wp_delete_file($dir);
            return;
        }
        foreach (scandir($dir) ?: array() as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            self::remove_tree(trailingslashit($dir) . $item, true);
        }
        // Only an emptied folder is removed (as in Backup_Storage): a file that could not be
        // deleted keeps its folder, with no writability check and no silenced rmdir().
        if ($remove_root) {
            $entries = scandir($dir);
            if ($entries !== false && count($entries) === 2) {
                rmdir($dir);
            }
        }
    }
}
