<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- this is a database maintenance tool: it reads core and its own tables directly by design, and results are point-in-time so they are intentionally not cached
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- table names are $wpdb->prefix or core table properties plus fixed literals, and every value goes through $wpdb->prepare()
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Audit_Runner {
    public function run($cleanup_id = '') {
        $cleanup_id = sanitize_text_field($cleanup_id);

        if ($cleanup_id === '') {
            return new WP_Error('arnsmtclarc_missing_cleanup', __('Cleanup ID is required before audit.', 'arn-smart-cleanup-and-recovery'));
        }

        $cleanup = ARNSMTCLARC_Cleanup_Repository::get($cleanup_id);

        if (empty($cleanup) || empty($cleanup['items']) || sanitize_text_field($cleanup['cleanup_id'] ?? '') !== $cleanup_id) {
            return new WP_Error('arnsmtclarc_invalid_cleanup', __('Cleanup result was not found. Run cleanup again before audit.', 'arn-smart-cleanup-and-recovery'));
        }

        $audit_id = 'audit_' . gmdate('Ymd_His') . '_' . wp_generate_password(6, false, false);
        $results = array();
        $checked = 0;
        $verified = 0;
        $remaining = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($cleanup['items'] as $item) {
            $item_status = sanitize_key($item['status'] ?? '');

            if ($item_status !== 'deleted') {
                $result = $this->build_audit_result($item, 'skipped', __('Item was not deleted during cleanup, so audit skipped it.', 'arn-smart-cleanup-and-recovery'));
                $skipped++;
                $results[] = $result;
                continue;
            }

            $checked++;
            $result = $this->audit_deleted_item($item);
            $results[] = $result;

            if ($result['audit_status'] === 'verified') {
                $verified++;
            } elseif ($result['audit_status'] === 'remaining') {
                $remaining++;
            } else {
                $failed++;
            }
        }

        $status = 'audited';
        if ($remaining > 0 || $failed > 0) {
            $status = 'audited_with_warnings';
        }

        $summary = array(
            'audit_id' => $audit_id,
            'cleanup_id' => $cleanup_id,
            'preview_id' => sanitize_text_field($cleanup['preview_id'] ?? ($cleanup['summary']['preview_id'] ?? '')),
            'scan_id' => sanitize_text_field($cleanup['scan_id'] ?? ($cleanup['summary']['scan_id'] ?? '')),
            'status' => $status,
            'checked_count' => $checked,
            'verified_count' => $verified,
            'remaining_count' => $remaining,
            'skipped_count' => $skipped,
            'failed_count' => $failed,
            'completed_at' => current_time('mysql'),
        );

        ARNSMTCLARC_Audit_Repository::insert($audit_id, $cleanup_id, $summary['preview_id'], $summary['scan_id'], $summary, $results);
        ARNSMTCLARC_Logger::info('audit_runner', 'Post-cleanup audit completed.', $summary);

        return array(
            'audit_id' => $audit_id,
            'summary' => $summary,
            'items' => $results,
        );
    }

    private function audit_deleted_item(array $item) {
        $type = sanitize_key($item['item_type'] ?? '');

        if (in_array($type, array('revision', 'autosave', 'trash_post'), true)) {
            $post_id = absint($item['post_id'] ?? 0);

            if (!$post_id) {
                return $this->build_audit_result($item, 'failed', __('Missing post ID for audit.', 'arn-smart-cleanup-and-recovery'));
            }

            $post = get_post($post_id);
            if ($post) {
                return $this->build_audit_result($item, 'remaining', __('Item still exists after cleanup.', 'arn-smart-cleanup-and-recovery'));
            }

            return $this->build_audit_result($item, 'verified', __('Item no longer exists.', 'arn-smart-cleanup-and-recovery'));
        }

        if ($type === 'expired_transient') {
            $option_name = sanitize_text_field($item['option_name'] ?? '');

            if ($option_name === '') {
                return $this->build_audit_result($item, 'failed', __('Missing transient key for audit.', 'arn-smart-cleanup-and-recovery'));
            }

            $transient_option = str_replace('_transient_timeout_', '_transient_', $option_name);
            $transient_option = str_replace('_site_transient_timeout_', '_site_transient_', $transient_option);

            $timeout_exists = get_option($option_name, null) !== null;
            $value_exists = get_option($transient_option, null) !== null;

            if ($timeout_exists || $value_exists) {
                return $this->build_audit_result($item, 'remaining', __('Transient data still exists after cleanup.', 'arn-smart-cleanup-and-recovery'));
            }

            return $this->build_audit_result($item, 'verified', __('Transient data no longer exists.', 'arn-smart-cleanup-and-recovery'));
        }

        if ($type === 'orphan_post_meta') {
            return $this->audit_meta_deleted($item, 'post');
        }

        if ($type === 'orphan_comment_meta') {
            return $this->audit_meta_deleted($item, 'comment');
        }

        if ($type === 'orphan_user_meta') {
            return $this->audit_meta_deleted($item, 'user');
        }

        return $this->build_audit_result($item, 'skipped', __('Unsupported item type for audit.', 'arn-smart-cleanup-and-recovery'));
    }

    private function audit_meta_deleted(array $item, $meta_area) {
        global $wpdb;

        $meta_id = absint($item['meta_id'] ?? 0);
        if (!$meta_id) {
            return $this->build_audit_result($item, 'failed', __('Missing meta ID for audit.', 'arn-smart-cleanup-and-recovery'));
        }

        if ($meta_area === 'post') {
            $table = $wpdb->postmeta;
            $field = 'meta_id';
        } elseif ($meta_area === 'comment') {
            $table = $wpdb->commentmeta;
            $field = 'meta_id';
        } else {
            $table = $wpdb->usermeta;
            $field = 'umeta_id';
        }

        $exists = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE {$field} = %d", $meta_id));
        if ($exists > 0) {
            return $this->build_audit_result($item, 'remaining', __('Orphan meta still exists after cleanup.', 'arn-smart-cleanup-and-recovery'));
        }

        return $this->build_audit_result($item, 'verified', __('Orphan meta no longer exists.', 'arn-smart-cleanup-and-recovery'));
    }

    private function build_audit_result(array $item, $status, $message) {
        return array(
            'audit_status' => sanitize_key($status),
            'message' => sanitize_text_field($message),
            'cleanup_status' => sanitize_key($item['status'] ?? ''),
            'module' => sanitize_key($item['module'] ?? ''),
            'item_type' => sanitize_key($item['item_type'] ?? ''),
            'item_key' => sanitize_text_field($item['item_key'] ?? ''),
            'title' => sanitize_text_field($item['title'] ?? __('Detected item', 'arn-smart-cleanup-and-recovery')),
            'post_id' => absint($item['post_id'] ?? 0),
            'option_name' => sanitize_text_field($item['option_name'] ?? ''),
            'path' => sanitize_text_field($item['path'] ?? ''),
            'meta_id' => absint($item['meta_id'] ?? 0),
        );
    }
}
