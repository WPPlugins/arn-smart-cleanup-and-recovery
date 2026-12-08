<?php
if (!defined('ABSPATH')) { exit; }

class ARNSMTCLARC_Backup_Recommendation_Engine {
    public static function build(array $state = array()) {
        $health = ARNSMTCLARC_Backup_Health_Analyzer::analyze();
        $settings = ARNSMTCLARC_Settings_Manager::get_settings();
        $recommendations = array();
        if (empty($health['latest_backup_id'])) {
            $recommendations[] = self::item('critical', 'create_full_backup', __('Create your first full backup before continuing maintenance work.', 'arn-smart-cleanup-and-recovery'), true);
        } elseif (($health['latest_backup_age_hours'] ?? 0) > (max(1, absint($settings['backup_max_age_days'] ?? 7)) * 24)) {
            $recommendations[] = self::item('high', 'refresh_backup', __('Latest backup is stale. Create a fresh backup before cleanup, updates or migration.', 'arn-smart-cleanup-and-recovery'), true);
        }
        // With "Backup before cleanup" on, the cleanup takes its own database backup.
        if (empty($settings['backup_before_cleanup']) && self::any_scope_has_pending_safe_cleanup()) {
            $recommendations[] = self::item('medium', 'backup_before_cleanup', __('Safe cleanup candidates are ready. Create a backup before running cleanup.', 'arn-smart-cleanup-and-recovery'), true);
        }
        if (!empty($health['issues'])) {
            foreach ($health['issues'] as $issue) {
                $recommendations[] = self::item($issue['severity'] ?? 'medium', 'backup_health_issue', $issue['message'] ?? __('Review backup health.', 'arn-smart-cleanup-and-recovery'), false);
            }
        }
        if (empty($recommendations)) {
            $recommendations[] = self::item('info', 'backup_ok', __('Backup layer is healthy. No urgent backup action is required.', 'arn-smart-cleanup-and-recovery'), false);
        }
        return array(
            'health' => $health,
            'recommendations' => $recommendations,
            'policy' => array(
                'scheduled_backup' => !empty($settings['scheduled_backup']),
                'backup_schedule_frequency' => $settings['backup_schedule_frequency'] ?? 'weekly',
                'backup_schedule_type' => $settings['backup_schedule_type'] ?? 'full',
                'backup_before_cleanup' => !empty($settings['backup_before_cleanup']),
                'retention_count' => absint($settings['backup_retention_count'] ?? 5),
                'max_age_days' => absint($settings['backup_max_age_days'] ?? 7),
            ),
            'generated_at' => current_time('mysql'),
        );
    }

    private static function any_scope_has_pending_safe_cleanup() {
        foreach (ARNSMTCLARC_Scope_Registry::all() as $scope) {
            $flow = ARNSMTCLARC_State_Manager::get_flow($scope);
            if (absint($flow['safe_item_count'] ?? 0) > 0 && empty($flow['cleanup_id'])) {
                return true;
            }
        }
        return false;
    }

    private static function item($severity, $action, $message, $primary = false) {
        return array(
            'severity' => sanitize_key($severity),
            'action' => sanitize_key($action),
            'message' => sanitize_text_field($message),
            'primary' => (bool) $primary,
        );
    }
}
