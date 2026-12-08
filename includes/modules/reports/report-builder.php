<?php
if (!defined('ABSPATH')) { exit; }

class ARNSMTCLARC_Report_Builder {
    public static function build($type = 'scan_report_json') {
        $type = sanitize_key($type ?: 'scan_report_json');
        $scopes = self::scope_flows();

        $payload = array(
            'type' => $type,
            'site_url' => home_url('/'),
            'generated_at' => current_time('mysql'),
            'scopes' => $scopes,
            'client_summary' => self::client_summary($scopes),
        );

        if ($type === 'cleanup_report_json') {
            $payload['cleanups'] = self::cleanup_details($scopes);
        }

        return ARNSMTCLARC_Report_Repository::store($type, $payload);
    }

    private static function scope_flows() {
        $scopes = array();
        foreach (ARNSMTCLARC_Scope_Registry::all() as $scope) {
            $flow = ARNSMTCLARC_State_Manager::get_flow($scope);
            $scopes[$scope] = array(
                'label' => ARNSMTCLARC_Scope_Registry::label($scope),
                'scan_id' => sanitize_text_field($flow['scan_id'] ?? ''),
                'scan_completed' => !empty($flow['scan_completed']),
                'preview_id' => sanitize_text_field($flow['preview_id'] ?? ''),
                'verify_id' => sanitize_text_field($flow['verify_id'] ?? ''),
                'cleanup_id' => sanitize_text_field($flow['cleanup_id'] ?? ''),
                'audit_id' => sanitize_text_field($flow['audit_id'] ?? ''),
                'cleanup_gate_status' => sanitize_key($flow['cleanup_gate_status'] ?? 'not_ready'),
                'safe_item_count' => absint($flow['safe_item_count'] ?? 0),
                'review_item_count' => absint($flow['review_item_count'] ?? 0),
                'dangerous_item_count' => absint($flow['dangerous_item_count'] ?? 0),
            );
        }
        return $scopes;
    }

    private static function cleanup_details(array $scopes) {
        $details = array();
        foreach ($scopes as $scope => $flow) {
            if (empty($flow['cleanup_id'])) {
                continue;
            }
            $cleanup = ARNSMTCLARC_Cleanup_Repository::get($flow['cleanup_id']);
            $audit = !empty($flow['audit_id']) ? ARNSMTCLARC_Audit_Repository::latest_by_cleanup($flow['cleanup_id']) : array();
            $details[$scope] = array(
                'cleanup_id' => $flow['cleanup_id'],
                'deleted_count' => absint($cleanup['deleted_count'] ?? 0),
                'skipped_count' => absint($cleanup['skipped_count'] ?? 0),
                'failed_count' => absint($cleanup['failed_count'] ?? 0),
                'audit_status' => sanitize_key($audit['status'] ?? ''),
                'audit_remaining_count' => absint($audit['remaining_count'] ?? 0),
            );
        }
        return $details;
    }

    private static function client_summary(array $scopes) {
        $total_safe = 0;
        $total_review = 0;
        $total_deleted = 0;
        foreach ($scopes as $scope => $flow) {
            $total_safe += $flow['safe_item_count'];
            $total_review += $flow['review_item_count'];
            if (!empty($flow['cleanup_id'])) {
                $cleanup = ARNSMTCLARC_Cleanup_Repository::get($flow['cleanup_id']);
                $total_deleted += absint($cleanup['deleted_count'] ?? 0);
            }
        }
        return sprintf(
            /* translators: 1: safe candidates, 2: deleted count, 3: review count */
            __('%1$d safe cleanup candidates were found across all modules. %2$d items were processed by cleanup. %3$d items were left for manual review. Protected WooCommerce/order/customer data was not touched.', 'arn-smart-cleanup-and-recovery'),
            $total_safe,
            $total_deleted,
            $total_review
        );
    }
}
