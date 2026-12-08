<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) { exit; }

class ARNSMTCLARC_Backup_Health_Analyzer {
    public static function analyze() {
        $stats = ARNSMTCLARC_Backup_Repository::stats();
        $latest = ARNSMTCLARC_Backup_Repository::latest(10);
        $settings = ARNSMTCLARC_Settings_Manager::get_settings();
        $storage = ARNSMTCLARC_Backup_Storage::base_dir();
        $now = time();
        $last = !empty($latest) ? $latest[0] : array();
        $last_ts = !empty($last['completed_at']) ? strtotime($last['completed_at']) : (!empty($last['created_at']) ? strtotime($last['created_at']) : 0);
        $age_hours = $last_ts ? round(($now - $last_ts) / HOUR_IN_SECONDS, 1) : null;
        $failed_recent = 0;
        $corrupted = 0;
        foreach ($latest as $row) {
            if (($row['status'] ?? '') === 'failed') { $failed_recent++; }
            if (!empty($row['backup_id'])) {
                $verify = ARNSMTCLARC_Backup_Manager::verify_silent($row['backup_id']);
                if (is_array($verify) && empty($verify['restore_ready'])) { $corrupted++; }
            }
        }
        $disk_free = function_exists('disk_free_space') && $storage ? @disk_free_space($storage) : 0;
        $disk_total = function_exists('disk_total_space') && $storage ? @disk_total_space($storage) : 0;
        $storage_used = isset($stats['size_bytes']) ? (int) $stats['size_bytes'] : 0;
        $free_ratio = $disk_total > 0 ? round(($disk_free / $disk_total) * 100, 1) : null;
        $issues = array();
        $score = 100;
        $max_age = max(1, absint($settings['backup_max_age_days'] ?? 7));
        if (!$last) {
            $issues[] = array('severity' => 'critical', 'message' => __('No backup has been created yet.', 'arn-smart-cleanup-and-recovery'));
            $score -= 45;
        } elseif ($age_hours !== null && $age_hours > ($max_age * 24)) {
            $issues[] = array('severity' => 'high', 'message' => sprintf(__('Latest backup is older than %d days.', 'arn-smart-cleanup-and-recovery'), $max_age));
            $score -= 25;
        }
        if ($failed_recent > 0) {
            $issues[] = array('severity' => 'medium', 'message' => sprintf(__('%d recent backup(s) failed.', 'arn-smart-cleanup-and-recovery'), $failed_recent));
            $score -= min(25, $failed_recent * 8);
        }
        if ($corrupted > 0) {
            $issues[] = array('severity' => 'high', 'message' => sprintf(__('%d backup(s) failed restore-readiness verification.', 'arn-smart-cleanup-and-recovery'), $corrupted));
            $score -= min(35, $corrupted * 12);
        }
        if ($free_ratio !== null && $free_ratio < 10) {
            $issues[] = array('severity' => 'critical', 'message' => __('Backup storage disk free space is below 10%.', 'arn-smart-cleanup-and-recovery'));
            $score -= 30;
        } elseif ($free_ratio !== null && $free_ratio < 20) {
            $issues[] = array('severity' => 'medium', 'message' => __('Backup storage disk free space is below 20%.', 'arn-smart-cleanup-and-recovery'));
            $score -= 12;
        }
        $score = max(0, min(100, $score));
        return array(
            'score' => $score,
            'band' => self::band($score),
            'latest_backup_id' => $last['backup_id'] ?? '',
            'latest_backup_type' => $last['backup_type'] ?? '',
            'latest_backup_age_hours' => $age_hours,
            'total_backups' => (int) ($stats['total'] ?? 0),
            'completed_backups' => (int) ($stats['completed'] ?? 0),
            'failed_backups' => (int) ($stats['failed'] ?? 0),
            'storage_used_bytes' => $storage_used,
            'disk_free_bytes' => (int) $disk_free,
            'disk_free_percent' => $free_ratio,
            'issues' => $issues,
            'checked_at' => current_time('mysql'),
        );
    }

    private static function band($score) {
        if ($score >= 90) { return 'Excellent'; }
        if ($score >= 75) { return 'Good'; }
        if ($score >= 60) { return 'Needs Attention'; }
        if ($score >= 40) { return 'Risky'; }
        return 'Critical';
    }
}
