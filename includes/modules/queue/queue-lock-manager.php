<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Pure $wpdb CRUD against arnsmtclarc_locks (see includes/storage/db/schema.php).
 * Guards a single "operation_type" from running twice concurrently (e.g. two
 * cleanups on the same scope at once).
 */
class ARNSMTCLARC_Queue_Lock_Manager {
    public static function acquire($operation_type, $owner = '', $ttl = 300) {
        global $wpdb;

        $operation_type = sanitize_key($operation_type);
        $owner = sanitize_text_field($owner ?: get_current_user_id());
        $table = $wpdb->prefix . 'arnsmtclarc_locks';
        $now_ts = current_time('timestamp');
        $now = current_time('mysql');
        $expires = gmdate('Y-m-d H:i:s', $now_ts + max(30, absint($ttl)));

        self::release_expired();

        $existing = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE operation_type = %s AND expires_at > %s", $operation_type, $now), ARRAY_A);
        if ($existing) {
            return new WP_Error('arnsmtclarc_locked', __('Another Cleanup and Recovery operation is already running.', 'arn-smart-cleanup-and-recovery'), $existing);
        }

        $lock_id = 'lock_' . gmdate('Ymd_His') . '_' . wp_generate_password(8, false, false);
        $inserted = $wpdb->insert(
            $table,
            array(
                'lock_id' => $lock_id,
                'operation_type' => $operation_type,
                'owner' => $owner,
                'started_at' => $now,
                'expires_at' => $expires,
                'created_at' => $now,
            ),
            array('%s', '%s', '%s', '%s', '%s', '%s')
        );

        if (!$inserted) {
            return new WP_Error('arnsmtclarc_lock_failed', __('Cleanup and Recovery operation lock could not be created.', 'arn-smart-cleanup-and-recovery'));
        }

        return array('lock_id' => $lock_id, 'operation_type' => $operation_type, 'owner' => $owner, 'started_at' => $now, 'expires_at' => $expires);
    }

    public static function release($lock_id) {
        global $wpdb;

        if (!$lock_id) {
            return false;
        }

        return false !== $wpdb->delete($wpdb->prefix . 'arnsmtclarc_locks', array('lock_id' => sanitize_text_field($lock_id)), array('%s'));
    }

    /**
     * Moves the end of a held lock $ttl seconds ahead (a long restore keeps its
     * lock this way instead of holding it for an hour after a crash).
     */
    public static function extend($lock_id, $ttl) {
        global $wpdb;

        if (!$lock_id) {
            return false;
        }

        $expires = gmdate('Y-m-d H:i:s', current_time('timestamp') + max(30, absint($ttl)));
        return false !== $wpdb->update(
            $wpdb->prefix . 'arnsmtclarc_locks',
            array('expires_at' => $expires),
            array('lock_id' => sanitize_text_field($lock_id)),
            array('%s'),
            array('%s')
        );
    }

    /** Whether an unexpired lock of $operation_type is held. */
    public static function is_active($operation_type) {
        global $wpdb;

        $found = $wpdb->get_var($wpdb->prepare("SELECT lock_id FROM {$wpdb->prefix}arnsmtclarc_locks WHERE operation_type = %s AND expires_at > %s LIMIT 1", sanitize_key($operation_type), current_time('mysql')));
        return !empty($found);
    }

    /**
     * Scheduled work (backups, Auto Mode, background jobs) waits while a backup
     * restore runs: the restore replaces the tables that work would read and
     * write, and the restored cron schedule makes due events run on any
     * request. Returns true when a restore is running; $retry_hook is then
     * scheduled again in five minutes.
     */
    public static function wait_for_restore($retry_hook = '') {
        if (!self::is_active('restore')) {
            return false;
        }

        if ($retry_hook !== '') {
            wp_schedule_single_event(time() + 5 * MINUTE_IN_SECONDS, $retry_hook);
        }

        return true;
    }

    public static function release_expired() {
        global $wpdb;

        return $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}arnsmtclarc_locks WHERE expires_at <= %s", current_time('mysql')));
    }

    public static function active() {
        global $wpdb;

        self::release_expired();
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->prefix}arnsmtclarc_locks WHERE expires_at > %s ORDER BY started_at DESC", current_time('mysql')), ARRAY_A);
        return is_array($rows) ? $rows : array();
    }
}
