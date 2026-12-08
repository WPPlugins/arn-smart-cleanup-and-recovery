<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
if (!defined('ABSPATH')) { exit; }

/**
 * The physical `arnsmtclarc_snapshots.simulation_id` column name is
 * unchanged (see includes/storage/db/schema.php) - renaming a real DB
 * column for a naming preference would be pure churn. Only the outward
 * parameter name is `$verify_id`, translated to/from that column here,
 * same pattern as Verify_Repository itself.
 */
class ARNSMTCLARC_Snapshot_Repository {
    public static function insert($snapshot_id, $preview_id, $verify_id, array $summary, array $records, array $package) {
        global $wpdb;
        $table = $wpdb->prefix . 'arnsmtclarc_snapshots';
        $snapshot_id = sanitize_text_field($snapshot_id);
        $preview_id = sanitize_text_field($preview_id);
        $verify_id = sanitize_text_field($verify_id);
        $summary['snapshot_id'] = $snapshot_id;
        $summary['preview_id'] = $preview_id;
        $summary['verify_id'] = $verify_id;
        $inserted = $wpdb->insert($table, array(
            'snapshot_id' => $snapshot_id,
            'preview_id' => $preview_id,
            'simulation_id' => $verify_id,
            'cleanup_id' => sanitize_text_field($summary['cleanup_id'] ?? ''),
            'status' => sanitize_key($summary['status'] ?? 'snapshot_restorable'),
            'created_by' => get_current_user_id(),
            'site_url' => esc_url_raw(home_url()),
            'record_count' => absint($summary['record_count'] ?? count($records)),
            'estimated_restore_size' => absint($summary['estimated_restore_size'] ?? 0),
            'summary_json' => wp_json_encode($summary),
            'records_json' => wp_json_encode($records),
            'package_json' => wp_json_encode($package),
            'expires_at' => sanitize_text_field($summary['expires_at'] ?? gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS * 30)),
            'created_at' => current_time('mysql'),
        ), array('%s','%s','%s','%s','%s','%d','%s','%d','%d','%s','%s','%s','%s','%s'));
        if (!$inserted) {
            ARNSMTCLARC_Logger::error('snapshot_repository', 'Snapshot could not be inserted.', array('snapshot_id' => $snapshot_id, 'db_error' => $wpdb->last_error));
            return new WP_Error('arnsmtclarc_snapshot_insert_failed', __('Snapshot could not be saved to the database.', 'arn-smart-cleanup-and-recovery'));
        }
        return true;
    }
    public static function get($snapshot_id) {
        global $wpdb;
        $table = $wpdb->prefix . 'arnsmtclarc_snapshots';
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE snapshot_id = %s LIMIT 1", sanitize_text_field($snapshot_id)), ARRAY_A);
        return $row ? self::normalize($row) : array();
    }

    /**
     * Snapshots for the admin lists, newest first: every snapshot that has not
     * expired yet, and the newest expired ones up to $min rows. The Restore
     * Snapshot button is only in these lists, so a fixed limit left older
     * snapshots that were still within their 30 days impossible to restore.
     * The records and package of the snapshots are not read here.
     */
    public static function listing($min = 20) {
        global $wpdb;
        $table = $wpdb->prefix . 'arnsmtclarc_snapshots';
        $columns = 'id, snapshot_id, preview_id, simulation_id, cleanup_id, status, created_by, site_url, record_count, estimated_restore_size, expires_at, created_at';
        // expires_at is stored in UTC (Snapshot_Manager).
        $unexpired = $wpdb->get_results($wpdb->prepare("SELECT {$columns} FROM {$table} WHERE expires_at IS NULL OR expires_at > %s ORDER BY id DESC", gmdate('Y-m-d H:i:s')), ARRAY_A);
        $latest = $wpdb->get_results($wpdb->prepare("SELECT {$columns} FROM {$table} ORDER BY id DESC LIMIT %d", max(1, absint($min))), ARRAY_A);
        $rows = array();
        foreach (array_merge(is_array($unexpired) ? $unexpired : array(), is_array($latest) ? $latest : array()) as $row) {
            $rows[(int) $row['id']] = $row;
        }
        krsort($rows);
        return array_map(array(__CLASS__, 'normalize'), array_values($rows));
    }

    public static function latest_for_preview($preview_id) {
        global $wpdb;
        $table = $wpdb->prefix . 'arnsmtclarc_snapshots';
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE preview_id = %s ORDER BY id DESC LIMIT 1", sanitize_text_field($preview_id)), ARRAY_A);
        return $row ? self::normalize($row) : array();
    }
    public static function attach_cleanup($snapshot_id, $cleanup_id) {
        global $wpdb;
        $table = $wpdb->prefix . 'arnsmtclarc_snapshots';
        return $wpdb->update($table, array('cleanup_id' => sanitize_text_field($cleanup_id), 'status' => 'snapshot_restorable'), array('snapshot_id' => sanitize_text_field($snapshot_id)), array('%s','%s'), array('%s'));
    }
    public static function delete($snapshot_id) {
        global $wpdb;
        $snapshot_id = sanitize_text_field($snapshot_id);
        if ($snapshot_id === '') {
            return false;
        }
        $snapshot = self::get($snapshot_id);
        if (empty($snapshot) || !self::can_restore($snapshot)) {
            return new WP_Error('arnsmtclarc_snapshot_delete_denied', __('Snapshot not found or permission denied.', 'arn-smart-cleanup-and-recovery'));
        }
        return false !== $wpdb->delete($wpdb->prefix . 'arnsmtclarc_snapshots', array('snapshot_id' => $snapshot_id), array('%s'));
    }

    public static function can_restore(array $snapshot) {
        if (!current_user_can('manage_options')) {
            return false;
        }
        $site_url = esc_url_raw($snapshot['site_url'] ?? '');
        if ($site_url !== '' && untrailingslashit($site_url) !== untrailingslashit(home_url())) {
            return false;
        }
        $created_by = absint($snapshot['created_by'] ?? 0);
        if ($created_by > 0 && $created_by !== get_current_user_id() && !current_user_can('manage_network_options')) {
            return false;
        }
        return true;
    }

    public static function normalize(array $row) {
        $decode = static function ($json) { $decoded = !empty($json) ? json_decode($json, true) : array(); return is_array($decoded) ? $decoded : array(); };
        $status = sanitize_key($row['status'] ?? 'snapshot_restorable');
        if (!empty($row['expires_at']) && strtotime($row['expires_at']) && strtotime($row['expires_at']) < time()) { $status = 'snapshot_expired'; }
        return array(
            'snapshot_id' => sanitize_text_field($row['snapshot_id'] ?? ''),
            'preview_id' => sanitize_text_field($row['preview_id'] ?? ''),
            'verify_id' => sanitize_text_field($row['simulation_id'] ?? ''),
            'cleanup_id' => sanitize_text_field($row['cleanup_id'] ?? ''),
            'status' => $status,
            'created_by' => absint($row['created_by'] ?? 0),
            'site_url' => esc_url_raw($row['site_url'] ?? ''),
            'record_count' => absint($row['record_count'] ?? 0),
            'estimated_restore_size' => absint($row['estimated_restore_size'] ?? 0),
            'summary' => $decode($row['summary_json'] ?? ''),
            'records' => $decode($row['records_json'] ?? ''),
            'package' => $decode($row['package_json'] ?? ''),
            'expires_at' => sanitize_text_field($row['expires_at'] ?? ''),
            'created_at' => sanitize_text_field($row['created_at'] ?? ''),
        );
    }
}
