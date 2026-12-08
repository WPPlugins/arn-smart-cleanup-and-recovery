<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Central settings store. Backup_Manager/Backup_Scheduler/
 * Backup_Health_Analyzer/Backup_Recommendation_Engine/External_Backup_Manager/
 * Auto_Mode_Manager and Backup_Scheduler are all hard dependents of
 * ARNSMTCLARC_Settings_Manager::get_settings() - no class_exists() guards
 * around any of them, per this codebase's "no silent skip" rule.
 */
class ARNSMTCLARC_Settings_Manager {
    const OPTION_KEY = 'arnsmtclarc_settings';

    public static function ensure_defaults() {
        if (!get_option(self::OPTION_KEY)) {
            add_option(self::OPTION_KEY, self::defaults(), '', false);
        }
    }

    public static function get_settings() {
        $settings = get_option(self::OPTION_KEY, array());

        if (!is_array($settings)) {
            $settings = array();
        }

        $settings = self::move_secrets_to_vault($settings);

        return wp_parse_args($settings, self::defaults());
    }

    /**
     * A notification secret (webhook, Slack or Discord address, Telegram bot token)
     * from the credential vault. On a server that cannot encrypt, a plain value an
     * earlier release saved in the settings option is still used.
     */
    public static function secret($name) {
        $secret = ARNSMTCLARC_Credential_Vault::get($name);
        if ($secret !== '') {
            return $secret;
        }

        $stored = get_option(self::OPTION_KEY, array());
        return is_array($stored) && isset($stored[$name]) ? (string) $stored[$name] : '';
    }

    /**
     * @return true|WP_Error
     */
    public static function save_secret($name, $value) {
        return ARNSMTCLARC_Credential_Vault::set($name, $value);
    }

    /** Deletes a saved secret, also a plain value an earlier release left in the settings option. */
    public static function forget_secret($name) {
        ARNSMTCLARC_Credential_Vault::delete(array($name));

        $stored = get_option(self::OPTION_KEY, array());
        if (is_array($stored) && array_key_exists($name, $stored)) {
            unset($stored[$name]);
            update_option(self::OPTION_KEY, $stored, false);
        }
    }

    /**
     * Earlier releases kept the notification secrets in plain text in the settings
     * option. They move into the credential vault on the first read (a plain value is
     * the newer one: only an earlier release writes it); where this server cannot
     * encrypt they stay until it can.
     */
    private static function move_secrets_to_vault(array $settings) {
        $plain = array_intersect_key($settings, array_flip(ARNSMTCLARC_Credential_Vault::names()));
        if (!$plain || !ARNSMTCLARC_Credential_Vault::available()) {
            return $settings;
        }

        foreach ($plain as $name => $value) {
            if ((string) $value !== '') {
                if (is_wp_error(ARNSMTCLARC_Credential_Vault::set($name, (string) $value))) {
                    return $settings;
                }
            }
            unset($settings[$name]);
        }
        update_option(self::OPTION_KEY, $settings, false);

        return $settings;
    }

    public static function defaults() {
        return array(
            'debug_mode' => false,
            // 0 is Automatic: the batch profile's size (Batch_Profile_Manager::current()).
            'batch_size' => 0,
            'auto_mode' => 'disabled',
            'auto_mode_frequency' => 'weekly',
            'notify_on_cleanup' => false,
            'notify_email_enabled' => false,
            'notify_email_to' => '',
            'notify_webhook_enabled' => false,
            'notify_slack_enabled' => false,
            'notify_discord_enabled' => false,
            'notify_telegram_enabled' => false,
            'notify_telegram_chat_id' => '',
            'notify_event_failed_scan' => true,
            'notify_event_cleanup_completed' => true,
            'notify_event_backup_restore' => true,
            'notify_event_auto_mode' => false,
            'notify_rate_limit_minutes' => 60,
            'log_retention_days' => 30,
            'delete_data_on_uninstall' => false,
            'scheduled_backup' => false,
            'backup_schedule_frequency' => 'weekly',
            'backup_schedule_type' => 'full',
            'backup_before_cleanup' => true,
            'backup_retention_count' => 5,
            'backup_max_age_days' => 7,
            'backup_storage_path' => '',
            'external_backup_enabled' => false,
            'external_backup_provider' => 'local_mirror',
            'external_backup_local_path' => '',
        );
    }

    public static function update_settings($raw) {
        $current = self::get_settings();
        $has = static function ($key) use ($raw) {
            return is_array($raw) && array_key_exists($key, $raw);
        };
        $bool = static function ($key, $default = false) use ($raw, $current, $has) {
            return $has($key) ? !empty($raw[$key]) : !empty($current[$key] ?? $default);
        };
        $value = static function ($key, $default = '') use ($raw, $current, $has) {
            return $has($key) ? $raw[$key] : ($current[$key] ?? $default);
        };

        $settings = array(
            'debug_mode' => $bool('debug_mode'),
            'batch_size' => self::sanitize_automatic_number($value('batch_size', 0), 10, 250),
            'auto_mode' => self::sanitize_auto_mode($value('auto_mode', 'disabled')),
            'auto_mode_frequency' => self::sanitize_frequency($value('auto_mode_frequency', 'weekly')),
            'notify_on_cleanup' => $bool('notify_on_cleanup'),
            'notify_email_enabled' => $bool('notify_email_enabled'),
            'notify_email_to' => sanitize_email($value('notify_email_to', '')),
            'notify_webhook_enabled' => $bool('notify_webhook_enabled'),
            'notify_slack_enabled' => $bool('notify_slack_enabled'),
            'notify_discord_enabled' => $bool('notify_discord_enabled'),
            'notify_telegram_enabled' => $bool('notify_telegram_enabled'),
            'notify_telegram_chat_id' => sanitize_text_field($value('notify_telegram_chat_id', '')),
            'notify_event_failed_scan' => $bool('notify_event_failed_scan', true),
            'notify_event_cleanup_completed' => $bool('notify_event_cleanup_completed', true),
            'notify_event_backup_restore' => $bool('notify_event_backup_restore', true),
            'notify_event_auto_mode' => $bool('notify_event_auto_mode'),
            'notify_rate_limit_minutes' => max(5, min(1440, absint($value('notify_rate_limit_minutes', 60)))),
            'log_retention_days' => max(7, min(180, absint($value('log_retention_days', 30)))),
            'delete_data_on_uninstall' => $bool('delete_data_on_uninstall'),
            'scheduled_backup' => $bool('scheduled_backup'),
            'backup_schedule_frequency' => self::sanitize_frequency($value('backup_schedule_frequency', 'weekly')),
            'backup_schedule_type' => self::sanitize_backup_type($value('backup_schedule_type', 'full')),
            'backup_before_cleanup' => $bool('backup_before_cleanup', true),
            'backup_retention_count' => max(1, min(50, absint($value('backup_retention_count', 5)))),
            'backup_max_age_days' => max(1, min(90, absint($value('backup_max_age_days', 7)))),
            'backup_storage_path' => sanitize_text_field($value('backup_storage_path', '')),
            'external_backup_enabled' => $bool('external_backup_enabled'),
            'external_backup_provider' => self::sanitize_external_backup_provider($value('external_backup_provider', 'local_mirror')),
            'external_backup_local_path' => sanitize_text_field($value('external_backup_local_path', '')),
        );

        $settings = wp_parse_args($settings, $current);
        update_option(self::OPTION_KEY, $settings, false);
        ARNSMTCLARC_Backup_Scheduler::sync();
        ARNSMTCLARC_Auto_Mode_Manager::sync_schedule();

        // 0 in batch_size is Automatic.
        ARNSMTCLARC_Logger::info('settings', 'Settings updated.', array(
            'batch_size' => $settings['batch_size'],
            'auto_mode' => $settings['auto_mode'],
            'auto_mode_frequency' => $settings['auto_mode_frequency'],
        ));

        return $settings;
    }

    /**
     * Refusal message for the first number field of $payload that is not a whole
     * number in its range, or '' when every such field is valid. update_settings()
     * would store an empty, zero or non-numeric value as the smallest allowed one
     * without a word (Max backup age 1 day flags every backup stale, notifications
     * may go out every 5 minutes), so the save commands refuse the whole save with
     * it, as they do for the retention count.
     */
    public static function number_field_error(array $payload) {
        $fields = array(
            'notify_rate_limit_minutes' => array(__('Notification rate limit (minutes)', 'arn-smart-cleanup-and-recovery'), 5, 1440),
            'log_retention_days' => array(__('Log retention (days)', 'arn-smart-cleanup-and-recovery'), 7, 180),
            'backup_max_age_days' => array(__('Max backup age (days)', 'arn-smart-cleanup-and-recovery'), 1, 90),
        );
        foreach ($fields as $field => $rule) {
            if (!array_key_exists($field, $payload)) {
                continue;
            }
            $number = $payload[$field];
            if (!is_scalar($number) || !preg_match('/^\d{1,4}$/', trim((string) $number)) || (int) $number < $rule[1] || (int) $number > $rule[2]) {
                return sprintf(
                    /* translators: 1: field name, 2: smallest value, 3: largest value */
                    __('%1$s must be a whole number from %2$d to %3$d, so nothing was saved.', 'arn-smart-cleanup-and-recovery'),
                    $rule[0],
                    $rule[1],
                    $rule[2]
                );
            }
        }
        return '';
    }

    /** An empty field or 0 is Automatic (0); any other value is kept between $min and $max. */
    private static function sanitize_automatic_number($value, $min, $max) {
        $number = absint($value);

        return $number === 0 ? 0 : max($min, min($max, $number));
    }

    private static function sanitize_auto_mode($mode) {
        if (is_bool($mode)) {
            return $mode ? 'safe_auto' : 'disabled';
        }
        $mode = sanitize_key((string) $mode);
        if ($mode === '1' || $mode === 'on' || $mode === 'true') {
            return 'safe_auto';
        }
        $allowed = array('disabled', 'suggest_only', 'approval_required', 'safe_auto', 'scheduled_safe_auto');
        return in_array($mode, $allowed, true) ? $mode : 'disabled';
    }

    private static function sanitize_backup_type($type) {
        $type = sanitize_key($type);
        $allowed = array('database', 'uploads', 'files', 'full');
        return in_array($type, $allowed, true) ? $type : 'full';
    }

    private static function sanitize_frequency($frequency) {
        $frequency = sanitize_key($frequency);
        $allowed = array('daily', 'weekly', 'monthly');

        return in_array($frequency, $allowed, true) ? $frequency : 'weekly';
    }

    private static function sanitize_external_backup_provider($provider) {
        $provider = sanitize_key($provider);
        $allowed = array('local_mirror');

        return in_array($provider, $allowed, true) ? $provider : 'local_mirror';
    }
}
