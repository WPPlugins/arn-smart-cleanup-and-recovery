<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- this is a database maintenance tool: it reads core and its own tables directly by design, and results are point-in-time so they are intentionally not cached
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter -- table names are $wpdb->prefix or core table properties plus fixed literals, and every value goes through $wpdb->prepare()
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Pure $wpdb CRUD against the arnsmtclarc_results table (see
 * includes/storage/db/schema.php) plus a normalizer that turns raw DB rows
 * into the display shape admin pages read (item_id/label/risk/confidence/
 * protection_status/cleanup_eligibility/etc.).
 */
class ARNSMTCLARC_Result_Repository {
    public static function insert($scan_id, array $item) {
        global $wpdb;

        $table = $wpdb->prefix . 'arnsmtclarc_results';
        $payload = isset($item['payload']) && is_array($item['payload']) ? $item['payload'] : array();

        $inserted = $wpdb->insert(
            $table,
            array(
                'scan_id' => sanitize_text_field($scan_id),
                'module' => sanitize_key($item['module'] ?? 'core'),
                'item_type' => sanitize_key($item['item_type'] ?? 'result'),
                'item_key' => sanitize_text_field($item['item_key'] ?? uniqid('item_', true)),
                'severity' => sanitize_key($item['severity'] ?? 'info'),
                'risk' => sanitize_key($item['risk'] ?? 'low'),
                'confidence' => absint($item['confidence'] ?? 100),
                'payload_json' => wp_json_encode($payload),
                'created_at' => current_time('mysql'),
            ),
            array('%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%s')
        );

        if (!$inserted) {
            ARNSMTCLARC_Logger::error('result_repository', 'Failed to insert scan result.', array('scan_id' => $scan_id, 'item' => $item));
        }

        return (bool) $inserted;
    }

    public static function get_by_scan($scan_id, $limit = 100) {
        global $wpdb;

        $table = $wpdb->prefix . 'arnsmtclarc_results';

        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table} WHERE scan_id = %s ORDER BY id ASC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                sanitize_text_field($scan_id),
                absint($limit)
            ),
            ARRAY_A
        );
    }

    public static function count_by_scan($scan_id) {
        global $wpdb;

        $table = $wpdb->prefix . 'arnsmtclarc_results';

        return (int) $wpdb->get_var(
            $wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE scan_id = %s", sanitize_text_field($scan_id)) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        );
    }

    public static function count_by_scan_and_severity($scan_id) {
        global $wpdb;

        $table = $wpdb->prefix . 'arnsmtclarc_results';
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT severity, COUNT(*) AS total FROM {$table} WHERE scan_id = %s GROUP BY severity", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                sanitize_text_field($scan_id)
            ),
            ARRAY_A
        );

        $totals = array(
            'items' => 0,
            'critical' => 0,
            'high' => 0,
            'medium' => 0,
            'warning' => 0,
            'low' => 0,
            'info' => 0,
        );

        foreach ($rows as $row) {
            $severity = sanitize_key($row['severity']);
            $count = (int) $row['total'];
            $totals['items'] += $count;

            if (isset($totals[$severity])) {
                $totals[$severity] = $count;
            }
        }

        return $totals;
    }

    public static function normalize_items_for_display(array $rows) {
        $items = array();

        foreach ($rows as $row) {
            $payload = array();

            if (!empty($row['payload_json'])) {
                $decoded = json_decode($row['payload_json'], true);

                if (is_array($decoded)) {
                    $payload = $decoded;
                }
            }

            $module = sanitize_key($row['module'] ?? 'wordpress');
            $type = sanitize_key($row['item_type'] ?? ($payload['type'] ?? 'result'));
            $item_key = sanitize_text_field($row['item_key'] ?? ($payload['item_key'] ?? ''));
            $row_id = absint($row['id'] ?? 0);
            $item_id = sanitize_text_field($payload['item_id'] ?? ($item_key !== '' ? $module . ':' . $type . ':' . $item_key : $module . ':' . $type . ':' . $row_id));
            $label = sanitize_text_field($payload['label'] ?? ($payload['title'] ?? ($item_key !== '' ? $item_key : __('Detected item', 'arn-smart-cleanup-and-recovery'))));
            $risk = sanitize_key($row['risk'] ?? ($payload['risk'] ?? 'low'));
            $confidence = absint($row['confidence'] ?? ($payload['confidence'] ?? 0));
            $protection_status = sanitize_key($payload['protection_status'] ?? ($payload['protected'] ?? false ? 'protected' : 'unprotected'));
            $relation_status = sanitize_key($payload['relation_status'] ?? 'unchecked');
            $cleanup_eligibility = sanitize_key($payload['cleanup_eligibility'] ?? (!empty($payload['deletable']) ? 'eligible' : 'review_required'));
            $review_reason = sanitize_text_field($payload['review_reason'] ?? ($payload['safety_reason'] ?? ($payload['description'] ?? '')));

            $items[] = array(
                'id' => $row_id,
                'item_id' => $item_id,
                'module' => $module,
                'type' => $type,
                'item_type' => $type,
                'item_key' => $item_key,
                'label' => $label,
                'title' => sanitize_text_field($payload['title'] ?? $label),
                'description' => sanitize_textarea_field($payload['description'] ?? ''),
                'owner' => sanitize_text_field($payload['owner'] ?? ($payload['plugin_owner'] ?? ($payload['source'] ?? 'wordpress'))),
                'risk' => $risk,
                'confidence' => $confidence,
                'protection_status' => $protection_status,
                'relation_status' => $relation_status,
                'cleanup_eligibility' => $cleanup_eligibility,
                'review_reason' => $review_reason,
                'severity' => sanitize_key($row['severity'] ?? 'info'),
                'post_id' => isset($payload['post_id']) ? absint($payload['post_id']) : 0,
                'post_parent' => isset($payload['post_parent']) ? absint($payload['post_parent']) : 0,
                'post_type' => isset($payload['post_type']) ? sanitize_key($payload['post_type']) : '',
                'option_name' => isset($payload['option_name']) ? sanitize_text_field($payload['option_name']) : '',
                'modified_gmt' => isset($payload['modified_gmt']) ? sanitize_text_field($payload['modified_gmt']) : '',
                'expired_at' => isset($payload['expired_at']) ? sanitize_text_field($payload['expired_at']) : '',
                'path' => isset($payload['path']) ? sanitize_text_field($payload['path']) : '',
                'bytes' => isset($payload['bytes']) ? absint($payload['bytes']) : 0,
                'classification' => isset($payload['classification']) ? sanitize_key($payload['classification']) : '',
                'cleanup_mode' => isset($payload['cleanup_mode']) ? sanitize_key($payload['cleanup_mode']) : '',
                'meta_id' => isset($payload['meta_id']) ? absint($payload['meta_id']) : 0,
                'meta_key' => isset($payload['meta_key']) ? sanitize_text_field($payload['meta_key']) : '', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- an array key of a display row, not a meta query
                'table' => isset($payload['table']) ? sanitize_text_field($payload['table']) : '',
                'deletable' => !empty($payload['deletable']),
            );
        }

        return $items;
    }
}
