<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Backup_Repository {
    public static function table() {
        global $wpdb;
        return $wpdb->prefix . 'arnsmtclarc_backups';
    }

    public static function insert($data) {
        global $wpdb;
        $defaults = array(
            'backup_id' => '',
            'backup_type' => 'full',
            'status' => 'pending',
            'storage' => 'local',
            'file_path' => '',
            'file_url' => '',
            'manifest_json' => '{}',
            'size_bytes' => 0,
            'checksum' => '',
            'restore_ready' => 0,
            'created_at' => current_time('mysql'),
            'completed_at' => null,
            'expires_at' => null,
        );
        $data = wp_parse_args($data, $defaults);
        $wpdb->insert(self::table(), $data, array('%s','%s','%s','%s','%s','%s','%s','%d','%s','%d','%s','%s','%s'));
        return $wpdb->insert_id;
    }

    public static function update_by_backup_id($backup_id, $data) {
        global $wpdb;
        return $wpdb->update(self::table(), $data, array('backup_id' => sanitize_text_field($backup_id)));
    }

    // backup_id is mixed-case (wp_generate_password()) - sanitize_text_field(),
    // not sanitize_key() (which would lowercase it before the WHERE clause).
    public static function get($backup_id) {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE backup_id = %s LIMIT 1', sanitize_text_field($backup_id)), ARRAY_A);
        if (!$row) {
            return null;
        }
        $row['manifest'] = json_decode($row['manifest_json'] ?: '{}', true);
        if (!is_array($row['manifest'])) {
            $row['manifest'] = array();
        }
        return $row;
    }

    public static function latest($limit = 20) {
        global $wpdb;
        $limit = max(1, min(100, (int) $limit));
        $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . self::table() . ' ORDER BY id DESC LIMIT %d', $limit), ARRAY_A);
        return self::with_manifest($rows);
    }

    /**
     * Every backup, newest first. The Backup & Restore lists and the retention
     * policy read them all: "Retention count" keeps up to 50 completed backups
     * besides the failed ones, so a fixed limit hid older backups that could
     * still be restored, downloaded or deleted, and retention never trimmed them.
     * Retention keeps the table small.
     */
    public static function all() {
        global $wpdb;
        $rows = $wpdb->get_results('SELECT * FROM ' . self::table() . ' ORDER BY id DESC', ARRAY_A);
        return self::with_manifest($rows);
    }

    /** Adds each row's decoded manifest_json as 'manifest'. */
    private static function with_manifest($rows) {
        if (!is_array($rows)) {
            return array();
        }
        foreach ($rows as &$row) {
            $row['manifest'] = json_decode($row['manifest_json'] ?: '{}', true);
            if (!is_array($row['manifest'])) {
                $row['manifest'] = array();
            }
        }
        unset($row);
        return $rows;
    }

    public static function delete($backup_id) {
        global $wpdb;
        return $wpdb->delete(self::table(), array('backup_id' => sanitize_text_field($backup_id)), array('%s'));
    }

    public static function stats() {
        global $wpdb;
        $table = self::table();
        return array(
            'total' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table}"),
            'completed' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE status = 'completed'"),
            'failed' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE status = 'failed'"),
            'size_bytes' => (int) $wpdb->get_var("SELECT COALESCE(SUM(size_bytes), 0) FROM {$table}"),
        );
    }
}
