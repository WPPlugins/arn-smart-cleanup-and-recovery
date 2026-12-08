<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Command Bus entry point for saving the backup-related slice of
 * settings (schedule/retention/external-provider config). Delegates to
 * ARNSMTCLARC_Settings_Manager::update_settings(), which already merges
 * unknown/missing keys against current settings, so passing only the
 * backup-related fields here is safe and doesn't clobber the rest.
 *
 * The backup folder (backup_storage_path) must lie outside the web roots and be
 * writable; it is checked here, before it is saved.
 *
 * Multisite: the backup folder and the mirror folder are server paths and a
 * scheduled backup runs without a user, so a site administrator who is not a
 * Super Admin cannot set those folders and can schedule only the backup types
 * they may run themselves (Backup_Manager::current_user_can_manage_type()).
 */
class ARNSMTCLARC_Save_Backup_Policy_Command implements ARNSMTCLARC_Command_Interface {

    const FIELDS = array(
        'scheduled_backup',
        'backup_schedule_frequency',
        'backup_schedule_type',
        'backup_retention_count',
        'backup_max_age_days',
        'backup_before_cleanup',
        'backup_storage_path',
        'external_backup_enabled',
        'external_backup_provider',
        'external_backup_local_path',
    );

    const DESTINATION_FIELDS = array(
        'backup_storage_path',
        'external_backup_enabled',
        'external_backup_provider',
        'external_backup_local_path',
    );

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        $payload = array();
        foreach (self::FIELDS as $field) {
            if (array_key_exists($field, $input)) {
                $payload[$field] = $input[$field];
            }
        }

        // An empty, zero or non-numeric retention count is refused instead of being
        // stored as 1, which would make the next backup delete all older ones.
        if (array_key_exists('backup_retention_count', $payload)) {
            $count = $payload['backup_retention_count'];
            if (!is_scalar($count) || !preg_match('/^\d{1,2}$/', trim((string) $count)) || (int) $count < 1 || (int) $count > 50) {
                throw new ARNSMTCLARC_Command_Exception(esc_html__('Retention count must be a whole number from 1 to 50, so nothing was saved.', 'arn-smart-cleanup-and-recovery'), 400);
            }
        }
        // The other number fields the same way (Settings_Manager::number_field_error()).
        $number_error = ARNSMTCLARC_Settings_Manager::number_field_error($payload);
        if ($number_error !== '') {
            throw new ARNSMTCLARC_Command_Exception(esc_html($number_error), 400);
        }

        if (!ARNSMTCLARC_Backup_Manager::current_user_can_manage_type('files')) {
            $this->check_site_administrator_policy($payload);
        }

        $storage_path = sanitize_text_field((string) ($payload['backup_storage_path'] ?? ''));
        if ($storage_path !== '') {
            $this->check_storage_path($storage_path);
        }

        $settings = ARNSMTCLARC_Settings_Manager::update_settings($payload);

        return array(
            'message' => __('Backup policy saved.', 'arn-smart-cleanup-and-recovery'),
            'data' => array(
                'settings' => $settings,
                'backup_intelligence' => ARNSMTCLARC_Backup_Recommendation_Engine::build(),
            ),
        );
    }

    private function check_site_administrator_policy(array $payload) {
        if (array_intersect(self::DESTINATION_FIELDS, array_keys($payload))) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Only a Super Admin can set where backups are stored on a multisite network.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        $current = ARNSMTCLARC_Settings_Manager::get_settings();
        $enabled = array_key_exists('scheduled_backup', $payload) ? !empty($payload['scheduled_backup']) : !empty($current['scheduled_backup']);
        $type = array_key_exists('backup_schedule_type', $payload) ? $payload['backup_schedule_type'] : ($current['backup_schedule_type'] ?? 'full');
        if ($enabled && !ARNSMTCLARC_Backup_Manager::current_user_can_manage_type($type)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html(ARNSMTCLARC_Backup_Manager::permission_message()), 403);
        }
    }

    /** Refuses a backup folder inside a web root, or one the web server cannot create or write to. */
    private function check_storage_path($path) {
        $target = ARNSMTCLARC_External_Backup_Provider_Local_Mirror::safe_target($path);
        if ($target === '') {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('The backup folder must be an absolute folder outside the WordPress root, wp-content and the web server document root, so nothing was saved.', 'arn-smart-cleanup-and-recovery'), 400);
        }

        $probe = $target . 'arnsmtclarc-write-check.tmp';
        if (!wp_mkdir_p($target) || file_put_contents($probe, '') === false) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('The web server cannot create or write to this backup folder, so nothing was saved.', 'arn-smart-cleanup-and-recovery'), 400);
        }
        wp_delete_file($probe);
    }
}
