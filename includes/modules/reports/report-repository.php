<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
if (!defined('ABSPATH')) { exit; }

class ARNSMTCLARC_Report_Repository {
    public static function store($type, array $payload) {
        global $wpdb;
        $upload = wp_upload_dir();
        $dir = trailingslashit($upload['basedir']) . 'arnsmtclarc/reports/';
        if (!wp_mkdir_p($dir)) { return new WP_Error('report_dir_failed', __('Report directory could not be created.', 'arn-smart-cleanup-and-recovery')); }
        $report_id = 'rep_' . wp_generate_password(18, false, false);
        $ext = strpos($type, 'csv') !== false ? 'csv' : 'json';
        $file = $dir . $report_id . '.' . $ext;
        $content = $ext === 'csv' ? self::to_csv($payload) : wp_json_encode($payload, JSON_PRETTY_PRINT);
        if (!file_put_contents($file, $content)) { return new WP_Error('report_write_failed', __('Report file could not be written.', 'arn-smart-cleanup-and-recovery')); }
        $url = trailingslashit($upload['baseurl']) . 'arnsmtclarc/reports/' . basename($file);
        $wpdb->insert($wpdb->prefix . 'arnsmtclarc_reports', array(
            'report_id' => $report_id,
            'report_type' => sanitize_key($type),
            'file_path' => $file,
            'file_url' => esc_url_raw($url),
            'payload_json' => wp_json_encode($payload),
            'created_at' => current_time('mysql'),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS),
        ), array('%s','%s','%s','%s','%s','%s','%s'));
        return array('report_id' => $report_id, 'type' => $type, 'file_url' => $url, 'file_path' => $file, 'created_at' => current_time('mysql'));
    }
    public static function latest($limit = 20) {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}arnsmtclarc_reports ORDER BY id DESC LIMIT %d", absint($limit)), ARRAY_A);
    }
    private static function to_csv(array $payload) {
        $lines = array('key,value');
        foreach ($payload as $key => $value) { $lines[] = $key . ',"' . str_replace('"', '""', is_scalar($value) ? (string)$value : wp_json_encode($value)) . '"'; }
        return implode("\n", $lines);
    }
}
