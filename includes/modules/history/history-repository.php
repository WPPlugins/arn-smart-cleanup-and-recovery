<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.WP.I18n.MissingTranslatorsComment, WordPress.WP.I18n.UnorderedPlaceholdersText
if (!defined('ABSPATH')) { exit; }

/**
 * Pure $wpdb CRUD + aggregation against arnsmtclarc_history (see
 * includes/storage/db/schema.php).
 */
class ARNSMTCLARC_History_Repository {
    public static function add($event_type, $reference_id = '', array $payload = array()) {
        global $wpdb;
        $event_type = sanitize_key($event_type);
        $reference_id = sanitize_text_field($reference_id);
        $payload = self::normalize_payload($event_type, $reference_id, $payload);

        $wpdb->insert($wpdb->prefix . 'arnsmtclarc_history', array(
            'event_type' => $event_type,
            'reference_id' => $reference_id,
            'payload_json' => wp_json_encode($payload),
            'created_at' => current_time('mysql'),
        ), array('%s','%s','%s','%s'));
    }

    public static function latest($limit = 20) {
        global $wpdb;
        $table = $wpdb->prefix . 'arnsmtclarc_history';
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", absint($limit)), ARRAY_A);
        return self::normalize_rows($rows);
    }

    public static function by_event($event_type, $limit = 20) {
        global $wpdb;
        $table = $wpdb->prefix . 'arnsmtclarc_history';
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table} WHERE event_type = %s ORDER BY id DESC LIMIT %d",
            sanitize_key($event_type),
            absint($limit)
        ), ARRAY_A);
        return self::normalize_rows($rows);
    }

    public static function since($days = 30, $limit = 500) {
        global $wpdb;
        $table = $wpdb->prefix . 'arnsmtclarc_history';
        $days = max(1, absint($days));
        $limit = max(1, absint($limit));
        $from = gmdate('Y-m-d H:i:s', current_time('timestamp', true) - ($days * DAY_IN_SECONDS));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM {$table} WHERE created_at >= %s ORDER BY id DESC LIMIT %d",
            get_date_from_gmt($from),
            $limit
        ), ARRAY_A);
        return self::normalize_rows($rows);
    }

    public static function event_counts($days = 30) {
        global $wpdb;
        $table = $wpdb->prefix . 'arnsmtclarc_history';
        $days = max(1, absint($days));
        $from = gmdate('Y-m-d H:i:s', current_time('timestamp', true) - ($days * DAY_IN_SECONDS));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT event_type, COUNT(*) AS total FROM {$table} WHERE created_at >= %s GROUP BY event_type ORDER BY total DESC",
            get_date_from_gmt($from)
        ), ARRAY_A);
        $counts = array();
        foreach ((array) $rows as $row) {
            $counts[$row['event_type']] = (int) $row['total'];
        }
        return $counts;
    }

    public static function stats($days = 30) {
        $counts = self::event_counts($days);
        $latest = self::latest(1);
        return array(
            'days' => max(1, absint($days)),
            'total_events' => array_sum($counts),
            'scan_count' => (int) ($counts['scan_completed'] ?? 0),
            'cleanup_count' => (int) ($counts['cleanup_completed'] ?? 0),
            'verify_count' => (int) ($counts['verify_completed'] ?? 0),
            'backup_count' => (int) (($counts['backup_completed'] ?? 0) + ($counts['restore_completed'] ?? 0)),
            'report_count' => (int) ($counts['report_exported'] ?? 0),
            'failed_count' => self::sum_matching($counts, array('failed', 'error')),
            'latest_event' => !empty($latest[0]) ? $latest[0] : array(),
            'event_counts' => $counts,
        );
    }

    private static function normalize_payload($event_type, $reference_id, array $payload) {
        if (empty($payload['summary'])) {
            $payload['summary'] = self::build_summary($event_type, $reference_id, $payload);
        }
        if (empty($payload['event_group'])) {
            $payload['event_group'] = self::event_group($event_type);
        }
        return $payload;
    }

    private static function normalize_rows($rows) {
        $normalized = array();
        foreach ((array) $rows as $row) {
            $payload = array();
            if (!empty($row['payload_json'])) {
                $decoded = json_decode((string) $row['payload_json'], true);
                if (is_array($decoded)) {
                    $payload = $decoded;
                }
            }
            $row['payload'] = $payload;
            $row['summary'] = !empty($payload['summary']) ? (string) $payload['summary'] : self::build_summary((string) ($row['event_type'] ?? ''), (string) ($row['reference_id'] ?? ''), $payload);
            $row['event_group'] = !empty($payload['event_group']) ? (string) $payload['event_group'] : self::event_group((string) ($row['event_type'] ?? ''));
            $normalized[] = $row;
        }
        return $normalized;
    }

    private static function build_summary($event_type, $reference_id, array $payload) {
        switch ($event_type) {
            case 'scan_completed':
                $items = 0;
                if (!empty($payload['totals']) && is_array($payload['totals'])) {
                    $items = (int) ($payload['totals']['items'] ?? array_sum(array_map('intval', $payload['totals'])));
                }
                return sprintf(__('Scan completed with %d detected items.', 'arn-smart-cleanup-and-recovery'), $items);
            case 'cleanup_completed':
                $cleanup = isset($payload['cleanup']) && is_array($payload['cleanup']) ? $payload['cleanup'] : $payload;
                return sprintf(__('Cleanup completed: %d deleted, %d skipped.', 'arn-smart-cleanup-and-recovery'), (int) ($cleanup['deleted_count'] ?? 0), (int) ($cleanup['skipped_count'] ?? 0));
            case 'verify_completed':
                return sprintf(__('Verification completed: %d remaining items.', 'arn-smart-cleanup-and-recovery'), (int) ($payload['remaining_count'] ?? 0));
            case 'backup_completed':
                return __('Backup completed and recorded.', 'arn-smart-cleanup-and-recovery');
            case 'restore_completed':
                return __('Restore completed successfully.', 'arn-smart-cleanup-and-recovery');
            case 'report_exported':
                return __('Report exported.', 'arn-smart-cleanup-and-recovery');
            case 'maintenance_center_refreshed':
                return __('Maintenance intelligence refreshed.', 'arn-smart-cleanup-and-recovery');
        }
        return $reference_id !== '' ? sprintf(__('%1$s event recorded for %2$s.', 'arn-smart-cleanup-and-recovery'), $event_type, $reference_id) : sprintf(__('%s event recorded.', 'arn-smart-cleanup-and-recovery'), $event_type);
    }

    private static function event_group($event_type) {
        $event_type = (string) $event_type;
        if (strpos($event_type, 'scan') !== false) { return 'scan'; }
        if (strpos($event_type, 'cleanup') !== false) { return 'cleanup'; }
        if (strpos($event_type, 'verify') !== false) { return 'verify'; }
        if (strpos($event_type, 'backup') !== false || strpos($event_type, 'restore') !== false) { return 'backup'; }
        if (strpos($event_type, 'report') !== false || strpos($event_type, 'export') !== false) { return 'report'; }
        if (strpos($event_type, 'auto') !== false) { return 'automation'; }
        return 'system';
    }

    private static function sum_matching(array $counts, array $needles) {
        $total = 0;
        foreach ($counts as $key => $count) {
            foreach ($needles as $needle) {
                if (strpos((string) $key, $needle) !== false) {
                    $total += (int) $count;
                    break;
                }
            }
        }
        return $total;
    }

}
