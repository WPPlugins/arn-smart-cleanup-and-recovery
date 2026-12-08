<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.SlowDBQuery.slow_db_query_meta_key
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Cleanup_Executor {
    private $protected_post_types = array('shop_order', 'shop_subscription', 'user_request');

    public function run($preview_id, $snapshot_id = '') {
        $preview_id = sanitize_text_field($preview_id);

        if ($preview_id === '') {
            return new WP_Error('arnsmtclarc_missing_preview', __('Preview ID is required before cleanup.', 'arn-smart-cleanup-and-recovery'));
        }

        $preview = ARNSMTCLARC_Preview_Repository::get($preview_id);

        if (empty($preview) || empty($preview['items'])) {
            return new WP_Error('arnsmtclarc_invalid_preview', __('Valid review plan data was not found. Build Review Plan again before cleanup.', 'arn-smart-cleanup-and-recovery'));
        }

        if (($preview['status'] ?? '') !== 'ready') {
            return new WP_Error('arnsmtclarc_preview_not_ready', __('Preview is not ready for cleanup.', 'arn-smart-cleanup-and-recovery'));
        }

        $snapshot_id = sanitize_text_field($snapshot_id);
        $snapshot = array();
        if ($snapshot_id !== '') {
            $snapshot = ARNSMTCLARC_Snapshot_Repository::get($snapshot_id);
            if (empty($snapshot) || sanitize_text_field($snapshot['preview_id'] ?? '') !== $preview_id) {
                return new WP_Error('arnsmtclarc_snapshot_required', __('A valid Safety Snapshot is required before cleanup.', 'arn-smart-cleanup-and-recovery'));
            }
            if (($snapshot['status'] ?? '') === 'snapshot_expired') {
                return new WP_Error('arnsmtclarc_snapshot_expired', __('The Safety Snapshot is expired. Build Review Plan and Verify again.', 'arn-smart-cleanup-and-recovery'));
            }
        }

        $verify_id = sanitize_text_field($snapshot['verify_id'] ?? '');
        $latest_verify = array();
        if ($verify_id !== '') {
            $latest_verify = ARNSMTCLARC_Verify_Repository::get($verify_id);
        }
        $preview_scope = ARNSMTCLARC_Scope_Registry::normalize($preview['summary']['scope'] ?? 'all');
        if (empty($latest_verify)) {
            $latest_verify = ARNSMTCLARC_Verify_Repository::latest_for_preview($preview_id, $preview_scope);
        }
        $verify_summary = isset($latest_verify['summary']) && is_array($latest_verify['summary']) ? $latest_verify['summary'] : array();

        $verify_scope = ARNSMTCLARC_Scope_Registry::normalize($latest_verify['scope'] ?? $verify_summary['scope'] ?? 'all');
        if (empty($latest_verify) || sanitize_text_field($latest_verify['preview_id'] ?? $verify_summary['preview_id'] ?? '') !== $preview_id || $verify_scope !== $preview_scope) {
            return new WP_Error('arnsmtclarc_verify_required', __('A matching Verify package is required for this Review plan and module before cleanup.', 'arn-smart-cleanup-and-recovery'));
        }

        if (($latest_verify['status'] ?? '') === 'expired') {
            return new WP_Error('arnsmtclarc_verify_expired', __('The Verify package expired. Run Verify again before cleanup.', 'arn-smart-cleanup-and-recovery'));
        }

        // Gate allows approved safe items to run while review/dangerous items stay blocked at item level.
        $gate_decision = (new ARNSMTCLARC_Cleanup_Gate())->evaluate_summary($verify_summary);
        if (empty($gate_decision['allowed'])) {
            return new WP_Error('arnsmtclarc_cleanup_gate_blocked', $gate_decision['reason']);
        }

        $verify_items = isset($latest_verify['items']) && is_array($latest_verify['items']) ? $latest_verify['items'] : array();
        $verify_index = $this->build_verify_item_index($verify_items);

        $cleanup_id = 'cleanup_' . gmdate('Ymd_His') . '_' . wp_generate_password(6, false, false);
        $results = array();
        $deleted = 0;
        $skipped = 0;
        $failed = 0;

        $cleanup_items = $preview['items'];
        if (!empty($snapshot['package']['approved_items']) && is_array($snapshot['package']['approved_items'])) {
            $cleanup_items = $snapshot['package']['approved_items'];
        }

        foreach ($cleanup_items as $item) {
            $item = $this->merge_verify_decision($item, $verify_index);
            $result = $this->cleanup_item($item);
            $results[] = $result;

            if ($result['status'] === 'deleted') {
                $deleted++;
            } elseif ($result['status'] === 'failed') {
                $failed++;
            } else {
                $skipped++;
            }
        }

        $summary = array(
            'cleanup_id' => $cleanup_id,
            'preview_id' => $preview_id,
            'scan_id' => sanitize_text_field($preview['scan_id'] ?? ''),
            'scope' => $preview_scope,
            'status' => $failed > 0 ? 'completed_with_warnings' : 'completed',
            'item_count' => count($cleanup_items),
            'snapshot_id' => $snapshot_id,
            'deleted_count' => $deleted,
            'skipped_count' => $skipped,
            'failed_count' => $failed,
            'completed_at' => current_time('mysql'),
            'audit_required' => true,
        );

        ARNSMTCLARC_Cleanup_Repository::insert($cleanup_id, $preview_id, $preview['scan_id'], $summary, $results);
        ARNSMTCLARC_Logger::info('cleanup_executor', 'Cleanup completed.', $summary);
        // Settings > Notification: "Cleanup completed", or "Failed scan/cleanup" when items failed (manual and Auto Mode runs alike).
        ARNSMTCLARC_Notification_Hub::dispatch($failed > 0 ? 'cleanup_failed' : 'cleanup_completed', array(
            'severity' => $failed > 0 ? 'high' : 'info',
            'message' => sprintf(
                /* translators: 1: scope label, 2: deleted count, 3: skipped count, 4: failed count */
                __('Cleanup of %1$s finished: %2$d deleted, %3$d skipped, %4$d failed.', 'arn-smart-cleanup-and-recovery'),
                ARNSMTCLARC_Scope_Registry::label($preview_scope),
                $deleted,
                $skipped,
                $failed
            ),
            'scope' => $preview_scope,
        ));

        return array(
            'cleanup_id' => $cleanup_id,
            'summary' => $summary,
            'snapshot_id' => $snapshot_id,
            'items' => $results,
        );
    }

    private function build_verify_item_index(array $items) {
        $index = array();
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $key = $this->item_identity_key($item);
            if ($key !== '') {
                $index[$key] = $item;
            }
        }
        return $index;
    }

    private function merge_verify_decision(array $item, array $index) {
        $key = $this->item_identity_key($item);
        if ($key === '' || empty($index[$key]) || !is_array($index[$key])) {
            return $item;
        }

        $verify_item = $index[$key];
        $item['smart_auto_review'] = isset($verify_item['smart_auto_review']) && is_array($verify_item['smart_auto_review']) ? $verify_item['smart_auto_review'] : array();
        $item['auto_review_decision'] = sanitize_key($verify_item['auto_review_decision'] ?? '');
        $item['cleanup_recommendation'] = sanitize_key($verify_item['cleanup_recommendation'] ?? '');
        $item['cleanup_allowed_by_verify'] = !empty($verify_item['cleanup_allowed_by_verify']);
        $item['manual_approval_required'] = !empty($verify_item['manual_approval_required']);

        return $item;
    }

    private function item_identity_key(array $item) {
        $parts = array(
            sanitize_key($item['module'] ?? ''),
            sanitize_key($item['item_type'] ?? ''),
            sanitize_text_field($item['item_key'] ?? ''),
            sanitize_text_field($item['option_name'] ?? ''),
            sanitize_text_field($item['path'] ?? ''),
            (string) absint($item['post_id'] ?? 0),
            (string) absint($item['meta_id'] ?? 0),
            sanitize_text_field($item['meta_key'] ?? ''),
            sanitize_text_field($item['table'] ?? ''),
        );

        return md5(implode('|', $parts));
    }

    private function cleanup_item(array $item) {
        $type = sanitize_key($item['item_type'] ?? '');

        $verify_gate = (new ARNSMTCLARC_Cleanup_Gate())->evaluate_item($item);
        if (empty($verify_gate['allowed'])) {
            $item['verify_cleanup_gate'] = $verify_gate;
            return $this->build_item_result($item, 'skipped', $verify_gate['reason']);
        }

        $guard = new ARNSMTCLARC_Cleanup_Guard();
        $decision = $guard->evaluate($item);
        $item['registry_cleanup_decision'] = $decision;

        if (empty($decision['allowed'])) {
            return $this->build_item_result($item, 'skipped', $decision['reason']);
        }

        if (in_array($type, array('revision', 'autosave'), true)) {
            return $this->delete_revision_or_autosave($item);
        }

        if ($type === 'trash_post') {
            return $this->delete_trash_post($item);
        }

        if ($type === 'expired_transient') {
            return $this->delete_expired_transient($item);
        }

        if ($type === 'orphan_post_meta') {
            return $this->delete_orphan_meta($item, 'post');
        }

        if ($type === 'orphan_comment_meta') {
            return $this->delete_orphan_meta($item, 'comment');
        }

        if ($type === 'orphan_user_meta') {
            if (!ARNSMTCLARC_Scanner_Orphan_User_Meta::allowed()) {
                return $this->build_item_result($item, 'skipped', __('User data is shared by every site of the network; only a Super Admin can clean it.', 'arn-smart-cleanup-and-recovery'));
            }
            return $this->delete_orphan_meta($item, 'user');
        }

        if (in_array($type, array('stale_cron_hook', 'inactive_widget', 'heavy_autoload_option'), true)) {
            return $this->build_item_result($item, 'skipped', __('This record is advisory/review-only. Cleanup and Recovery will not delete it automatically.', 'arn-smart-cleanup-and-recovery'));
        }

        return $this->build_item_result($item, 'skipped', __('Unsupported cleanup item type.', 'arn-smart-cleanup-and-recovery'));
    }

    private function delete_orphan_meta(array $item, $meta_area) {
        global $wpdb;

        $meta_id = absint($item['meta_id'] ?? 0);
        if (!$meta_id) {
            return $this->build_item_result($item, 'failed', __('Missing meta ID for cleanup.', 'arn-smart-cleanup-and-recovery'));
        }

        if ($meta_area === 'post') {
            $row = $wpdb->get_row($wpdb->prepare("SELECT pm.meta_id, pm.post_id, p.ID AS owner_id FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_id = %d", $meta_id), ARRAY_A);
            if (!$row) { return $this->build_item_result($item, 'skipped', __('Meta row no longer exists.', 'arn-smart-cleanup-and-recovery')); }
            if (!empty($row['owner_id'])) { return $this->build_item_result($item, 'skipped', __('Post meta is no longer orphaned.', 'arn-smart-cleanup-and-recovery')); }
            $deleted = $wpdb->delete($wpdb->postmeta, array('meta_id' => $meta_id), array('%d'));
        } elseif ($meta_area === 'comment') {
            $row = $wpdb->get_row($wpdb->prepare("SELECT cm.meta_id, cm.comment_id, c.comment_ID AS owner_id FROM {$wpdb->commentmeta} cm LEFT JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id WHERE cm.meta_id = %d", $meta_id), ARRAY_A);
            if (!$row) { return $this->build_item_result($item, 'skipped', __('Meta row no longer exists.', 'arn-smart-cleanup-and-recovery')); }
            if (!empty($row['owner_id'])) { return $this->build_item_result($item, 'skipped', __('Comment meta is no longer orphaned.', 'arn-smart-cleanup-and-recovery')); }
            $deleted = $wpdb->delete($wpdb->commentmeta, array('meta_id' => $meta_id), array('%d'));
        } else {
            $row = $wpdb->get_row($wpdb->prepare("SELECT um.umeta_id, um.user_id, u.ID AS owner_id FROM {$wpdb->usermeta} um LEFT JOIN {$wpdb->users} u ON u.ID = um.user_id WHERE um.umeta_id = %d", $meta_id), ARRAY_A);
            if (!$row) { return $this->build_item_result($item, 'skipped', __('Meta row no longer exists.', 'arn-smart-cleanup-and-recovery')); }
            if (!empty($row['owner_id'])) { return $this->build_item_result($item, 'skipped', __('User meta is no longer orphaned.', 'arn-smart-cleanup-and-recovery')); }
            $deleted = $wpdb->delete($wpdb->usermeta, array('umeta_id' => $meta_id), array('%d'));
        }

        if (!$deleted) {
            return $this->build_item_result($item, 'failed', __('Orphan meta could not be removed.', 'arn-smart-cleanup-and-recovery'));
        }

        return $this->build_item_result($item, 'deleted', __('Orphan meta removed.', 'arn-smart-cleanup-and-recovery'));
    }

    private function delete_revision_or_autosave(array $item) {
        $post_id = absint($item['post_id'] ?? 0);

        if (!$post_id) {
            return $this->build_item_result($item, 'skipped', __('Missing post ID.', 'arn-smart-cleanup-and-recovery'));
        }

        $post = get_post($post_id);

        if (!$post || $post->post_type !== 'revision') {
            return $this->build_item_result($item, 'skipped', __('Revision no longer exists.', 'arn-smart-cleanup-and-recovery'));
        }

        $deleted = wp_delete_post($post_id, true);

        if (!$deleted) {
            return $this->build_item_result($item, 'failed', __('WordPress could not delete this revision.', 'arn-smart-cleanup-and-recovery'));
        }

        return $this->build_item_result($item, 'deleted', __('Revision/autosave deleted.', 'arn-smart-cleanup-and-recovery'));
    }

    private function delete_trash_post(array $item) {
        $post_id = absint($item['post_id'] ?? 0);

        if (!$post_id) {
            return $this->build_item_result($item, 'skipped', __('Missing post ID.', 'arn-smart-cleanup-and-recovery'));
        }

        $post = get_post($post_id);

        if (!$post) {
            return $this->build_item_result($item, 'skipped', __('Trash post no longer exists.', 'arn-smart-cleanup-and-recovery'));
        }

        if ($post->post_status !== 'trash') {
            return $this->build_item_result($item, 'skipped', __('Post is no longer in trash.', 'arn-smart-cleanup-and-recovery'));
        }

        if (in_array($post->post_type, $this->protected_post_types, true)) {
            return $this->build_item_result($item, 'skipped', __('Protected post type was skipped.', 'arn-smart-cleanup-and-recovery'));
        }

        $deleted = wp_delete_post($post_id, true);

        if (!$deleted) {
            return $this->build_item_result($item, 'failed', __('WordPress could not delete this trash item.', 'arn-smart-cleanup-and-recovery'));
        }

        return $this->build_item_result($item, 'deleted', __('Trash post permanently deleted.', 'arn-smart-cleanup-and-recovery'));
    }

    private function delete_expired_transient(array $item) {
        $option_name = sanitize_text_field($item['option_name'] ?? '');

        if ($option_name === '' || strpos($option_name, '_transient_timeout_') === false && strpos($option_name, '_site_transient_timeout_') === false) {
            return $this->build_item_result($item, 'skipped', __('Invalid transient timeout key.', 'arn-smart-cleanup-and-recovery'));
        }

        $timeout = (int) get_option($option_name, 0);

        if ($timeout <= 0 || $timeout >= time()) {
            return $this->build_item_result($item, 'skipped', __('Transient is no longer expired.', 'arn-smart-cleanup-and-recovery'));
        }

        $transient_option = str_replace('_transient_timeout_', '_transient_', $option_name);
        $transient_option = str_replace('_site_transient_timeout_', '_site_transient_', $transient_option);

        $deleted_timeout = delete_option($option_name);
        $deleted_value = delete_option($transient_option);

        if (!$deleted_timeout && !$deleted_value) {
            return $this->build_item_result($item, 'failed', __('Expired transient could not be removed.', 'arn-smart-cleanup-and-recovery'));
        }

        return $this->build_item_result($item, 'deleted', __('Expired transient removed.', 'arn-smart-cleanup-and-recovery'));
    }

    private function build_item_result(array $item, $status, $message) {
        return array(
            'status' => sanitize_key($status),
            'message' => sanitize_text_field($message),
            'module' => sanitize_key($item['module'] ?? ''),
            'item_type' => sanitize_key($item['item_type'] ?? ''),
            'item_key' => sanitize_text_field($item['item_key'] ?? ''),
            'title' => sanitize_text_field($item['title'] ?? __('Detected item', 'arn-smart-cleanup-and-recovery')),
            'post_id' => absint($item['post_id'] ?? 0),
            'option_name' => sanitize_text_field($item['option_name'] ?? ''),
            'path' => sanitize_text_field($item['path'] ?? ''),
            'bytes' => absint($item['bytes'] ?? 0),
            'cleanup_mode' => sanitize_key($item['cleanup_mode'] ?? ''),
            'meta_id' => absint($item['meta_id'] ?? 0),
            'meta_key' => sanitize_text_field($item['meta_key'] ?? ''),
            'table' => sanitize_text_field($item['table'] ?? ''),
            'registry_decision' => isset($item['registry_cleanup_decision']) && is_array($item['registry_cleanup_decision']) ? array(
                'status' => sanitize_key($item['registry_cleanup_decision']['status'] ?? ''),
                'risk_level' => sanitize_key($item['registry_cleanup_decision']['risk_level'] ?? 'unknown'),
                'is_protected' => !empty($item['registry_cleanup_decision']['is_protected']),
                'can_delete' => !empty($item['registry_cleanup_decision']['can_delete']),
                'arn_policy_status' => sanitize_key($item['registry_cleanup_decision']['arn_policy']['status'] ?? ''),
                'arn_policy_risk' => sanitize_key($item['registry_cleanup_decision']['arn_policy']['risk'] ?? ''),
                'arn_systems' => isset($item['registry_cleanup_decision']['arn_policy']['systems']) && is_array($item['registry_cleanup_decision']['arn_policy']['systems']) ? array_map('sanitize_key', $item['registry_cleanup_decision']['arn_policy']['systems']) : array(),
                'smart_auto_review_status' => sanitize_key($item['registry_cleanup_decision']['smart_auto_review']['decision'] ?? ''),
                'cleanup_recommendation' => sanitize_key($item['registry_cleanup_decision']['smart_auto_review']['recommendation'] ?? ''),
            ) : array(),
            'smart_auto_review' => isset($item['smart_auto_review']) && is_array($item['smart_auto_review']) ? array(
                'decision' => sanitize_key($item['smart_auto_review']['decision'] ?? ''),
                'recommendation' => sanitize_key($item['smart_auto_review']['recommendation'] ?? ''),
                'cleanup_allowed' => !empty($item['smart_auto_review']['cleanup_allowed']),
                'manual_approval_required' => !empty($item['smart_auto_review']['manual_approval_required']),
                'signals' => isset($item['smart_auto_review']['signals']) && is_array($item['smart_auto_review']['signals']) ? array_map('sanitize_key', $item['smart_auto_review']['signals']) : array(),
            ) : array(),
        );
    }
}
