<?php
if (!defined('ABSPATH')) { exit; }

class ARNSMTCLARC_External_Backup_Manager {
    public static function providers() {
        return array(
            new ARNSMTCLARC_External_Backup_Provider_Local_Mirror(),
        );
    }

    public static function sync_backup($backup_id) {
        // backup_id is mixed-case - sanitize_text_field(), not sanitize_key().
        $backup_id = sanitize_text_field($backup_id);
        if ($backup_id === '') {
            return new WP_Error('arnsmtclarc_external_backup_missing', __('Backup record is missing.', 'arn-smart-cleanup-and-recovery'));
        }
        $backup = ARNSMTCLARC_Backup_Repository::get($backup_id);
        if (!$backup) {
            return new WP_Error('arnsmtclarc_external_backup_not_found', __('Backup not found.', 'arn-smart-cleanup-and-recovery'));
        }
        $settings = ARNSMTCLARC_Settings_Manager::get_settings();
        if (empty($settings['external_backup_enabled'])) {
            return array('status' => 'disabled', 'backup_id' => $backup_id);
        }
        $selected = sanitize_key($settings['external_backup_provider'] ?? 'local_mirror');
        foreach (self::providers() as $provider) {
            if ($provider->get_key() !== $selected) { continue; }
            if (!$provider->is_configured($settings)) {
                return new WP_Error('arnsmtclarc_external_backup_unconfigured', __('External backup provider is not configured.', 'arn-smart-cleanup-and-recovery'));
            }
            $result = $provider->push($backup, $settings);
            if (!is_wp_error($result)) {
                ARNSMTCLARC_Logger::info('external_backup', 'Backup synced to external provider.', array('backup_id' => $backup_id, 'provider' => $selected));
                ARNSMTCLARC_History_Repository::add('external_backup_synced', $backup_id, $result);
            }
            return $result;
        }
        return new WP_Error('arnsmtclarc_external_backup_provider_missing', __('External backup provider is unavailable.', 'arn-smart-cleanup-and-recovery'));
    }

    public static function status() {
        $settings = ARNSMTCLARC_Settings_Manager::get_settings();
        $selected = sanitize_key($settings['external_backup_provider'] ?? 'local_mirror');
        $rows = array();
        foreach (self::providers() as $provider) {
            $rows[] = array(
                'provider' => $provider->get_key(),
                'selected' => $provider->get_key() === $selected,
                'configured' => $provider->is_configured($settings),
            );
        }
        return array('enabled' => !empty($settings['external_backup_enabled']), 'selected' => $selected, 'providers' => $rows);
    }
}
