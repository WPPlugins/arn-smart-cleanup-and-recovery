<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment, WordPress.WP.I18n.UnorderedPlaceholdersText
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Recovery_Advisor {
    public static function build() {
        $backups = ARNSMTCLARC_Backup_Repository::latest(20);
        $stats = ARNSMTCLARC_Backup_Repository::stats();
        $recommendations = array();
        $latest_ready = null;

        foreach ($backups as $backup) {
            if (!empty($backup['restore_ready']) && ($backup['status'] ?? '') === 'completed') {
                $latest_ready = $backup;
                break;
            }
        }

        if (!$latest_ready) {
            $recommendations[] = array(
                'severity' => 'critical',
                'message' => __('No restore-ready backup exists. Create a full backup before risky maintenance work.', 'arn-smart-cleanup-and-recovery'),
            );
        } else {
            $age_days = self::age_days($latest_ready['created_at'] ?? '');
            $recommendations[] = array(
                'severity' => $age_days > 7 ? 'warning' : 'info',
                'message' => sprintf(__('Latest restore-ready backup: %s (%s days old).', 'arn-smart-cleanup-and-recovery'), $latest_ready['backup_id'], (string) $age_days),
            );
        }

        if (!empty($stats['failed'])) {
            $recommendations[] = array(
                'severity' => 'warning',
                'message' => sprintf(__('%d failed backup record(s) need review or deletion.', 'arn-smart-cleanup-and-recovery'), (int) $stats['failed']),
            );
        }

        $active_locks = ARNSMTCLARC_Queue_Lock_Manager::active();
        if (!empty($active_locks)) {
            $recommendations[] = array(
                'severity' => 'warning',
                'message' => __('A Cleanup and Recovery operation lock is active. Restore should wait until operations finish.', 'arn-smart-cleanup-and-recovery'),
            );
        }

        $maintenance = ARNSMTCLARC_Emergency_Maintenance_Mode::status();

        return array(
            'latest_restore_ready' => $latest_ready ? $latest_ready['backup_id'] : '',
            'stats' => $stats,
            'maintenance_mode' => $maintenance,
            'recommendations' => $recommendations,
        );
    }

    private static function age_days($mysql_date) {
        if (!$mysql_date) {
            return 999;
        }
        $ts = strtotime($mysql_date . ' UTC');
        if (!$ts) {
            return 999;
        }
        return max(0, (int) floor((time() - $ts) / DAY_IN_SECONDS));
    }
}
