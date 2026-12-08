<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
if (!defined('ABSPATH')) {
    exit;
}

/**
 * The physical `arnsmtclarc_verifications.verify_id` column is unchanged
 * (see includes/storage/db/schema.php) - only the outward parameter name
 * is `$audit_id` now.
 */
class ARNSMTCLARC_Audit_Repository {
    public static function insert($audit_id, $cleanup_id, $preview_id, $scan_id, array $summary, array $items) {
        global $wpdb;

        $table = $wpdb->prefix . 'arnsmtclarc_verifications';

        $inserted = $wpdb->insert(
            $table,
            array(
                'verify_id' => sanitize_text_field($audit_id),
                'cleanup_id' => sanitize_text_field($cleanup_id),
                'preview_id' => sanitize_text_field($preview_id),
                'scan_id' => sanitize_text_field($scan_id),
                'status' => sanitize_key($summary['status'] ?? 'audited'),
                'checked_count' => absint($summary['checked_count'] ?? 0),
                'verified_count' => absint($summary['verified_count'] ?? 0),
                'remaining_count' => absint($summary['remaining_count'] ?? 0),
                'skipped_count' => absint($summary['skipped_count'] ?? 0),
                'failed_count' => absint($summary['failed_count'] ?? 0),
                'summary_json' => wp_json_encode($summary),
                'items_json' => wp_json_encode($items),
                'created_at' => current_time('mysql'),
            ),
            array('%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s')
        );

        if (!$inserted) {
            ARNSMTCLARC_Logger::error('audit_repository', 'Audit could not be inserted.', array('audit_id' => $audit_id, 'db_error' => $wpdb->last_error));
        }

        return (bool) $inserted;
    }

    public static function latest_by_cleanup($cleanup_id) {
        global $wpdb;

        $table = $wpdb->prefix . 'arnsmtclarc_verifications';
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE cleanup_id = %s ORDER BY id DESC LIMIT 1",
                sanitize_text_field($cleanup_id)
            ),
            ARRAY_A
        );

        return $row ? self::normalize($row) : array();
    }

    public static function normalize(array $row) {
        $summary = array();
        $items = array();

        if (!empty($row['summary_json'])) {
            $decoded = json_decode($row['summary_json'], true);
            $summary = is_array($decoded) ? $decoded : array();
        }

        if (!empty($row['items_json'])) {
            $decoded = json_decode($row['items_json'], true);
            $items = is_array($decoded) ? $decoded : array();
        }

        return array(
            'audit_id' => sanitize_text_field($row['verify_id'] ?? ''),
            'cleanup_id' => sanitize_text_field($row['cleanup_id'] ?? ''),
            'preview_id' => sanitize_text_field($row['preview_id'] ?? ''),
            'scan_id' => sanitize_text_field($row['scan_id'] ?? ''),
            'status' => sanitize_key($row['status'] ?? ''),
            'checked_count' => absint($row['checked_count'] ?? 0),
            'verified_count' => absint($row['verified_count'] ?? 0),
            'remaining_count' => absint($row['remaining_count'] ?? 0),
            'skipped_count' => absint($row['skipped_count'] ?? 0),
            'failed_count' => absint($row['failed_count'] ?? 0),
            'summary' => $summary,
            'items' => $items,
            'created_at' => sanitize_text_field($row['created_at'] ?? ''),
        );
    }
}
