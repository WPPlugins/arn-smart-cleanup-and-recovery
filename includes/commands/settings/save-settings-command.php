<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Command Bus entry point for the General/Automation/
 * Notification/Advanced tabs' save action. Backup-specific fields are
 * saved separately by ARNSMTCLARC_Save_Backup_Policy_Command - both post to
 * the same underlying Settings_Manager option, which merges unknown/
 * missing keys against current settings, so either command can run
 * without clobbering the other's fields.
 */
class ARNSMTCLARC_Save_Settings_Command implements ARNSMTCLARC_Command_Interface {

    private $fields = array(
        'debug_mode',
        'batch_size',
        'auto_mode',
        'auto_mode_frequency',
        'notify_on_cleanup',
        'notify_email_enabled',
        'notify_email_to',
        'notify_webhook_enabled',
        'notify_slack_enabled',
        'notify_discord_enabled',
        'notify_telegram_enabled',
        'notify_telegram_chat_id',
        'notify_event_failed_scan',
        'notify_event_cleanup_completed',
        'notify_event_backup_restore',
        'notify_event_auto_mode',
        'notify_rate_limit_minutes',
        'log_retention_days',
        'delete_data_on_uninstall',
    );

    /**
     * Form field => kind of notification secret. These never go through the settings
     * option: a value is encrypted into the credential vault, an empty field keeps the
     * saved value (the form never shows it) and the field's remove_<field> box deletes it.
     */
    private $secrets = array(
        'notify_webhook_url' => 'url',
        'notify_slack_webhook' => 'url',
        'notify_discord_webhook' => 'url',
        'notify_telegram_bot_token' => 'text',
    );

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        // Every new value is checked before anything is saved.
        $number_error = ARNSMTCLARC_Settings_Manager::number_field_error(array_intersect_key($input, array_flip($this->fields)));
        if ($number_error !== '') {
            throw new ARNSMTCLARC_Command_Exception(esc_html($number_error), 400);
        }
        $new_secrets = array();
        foreach ($this->secrets as $field => $kind) {
            $value = isset($input[$field]) ? trim((string) $input[$field]) : '';
            if ($value === '' || ($input['remove_' . $field] ?? '') === '1') {
                continue;
            }

            $clean = $kind === 'url' ? esc_url_raw($value) : sanitize_text_field($value);
            if ($clean === '') {
                throw new ARNSMTCLARC_Command_Exception(esc_html__('A notification address is not a valid web address, so nothing was saved.', 'arn-smart-cleanup-and-recovery'), 400);
            }
            $new_secrets[$field] = $clean;
        }

        foreach (array_keys($this->secrets) as $field) {
            if (($input['remove_' . $field] ?? '') === '1') {
                ARNSMTCLARC_Settings_Manager::forget_secret($field);
            }
        }
        foreach ($new_secrets as $field => $value) {
            $saved = ARNSMTCLARC_Settings_Manager::save_secret($field, $value);
            if (is_wp_error($saved)) {
                throw new ARNSMTCLARC_Command_Exception(esc_html($saved->get_error_message()), 500);
            }
        }

        $payload = array();
        foreach ($this->fields as $field) {
            if (array_key_exists($field, $input)) {
                $payload[$field] = $input[$field];
            }
        }

        $settings = ARNSMTCLARC_Settings_Manager::update_settings($payload);

        return array(
            'message' => __('Settings saved. Stabilization guards will use the updated thresholds on the next operation.', 'arn-smart-cleanup-and-recovery'),
            'data' => array(
                'settings' => $settings,
                'health' => ARNSMTCLARC_Runtime_Health::report(),
            ),
        );
    }
}
