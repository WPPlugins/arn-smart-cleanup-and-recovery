<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
if (!defined('ABSPATH')) {
    exit;
}

/**
 * ARNSMTCLARC_Schema and ARNSMTCLARC_Logger are hard dependencies here -
 * no class_exists() guard, per the "no silent class_exists skip" rule.
 */
class ARNSMTCLARC_Log_Repository {
    public static function latest($limit = 20) {
        global $wpdb;

        $limit = max(1, min(100, absint($limit)));
        $rows = array();

        if (isset($wpdb) && is_object($wpdb)) {
            $table = $wpdb->prefix . 'arnsmtclarc_logs';
            $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));

            if ($exists !== $table) {
                ARNSMTCLARC_Schema::create_tables();
                $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));
            }

            if ($exists === $table) {
                $db_rows = $wpdb->get_results(
                    $wpdb->prepare("SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", $limit),
                    ARRAY_A
                );

                if (is_array($db_rows)) {
                    $rows = array_merge($rows, $db_rows);
                }
            }
        }

        $rows = array_merge($rows, ARNSMTCLARC_Logger::fallback_rows());
        $rows = array_merge($rows, ARNSMTCLARC_Logger::file_rows($limit));

        if (empty($rows)) {
            return array();
        }

        usort($rows, function ($a, $b) {
            return strcmp((string) ($b['created_at'] ?? ''), (string) ($a['created_at'] ?? ''));
        });

        $rows = array_slice($rows, 0, $limit);

        return array_map(array(__CLASS__, 'normalize'), $rows);
    }

    public static function normalize(array $row) {
        $context = array();

        if (!empty($row['context_json'])) {
            $decoded = json_decode($row['context_json'], true);
            $context = is_array($decoded) ? $decoded : array();
        }

        if (!empty($row['fallback_reason'])) {
            $context['fallback_reason'] = sanitize_key($row['fallback_reason']);
        }

        if (!empty($row['db_error'])) {
            $context['db_error'] = sanitize_text_field($row['db_error']);
        }

        if (!empty($row['log_file'])) {
            $context['log_file'] = sanitize_text_field($row['log_file']);
        }

        return array(
            'id' => absint($row['id'] ?? 0),
            'level' => sanitize_text_field($row['level'] ?? ''),
            'source' => sanitize_text_field($row['source'] ?? ''),
            'message' => sanitize_textarea_field($row['message'] ?? ''),
            'context' => $context,
            'created_at' => sanitize_text_field($row['created_at'] ?? ''),
        );
    }
}
