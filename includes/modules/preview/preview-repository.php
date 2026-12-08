<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
if (!defined('ABSPATH')) {
    exit;
}

/**
 * FIX applied while porting: `latest_by_scan_and_scope()` called
 * `ARNSMTCLARC_State_Manager::normalize_scope()` - a method that does not
 * exist on the new State_Manager (State_Manager owns setup/profile/flow
 * state, not scope normalization - that's `ARNSMTCLARC_Scope_Registry`'s
 * one job). Both call
 * sites now use `ARNSMTCLARC_Scope_Registry::normalize()` directly, no
 * guard needed since Scope_Registry is foundational and always loaded.
 */
class ARNSMTCLARC_Preview_Repository {
    public static function insert($preview_id, $scan_id, array $summary, array $items) {
        global $wpdb;

        $table = $wpdb->prefix . 'arnsmtclarc_previews';
        $preview_id = sanitize_text_field($preview_id);
        $scan_id = sanitize_text_field($scan_id);
        $summary['preview_id'] = $preview_id;
        $summary['scan_id'] = $scan_id;

        $summary_json = wp_json_encode($summary);
        $items_json = wp_json_encode($items);

        if (!is_string($summary_json) || !is_string($items_json)) {
            $error = function_exists('json_last_error_msg') ? json_last_error_msg() : 'json_encode_failed';
            ARNSMTCLARC_Logger::error('preview_repository', 'Preview JSON payload could not be encoded.', array(
                'preview_id' => $preview_id,
                'scan_id' => $scan_id,
                'json_error' => $error,
            ));

            return new WP_Error('arnsmtclarc_preview_json_failed', __('Preview payload could not be encoded for storage.', 'arn-smart-cleanup-and-recovery'));
        }

        $inserted = $wpdb->insert(
            $table,
            array(
                'preview_id' => $preview_id,
                'scan_id' => $scan_id,
                'status' => sanitize_key($summary['status'] ?? 'ready'),
                'item_count' => absint($summary['item_count'] ?? 0),
                'risk' => sanitize_key($summary['risk'] ?? 'low'),
                'confidence' => absint($summary['confidence'] ?? 0),
                'summary_json' => $summary_json,
                'items_json' => $items_json,
                'created_at' => current_time('mysql'),
            ),
            array('%s', '%s', '%s', '%d', '%s', '%d', '%s', '%s', '%s')
        );

        if (!$inserted) {
            ARNSMTCLARC_Logger::error('preview_repository', 'Preview could not be inserted.', array(
                'preview_id' => $preview_id,
                'scan_id' => $scan_id,
                'db_error' => $wpdb->last_error,
            ));

            return new WP_Error('arnsmtclarc_preview_insert_failed', __('Preview could not be saved to the database.', 'arn-smart-cleanup-and-recovery'));
        }

        return true;
    }

    public static function get($preview_id) {
        global $wpdb;

        $table = $wpdb->prefix . 'arnsmtclarc_previews';
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE preview_id = %s LIMIT 1",
                sanitize_text_field($preview_id)
            ),
            ARRAY_A
        );

        if (!$row) {
            return array();
        }

        return self::normalize($row);
    }

    public static function latest_by_scan($scan_id) {
        global $wpdb;

        $table = $wpdb->prefix . 'arnsmtclarc_previews';
        $row = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE scan_id = %s ORDER BY id DESC LIMIT 1",
                sanitize_text_field($scan_id)
            ),
            ARRAY_A
        );

        if (!$row) {
            return array();
        }

        return self::normalize($row);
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
            'preview_id' => sanitize_text_field($row['preview_id'] ?? ''),
            'scan_id' => sanitize_text_field($row['scan_id'] ?? ''),
            'status' => sanitize_key($row['status'] ?? 'ready'),
            'item_count' => absint($row['item_count'] ?? 0),
            'risk' => sanitize_key($row['risk'] ?? 'low'),
            'confidence' => absint($row['confidence'] ?? 0),
            'summary' => $summary,
            'items' => $items,
            'created_at' => sanitize_text_field($row['created_at'] ?? ''),
        );
    }
}
