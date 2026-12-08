<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Queue_Repository {
    public static function insert($job_type, array $payload = array(), $reference_type = '', $reference_id = '') {
        global $wpdb;

        $table = $wpdb->prefix . 'arnsmtclarc_queue_jobs';
        $now = current_time('mysql');
        $job_id = 'job_' . gmdate('Ymd_His') . '_' . wp_generate_password(8, false, false);

        $wpdb->insert(
            $table,
            array(
                'job_id' => $job_id,
                'job_type' => sanitize_key($job_type),
                'reference_type' => sanitize_key($reference_type),
                'reference_id' => sanitize_text_field($reference_id),
                'status' => 'pending',
                'progress' => 0,
                'attempts' => 0,
                'payload_json' => wp_json_encode($payload),
                'cursor_json' => wp_json_encode(array()),
                'last_error' => '',
                'started_at' => null,
                'completed_at' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ),
            array('%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s')
        );

        if (!$wpdb->insert_id) {
            return '';
        }

        return $job_id;
    }

    public static function update($job_id, array $data) {
        global $wpdb;

        $table = $wpdb->prefix . 'arnsmtclarc_queue_jobs';
        $allowed = array('status', 'progress', 'attempts', 'payload_json', 'cursor_json', 'last_error', 'started_at', 'completed_at', 'updated_at');
        $update = array();
        $formats = array();

        foreach ($data as $key => $value) {
            if (!in_array($key, $allowed, true)) {
                continue;
            }

            if (in_array($key, array('progress', 'attempts'), true)) {
                $update[$key] = absint($value);
                $formats[] = '%d';
            } else {
                $update[$key] = is_array($value) ? wp_json_encode($value) : (string) $value;
                $formats[] = '%s';
            }
        }

        $update['updated_at'] = current_time('mysql');
        $formats[] = '%s';

        if (empty($update)) {
            return false;
        }

        return false !== $wpdb->update($table, $update, array('job_id' => sanitize_text_field($job_id)), $formats, array('%s'));
    }

    public static function mark_running($job_id) {
        return self::update($job_id, array('status' => 'running', 'started_at' => current_time('mysql'), 'progress' => 1));
    }

    public static function mark_completed($job_id, array $cursor = array()) {
        return self::update($job_id, array('status' => 'completed', 'progress' => 100, 'cursor_json' => $cursor, 'completed_at' => current_time('mysql')));
    }

    public static function mark_failed($job_id, $message, array $cursor = array()) {
        $job = self::get($job_id);
        return self::update($job_id, array(
            'status' => 'failed',
            'last_error' => sanitize_text_field($message),
            'cursor_json' => $cursor,
            'attempts' => absint($job['attempts'] ?? 0) + 1,
        ));
    }

    public static function update_progress($job_id, $progress, array $cursor = array()) {
        return self::update($job_id, array('progress' => min(100, max(0, absint($progress))), 'cursor_json' => $cursor));
    }

    public static function get($job_id) {
        global $wpdb;

        $table = $wpdb->prefix . 'arnsmtclarc_queue_jobs';
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE job_id = %s", sanitize_text_field($job_id)), ARRAY_A);

        if (!$row) {
            return array();
        }

        $row['payload'] = json_decode($row['payload_json'] ?: '{}', true);
        $row['cursor'] = json_decode($row['cursor_json'] ?: '{}', true);

        if (!is_array($row['payload'])) {
            $row['payload'] = array();
        }
        if (!is_array($row['cursor'])) {
            $row['cursor'] = array();
        }

        return $row;
    }

    /**
     * The one piece Process_Scan_Batch_Command and Process_Backup_Batch_Command
     * genuinely share (load job by ID, verify job_type, 404 on either
     * failure) - the rest of those commands differs enough (what one batch
     * unit does, the response shape) that a shared abstract base class
     * would add indirection without removing real complexity.
     */
    public static function get_job_or_fail($job_id, $expected_type, $error_message) {
        $job = self::get(sanitize_text_field($job_id));

        if (empty($job) || sanitize_key($job['job_type'] ?? '') !== sanitize_key($expected_type)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html($error_message), 404);
        }

        return $job;
    }

    public static function latest($limit = 20) {
        global $wpdb;

        $table = $wpdb->prefix . 'arnsmtclarc_queue_jobs';
        $limit = max(1, min(100, absint($limit)));
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} ORDER BY id DESC LIMIT %d", $limit), ARRAY_A);

        return is_array($rows) ? $rows : array();
    }

    /**
     * Every scan/preview/verify/cleanup/audit batch job is inserted with
     * reference_id = the real scope it belongs to - this reads back by that
     * same key so each scope-bound page's Queue Progress reflects ITS OWN
     * latest activity, not the single globally-latest job on the whole site.
     */
    public static function latest_by_reference($reference_id, $limit = 1) {
        global $wpdb;

        $table = $wpdb->prefix . 'arnsmtclarc_queue_jobs';
        $limit = max(1, min(100, absint($limit)));
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE reference_id = %s ORDER BY id DESC LIMIT %d", sanitize_text_field($reference_id), $limit), ARRAY_A);

        return is_array($rows) ? $rows : array();
    }

    /**
     * Same idea as latest_by_reference(), for pages whose own jobs aren't
     * keyed by a Scope_Registry scope (Backup & Restore's jobs are keyed
     * by backup_id, not a scope) - filters by job_type/reference_type
     * instead so that page's Queue Progress only shows ITS OWN kind of job.
     */
    public static function latest_by_type($reference_type, $limit = 1) {
        global $wpdb;

        $table = $wpdb->prefix . 'arnsmtclarc_queue_jobs';
        $limit = max(1, min(100, absint($limit)));
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE reference_type = %s ORDER BY id DESC LIMIT %d", sanitize_key($reference_type), $limit), ARRAY_A);

        return is_array($rows) ? $rows : array();
    }

    public static function pending($limit = 5) {
        global $wpdb;
        $table = $wpdb->prefix . 'arnsmtclarc_queue_jobs';
        $limit = max(1, min(50, absint($limit)));
        $rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$table} WHERE status = %s ORDER BY id ASC LIMIT %d", 'pending', $limit), ARRAY_A);
        if (!is_array($rows)) { return array(); }
        foreach ($rows as &$row) {
            $row['payload'] = json_decode($row['payload_json'] ?: '{}', true);
            $row['cursor'] = json_decode($row['cursor_json'] ?: '{}', true);
            if (!is_array($row['payload'])) { $row['payload'] = array(); }
            if (!is_array($row['cursor'])) { $row['cursor'] = array(); }
        }
        return $rows;
    }

    /**
     * Cancels the waiting jobs of one type for one reference, for example the
     * external copy of a backup that was deleted: it could only fail.
     *
     * @return int Jobs cancelled.
     */
    public static function cancel_pending($job_type, $reference_id) {
        global $wpdb;
        $table = $wpdb->prefix . 'arnsmtclarc_queue_jobs';
        return (int) $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET status = %s, updated_at = %s WHERE status = %s AND job_type = %s AND reference_id = %s",
            'cancelled',
            current_time('mysql'),
            'pending',
            sanitize_key($job_type),
            sanitize_text_field($reference_id)
        ));
    }

}
