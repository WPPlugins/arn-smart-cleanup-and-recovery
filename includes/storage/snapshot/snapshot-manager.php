<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
if (!defined('ABSPATH')) { exit; }

/**
 * Captures a "before" copy of every row Cleanup is about to touch, so
 * Restore_Engine can put it back. This is the automatic backup Verify
 * triggers before Cleanup proceeds - Request_Cleanup_Command calls create()
 * right before invoking Cleanup_Executor.
 *
 * The physical `arnsmtclarc_snapshots.simulation_id` column name is
 * unchanged (see Snapshot_Repository's docblock) - only the in-memory
 * parameter/variable name is `$verify_id`.
 */
class ARNSMTCLARC_Snapshot_Manager {
    private $allowed_prefixes = array('options', 'postmeta', 'termmeta', 'usermeta', 'commentmeta', 'posts');

    public function create($preview_id, $verify_id = '') {
        global $wpdb;
        $preview_id = sanitize_text_field($preview_id);
        $verify_id = sanitize_text_field($verify_id);
        if ($preview_id === '') {
            return new WP_Error('arnsmtclarc_snapshot_missing_preview', __('Preview ID is required before creating a snapshot.', 'arn-smart-cleanup-and-recovery'));
        }
        $preview = ARNSMTCLARC_Preview_Repository::get($preview_id);
        if (empty($preview) || empty($preview['items'])) {
            return new WP_Error('arnsmtclarc_snapshot_invalid_preview', __('Snapshot could not find valid preview items.', 'arn-smart-cleanup-and-recovery'));
        }
        $verify = $verify_id ? ARNSMTCLARC_Verify_Repository::get($verify_id) : ARNSMTCLARC_Verify_Repository::latest_for_preview($preview_id);
        if (empty($verify) || sanitize_text_field($verify['preview_id'] ?? '') !== $preview_id) {
            return new WP_Error('arnsmtclarc_snapshot_verify_required', __('Snapshot requires the current Verify package before cleanup.', 'arn-smart-cleanup-and-recovery'));
        }

        $items = isset($preview['items']) && is_array($preview['items']) ? $preview['items'] : array();
        $verify_items = isset($verify['items']) && is_array($verify['items']) ? $verify['items'] : array();
        $approved_items = $this->approved_items($items, $verify_items);
        $records = array();
        foreach ($approved_items as $item) {
            foreach ($this->db_records_for_item($item) as $record) { $records[] = $record; }
        }
        $snapshot_id = 'snap_' . gmdate('Ymd_His') . '_' . wp_generate_password(6, false, false);
        $estimated = strlen(wp_json_encode($records));
        $package = $this->build_package($preview, $verify, $approved_items, $items, $verify_items);
        $summary = array(
            'snapshot_id' => $snapshot_id,
            'preview_id' => $preview_id,
            'verify_id' => sanitize_text_field($verify['verify_id'] ?? $verify_id),
            'cleanup_id' => null,
            'status' => 'snapshot_restorable',
            'state' => 'snapshot_created',
            'record_count' => count($records),
            'approved_count' => count($approved_items),
            'estimated_restore_size' => $estimated,
            'restore_available' => true,
            'created_at' => current_time('mysql'),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS * 30),
        );
        $stored = ARNSMTCLARC_Snapshot_Repository::insert($snapshot_id, $preview_id, $summary['verify_id'], $summary, $records, $package);
        if (is_wp_error($stored)) { return $stored; }
        ARNSMTCLARC_Logger::info('snapshot_manager', 'Safety snapshot created before cleanup.', $summary);
        return array('snapshot_id' => $snapshot_id, 'summary' => $summary, 'records' => $records, 'package' => $package);
    }

    private function approved_items(array $preview_items, array $verify_items) {
        $index = array();
        foreach ($verify_items as $sim) {
            if (is_array($sim)) { $index[$this->item_key($sim)] = $sim; }
        }
        $approved = array();
        foreach ($preview_items as $item) {
            if (!is_array($item)) { continue; }
            $sim = $index[$this->item_key($item)] ?? array();
            $risk = sanitize_key($sim['risk'] ?? $sim['verify_risk'] ?? $item['risk'] ?? '');
            $recommendation = sanitize_key($sim['cleanup_recommendation'] ?? '');
            $allowed = !empty($sim['cleanup_allowed_by_verify']) || $recommendation === 'auto_safe' || $risk === 'safe';
            if ($allowed && empty($sim['manual_approval_required'])) {
                $item['verify_snapshot_decision'] = $sim;
                $approved[] = $item;
            }
        }
        return $approved;
    }

    private function db_records_for_item(array $item) {
        global $wpdb;
        $type = sanitize_key($item['item_type'] ?? '');
        $records = array();

        if (in_array($type, array('revision', 'autosave', 'trash_post'), true)) {
            $post_id = absint($item['post_id'] ?? $item['id'] ?? 0);
            if ($post_id) {
                $this->add_row($records, $wpdb->posts, 'ID', $post_id);
                $meta_rows = $wpdb->get_results($wpdb->prepare("SELECT * FROM {$wpdb->postmeta} WHERE post_id = %d", $post_id), ARRAY_A);
                foreach ((array) $meta_rows as $row) { $records[] = $this->record($wpdb->postmeta, 'meta_id', $row['meta_id'], $row); }
            }
            return $records;
        }

        if (in_array($type, array('expired_transient'), true)) {
            foreach (array('option_name', 'related_option_name') as $field) {
                $name = sanitize_text_field($item[$field] ?? '');
                if ($name !== '') { $this->add_row_by_text($records, $wpdb->options, 'option_name', $name); }
            }
            return $records;
        }

        // Every remaining simple "one row, one numeric primary key" item type
        // reads its table/primary-key/value-field from
        // ARNSMTCLARC_Destructive_Action_Registry, the single source of truth
        // Restore_Engine's allowlist shares.
        $mapping = ARNSMTCLARC_Destructive_Action_Registry::for_type($type);
        if (!empty($mapping)) {
            $value = absint($item[$mapping['value_field']] ?? 0);
            if ($value && $this->table_exists($mapping['table'])) {
                $this->add_row($records, $mapping['table'], $mapping['pk'], $value);
            }
        }

        return $records;
    }

    private function add_row(&$records, $table, $primary_key, $primary_value) {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE {$primary_key} = %d LIMIT 1", absint($primary_value)), ARRAY_A);
        if ($row) { $records[] = $this->record($table, $primary_key, $primary_value, $row); }
    }
    private function add_row_by_text(&$records, $table, $primary_key, $primary_value) {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE {$primary_key} = %s LIMIT 1", sanitize_text_field($primary_value)), ARRAY_A);
        if ($row) { $records[] = $this->record($table, $primary_key, $primary_value, $row); }
    }
    private function record($table, $primary_key, $primary_value, array $before) {
        return array('table' => sanitize_text_field($table), 'primary_key' => sanitize_key($primary_key), 'primary_value' => is_numeric($primary_value) ? absint($primary_value) : sanitize_text_field($primary_value), 'before' => $before);
    }
    private function build_package(array $preview, array $verify, array $approved_items, array $all_preview_items, array $verify_items) {
        $safe = $review = $dangerous = $excluded = array();
        foreach ($verify_items as $item) {
            if (!is_array($item)) { continue; }
            $risk = sanitize_key($item['risk'] ?? $item['verify_risk'] ?? '');
            if ($risk === 'dangerous') { $dangerous[] = $item; }
            elseif ($risk === 'needs_review' || !empty($item['manual_approval_required'])) { $review[] = $item; }
            else { $safe[] = $item; }
        }
        foreach ($all_preview_items as $item) {
            if (!is_array($item)) { continue; }
            if (!in_array($this->item_key($item), array_map(array($this, 'item_key'), $approved_items), true)) { $excluded[] = $item; }
        }
        return array(
            'preview_id' => sanitize_text_field($preview['preview_id'] ?? ''),
            'verify_id' => sanitize_text_field($verify['verify_id'] ?? ''),
            'approved_items' => $approved_items,
            'excluded_items' => $excluded,
            'safe_items' => $safe,
            'review_items' => $review,
            'dangerous_items' => $dangerous,
        );
    }
    private function item_key(array $item) {
        return md5(implode('|', array(sanitize_key($item['module'] ?? ''), sanitize_key($item['item_type'] ?? ''), sanitize_text_field($item['item_key'] ?? ''), sanitize_text_field($item['option_name'] ?? ''), sanitize_text_field($item['path'] ?? ''), (string) absint($item['post_id'] ?? 0), (string) absint($item['meta_id'] ?? 0), sanitize_text_field($item['meta_key'] ?? ''), sanitize_text_field($item['table'] ?? ''))));
    }
    private function table_exists($table) {
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
    }
}
