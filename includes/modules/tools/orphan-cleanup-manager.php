<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter -- table names are $wpdb->prefix or core table properties plus fixed literals, and every value goes through $wpdb->prepare()
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
if (!defined('ABSPATH')) { exit; }

/**
 * Retention pass over `arnsmtclarc_queue_jobs`, `arnsmtclarc_suggestions`,
 * `arnsmtclarc_scan_sessions`, `arnsmtclarc_previews`, `arnsmtclarc_simulations`.
 */
class ARNSMTCLARC_Orphan_Cleanup_Manager {
    public static function run_retention_pass() {
        $deleted = array(
            'expired_locks' => self::delete_expired_locks(),
            'stale_queue_jobs' => self::mark_stale_queue_jobs(),
            'orphan_suggestions' => self::delete_orphan_suggestions(),
            'expired_previews' => self::delete_expired_previews(),
        );
        if (array_sum(array_map('absint', $deleted)) > 0) {
            ARNSMTCLARC_Logger::info('orphan_cleanup', 'Retention cleanup completed.', $deleted);
        }
        return $deleted;
    }

    private static function delete_expired_locks() {
        return (int) ARNSMTCLARC_Queue_Lock_Manager::release_expired();
    }

    private static function mark_stale_queue_jobs() {
        global $wpdb;
        $table = $wpdb->prefix . 'arnsmtclarc_queue_jobs';
        if (!self::table_exists($table)) { return 0; }
        $threshold = gmdate('Y-m-d H:i:s', current_time('timestamp') - HOUR_IN_SECONDS);
        return (int) $wpdb->query($wpdb->prepare("UPDATE {$table} SET status = %s, last_error = %s, updated_at = %s WHERE status = %s AND updated_at < %s", 'failed', 'Job marked stale by retention pass.', current_time('mysql'), 'running', $threshold));
    }

    private static function delete_orphan_suggestions() {
        global $wpdb;
        $suggestions = $wpdb->prefix . 'arnsmtclarc_suggestions';
        $sessions = $wpdb->prefix . 'arnsmtclarc_scan_sessions';
        if (!self::table_exists($suggestions) || !self::table_exists($sessions)) { return 0; }
        return (int) $wpdb->query("DELETE s FROM {$suggestions} s LEFT JOIN {$sessions} ss ON ss.scan_id = s.scan_id WHERE ss.scan_id IS NULL");
    }

    private static function delete_expired_previews() {
        global $wpdb;
        $previews = $wpdb->prefix . 'arnsmtclarc_previews';
        $simulations = $wpdb->prefix . 'arnsmtclarc_simulations';
        if (!self::table_exists($previews) || !self::table_exists($simulations)) { return 0; }
        $expired = $wpdb->get_col($wpdb->prepare("SELECT preview_id FROM {$simulations} WHERE expires_at IS NOT NULL AND expires_at < %s", current_time('mysql')));
        if (empty($expired)) { return 0; }
        $deleted = 0;
        foreach ($expired as $preview_id) {
            $deleted += (int) $wpdb->delete($previews, array('preview_id' => sanitize_text_field($preview_id)), array('%s'));
        }
        return $deleted;
    }

    private static function table_exists($table) {
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
    }
}
