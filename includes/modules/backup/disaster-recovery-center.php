<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Disaster_Recovery_Center {
    public static function restore_modes() {
        return array(
            'safe_full' => __('Safe full restore', 'arn-smart-cleanup-and-recovery'),
            'database' => __('Database only', 'arn-smart-cleanup-and-recovery'),
            'options' => __('Options table only', 'arn-smart-cleanup-and-recovery'),
            'uploads' => __('Uploads only', 'arn-smart-cleanup-and-recovery'),
            'files' => __('Plugins/themes files only', 'arn-smart-cleanup-and-recovery'),
        );
    }

    public static function prepare_restore($backup_id, $mode = 'safe_full') {
        // backup_id is mixed-case - sanitize_text_field(), not sanitize_key().
        $backup_id = sanitize_text_field($backup_id);
        $mode = self::sanitize_mode($mode);
        $integrity = ARNSMTCLARC_Restore_Integrity_Verifier::verify($backup_id);
        if (is_wp_error($integrity)) {
            return $integrity;
        }

        $manifest = $integrity['manifest'];
        $steps = array(
            array('label' => __('Backup selected', 'arn-smart-cleanup-and-recovery'), 'status' => 'ok'),
            array('label' => __('Manifest integrity checked', 'arn-smart-cleanup-and-recovery'), 'status' => $integrity['restore_ready'] ? 'ok' : 'blocked'),
            array('label' => __('Restore lock will be acquired', 'arn-smart-cleanup-and-recovery'), 'status' => 'pending'),
            array('label' => __('Pre-restore database safety backup will be created', 'arn-smart-cleanup-and-recovery'), 'status' => 'pending'),
            array('label' => __('Emergency maintenance mode can be enabled during restore', 'arn-smart-cleanup-and-recovery'), 'status' => 'optional'),
            array('label' => __('Post-restore verification will run', 'arn-smart-cleanup-and-recovery'), 'status' => 'pending'),
        );

        $warnings = isset($integrity['warnings']) ? $integrity['warnings'] : array();
        if ($mode === 'options') {
            $warnings[] = __('Options-only restore uses REPLACE statements for the options table and does not drop tables.', 'arn-smart-cleanup-and-recovery');
        }
        if (($mode === 'uploads' || $mode === 'files') && empty($manifest['files']['file'])) {
            $warnings[] = __('Selected backup has no files archive for this restore mode.', 'arn-smart-cleanup-and-recovery');
        }
        if (($mode === 'database' || $mode === 'options' || $mode === 'safe_full') && empty($manifest['database']['file'])) {
            $warnings[] = __('Selected backup has no database dump for this restore mode.', 'arn-smart-cleanup-and-recovery');
        }

        return array(
            'backup_id' => $backup_id,
            'mode' => $mode,
            'mode_label' => self::restore_modes()[$mode],
            'can_restore' => !empty($integrity['restore_ready']),
            'integrity' => $integrity,
            'steps' => $steps,
            'warnings' => $warnings,
            'advisor' => ARNSMTCLARC_Recovery_Advisor::build(),
        );
    }

    public static function sanitize_mode($mode) {
        $mode = sanitize_key($mode ?: 'safe_full');
        return array_key_exists($mode, self::restore_modes()) ? $mode : 'safe_full';
    }
}
