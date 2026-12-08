<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
if (!defined('ABSPATH')) { exit; }

class ARNSMTCLARC_Cleanup_Repository {
    public static function insert($cleanup_id, $preview_id, $scan_id, array $summary, array $items) {
        global $wpdb;
        $table = $wpdb->prefix . 'arnsmtclarc_cleanups';
        $cleanup_id = sanitize_text_field($cleanup_id);
        $summary['cleanup_id'] = $cleanup_id;
        $inserted = $wpdb->insert($table, array(
            'cleanup_id' => $cleanup_id,
            'preview_id' => sanitize_text_field($preview_id),
            'scan_id' => sanitize_text_field($scan_id),
            'status' => sanitize_key($summary['status'] ?? 'cleanup_completed'),
            'item_count' => absint($summary['item_count'] ?? count($items)),
            'deleted_count' => absint($summary['deleted_count'] ?? 0),
            'skipped_count' => absint($summary['skipped_count'] ?? 0),
            'failed_count' => absint($summary['failed_count'] ?? 0),
            'summary_json' => wp_json_encode($summary),
            'items_json' => wp_json_encode($items),
            'created_at' => current_time('mysql'),
        ), array('%s','%s','%s','%s','%d','%d','%d','%d','%s','%s','%s'));
        if (!$inserted) {
            ARNSMTCLARC_Logger::error('cleanup_repository', 'Cleanup record could not be inserted.', array('cleanup_id' => $cleanup_id, 'db_error' => $wpdb->last_error));
            return new WP_Error('arnsmtclarc_cleanup_insert_failed', __('Cleanup result could not be saved to the database.', 'arn-smart-cleanup-and-recovery'));
        }
        return true;
    }

    public static function get($cleanup_id) {
        global $wpdb;
        $table = $wpdb->prefix . 'arnsmtclarc_cleanups';
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE cleanup_id = %s LIMIT 1", sanitize_text_field($cleanup_id)), ARRAY_A);
        return $row ? self::normalize($row) : array();
    }

    public static function latest_by_scan($scan_id) {
        global $wpdb;
        $table = $wpdb->prefix . 'arnsmtclarc_cleanups';
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE scan_id = %s ORDER BY id DESC LIMIT 1", sanitize_text_field($scan_id)), ARRAY_A);
        return $row ? self::normalize($row) : array();
    }

    public static function normalize(array $row) {
        $decode = static function ($json) { $decoded = !empty($json) ? json_decode($json, true) : array(); return is_array($decoded) ? $decoded : array(); };
        return array(
            'cleanup_id' => sanitize_text_field($row['cleanup_id'] ?? ''),
            'preview_id' => sanitize_text_field($row['preview_id'] ?? ''),
            'scan_id' => sanitize_text_field($row['scan_id'] ?? ''),
            'status' => sanitize_key($row['status'] ?? ''),
            'item_count' => absint($row['item_count'] ?? 0),
            'deleted_count' => absint($row['deleted_count'] ?? 0),
            'skipped_count' => absint($row['skipped_count'] ?? 0),
            'failed_count' => absint($row['failed_count'] ?? 0),
            'summary' => $decode($row['summary_json'] ?? ''),
            'items' => $decode($row['items_json'] ?? ''),
            'created_at' => sanitize_text_field($row['created_at'] ?? ''),
        );
    }
}
