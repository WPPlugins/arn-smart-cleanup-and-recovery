<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
if (!defined('ABSPATH')) { exit; }

/**
 * Pure $wpdb CRUD against arnsmtclarc_notifications (see includes/storage/db/schema.php).
 */
class ARNSMTCLARC_Notification_Repository {
    public static function store($event, $severity, $title, $message, array $payload, $status = 'stored') {
        global $wpdb;

        $event = sanitize_key($event);
        $severity = sanitize_key($severity ?: 'info');
        $status = sanitize_key($status ?: 'stored');

        $wpdb->insert($wpdb->prefix . 'arnsmtclarc_notifications', array(
            'event_type' => $event,
            'severity' => $severity,
            'title' => sanitize_text_field($title),
            'message' => sanitize_textarea_field($message),
            'payload_json' => wp_json_encode($payload),
            'status' => $status,
            'created_at' => current_time('mysql'),
        ), array('%s','%s','%s','%s','%s','%s','%s'));

        return (int) $wpdb->insert_id;
    }

    public static function latest($limit = 20) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}arnsmtclarc_notifications ORDER BY id DESC LIMIT %d", absint($limit)), ARRAY_A);
    }

    public static function update_status($id, $status, array $delivery_report = array()) {
        global $wpdb;
        $row = self::get($id);
        $payload = array();
        if (!empty($row['payload_json'])) {
            $decoded = json_decode($row['payload_json'], true);
            $payload = is_array($decoded) ? $decoded : array();
        }
        $payload['delivery_report'] = $delivery_report;
        $payload['delivered_at'] = current_time('mysql');

        return (bool) $wpdb->update(
            $wpdb->prefix . 'arnsmtclarc_notifications',
            array('status' => sanitize_key($status), 'payload_json' => wp_json_encode($payload)),
            array('id' => absint($id)),
            array('%s','%s'),
            array('%d')
        );
    }

    public static function get($id) {
        global $wpdb;
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}arnsmtclarc_notifications WHERE id = %d", absint($id)), ARRAY_A);
    }

    public static function stats() {
        global $wpdb;
        $rows = $wpdb->get_results("SELECT status, severity, COUNT(*) AS total FROM {$wpdb->prefix}arnsmtclarc_notifications GROUP BY status, severity", ARRAY_A);
        $stats = array('total' => 0, 'sent' => 0, 'failed' => 0, 'stored' => 0, 'critical' => 0, 'high' => 0);
        foreach ((array) $rows as $row) {
            $total = (int) ($row['total'] ?? 0);
            $stats['total'] += $total;
            $status = sanitize_key($row['status'] ?? 'stored');
            $severity = sanitize_key($row['severity'] ?? 'info');
            if (isset($stats[$status])) { $stats[$status] += $total; }
            if (isset($stats[$severity])) { $stats[$severity] += $total; }
        }
        return $stats;
    }
}
