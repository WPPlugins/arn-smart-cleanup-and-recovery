<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
if (!defined('ABSPATH')) { exit; }

class ARNSMTCLARC_Restore_Engine {
    // Sourced from ARNSMTCLARC_Destructive_Action_Registry so a new destructive
    // table only needs adding in one place.
    private $allowed_table_suffixes;

    public function __construct() {
        $this->allowed_table_suffixes = ARNSMTCLARC_Destructive_Action_Registry::restorable_table_suffixes();
    }

    public function restore($snapshot_id) {
        if (!current_user_can('manage_options')) {
            return new WP_Error('arnsmtclarc_restore_permission', __('Only administrators can restore Cleanup and Recovery snapshots.', 'arn-smart-cleanup-and-recovery'));
        }
        $snapshot = ARNSMTCLARC_Snapshot_Repository::get($snapshot_id);
        if (empty($snapshot)) {
            return new WP_Error('arnsmtclarc_restore_missing_snapshot', __('Snapshot was not found.', 'arn-smart-cleanup-and-recovery'));
        }
        if (($snapshot['status'] ?? '') === 'snapshot_expired') {
            return new WP_Error('arnsmtclarc_restore_expired', __('This snapshot is expired and cannot be restored.', 'arn-smart-cleanup-and-recovery'));
        }
        global $wpdb;
        $restored = 0; $skipped = 0; $failed = 0; $items = array();
        foreach ((array) ($snapshot['records'] ?? array()) as $record) {
            if (!is_array($record) || empty($record['table']) || empty($record['primary_key']) || !isset($record['primary_value']) || !isset($record['before']) || !is_array($record['before'])) {
                $skipped++; continue;
            }
            $table = sanitize_text_field($record['table']);
            $pk = sanitize_key($record['primary_key']);
            if (!$this->is_allowed_table($table) || $pk === '') {
                $skipped++; $items[] = array('table' => $table, 'status' => 'skipped', 'message' => 'Table is not restorable.'); continue;
            }
            // Every captured row is one Cleanup deleted. A row with the same key
            // that exists now was written after the cleanup (by WordPress, a
            // plugin or a person): it is kept, never overwritten with the old row.
            if ($this->row_exists($table, $pk, $record['primary_value'])) {
                $skipped++; $items[] = array('table' => $table, 'primary_key' => $pk, 'primary_value' => $record['primary_value'], 'status' => 'skipped', 'message' => 'A row with this key was written again after the cleanup; it was kept and not overwritten.'); continue;
            }
            $result = $wpdb->insert($table, $record['before']);
            if ($result === false) {
                $failed++; $items[] = array('table' => $table, 'primary_key' => $pk, 'primary_value' => $record['primary_value'], 'status' => 'failed', 'message' => $wpdb->last_error);
            } else {
                $restored++; $items[] = array('table' => $table, 'primary_key' => $pk, 'primary_value' => $record['primary_value'], 'status' => 'restored');
            }
        }

        $summary = array(
            'snapshot_id' => sanitize_text_field($snapshot_id),
            'restored_count' => $restored,
            'skipped_count' => $skipped,
            'failed_count' => $failed,
            'audit_required' => true,
            'restored_at' => current_time('mysql'),
        );
        ARNSMTCLARC_Logger::warning('restore_engine', 'Snapshot restore executed. Audit is required.', $summary);
        return array('summary' => $summary, 'items' => $items);
    }

    private function is_allowed_table($table) {
        global $wpdb;
        foreach ($this->allowed_table_suffixes as $suffix) {
            if ($table === $wpdb->prefix . $suffix) { return true; }
        }
        return false;
    }
    private function row_exists($table, $pk, $value) {
        global $wpdb;
        if (is_numeric($value)) {
            return (bool) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE {$pk} = %d", absint($value)));
        }
        return (bool) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE {$pk} = %s", sanitize_text_field($value)));
    }
}
