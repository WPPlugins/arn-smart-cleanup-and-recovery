<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Exports/imports what the architecture actually persists:
 * `ARNSMTCLARC_Settings_Manager` (its own option) and the confirmed
 * environment profile, which lives inside the single
 * `ARNSMTCLARC_State_Manager` option rather than a standalone one.
 *
 * Runtime records (queue/logs/scan results/reports/snapshots/cleanup/
 * verify history) are deliberately excluded.
 */
class ARNSMTCLARC_Config_Portability {
    const EXPORT_SCHEMA = 'arnsmtclarc-config-v2';

    /**
     * Settings that work as credentials (anyone holding the URL/token can post to
     * the channel). They are left out of the export file; on import
     * Settings_Manager::update_settings() keeps the target site's own values for
     * keys that are not in the file.
     */
    const SECRET_SETTINGS = array('notify_webhook_url', 'notify_slack_webhook', 'notify_discord_webhook', 'notify_telegram_bot_token');

    /**
     * Settings that only this site's administrator decides: an imported file must
     * never switch on data deletion at plugin removal. Not exported, ignored on import.
     */
    const SITE_ONLY_SETTINGS = array('delete_data_on_uninstall');

    public static function build_export_payload() {
        $settings = ARNSMTCLARC_Settings_Manager::get_settings();
        foreach (array_merge(self::SECRET_SETTINGS, self::SITE_ONLY_SETTINGS) as $excluded) {
            unset($settings[$excluded]);
        }
        $data = array(
            'settings' => $settings,
        );

        if (ARNSMTCLARC_State_Manager::is_profile_confirmed()) {
            $data['confirmed_profile'] = ARNSMTCLARC_State_Manager::get_confirmed_profile();
        }

        $payload = array(
            'schema' => self::EXPORT_SCHEMA,
            'plugin' => 'arn-smart-cleanup-and-recovery',
            'plugin_version' => ARNSMTCLARC_VERSION,
            'exported_at' => current_time('mysql'),
            'site_url' => home_url('/'),
            'description' => 'Cleanup and Recovery configuration export. Runtime data and notification credentials are not included.',
            'excluded_secrets' => self::SECRET_SETTINGS,
            'excluded_runtime_data' => array(
                'queue_jobs',
                'logs',
                'reports',
                'snapshots',
                'history',
                'scan_results',
                'cleanup_results',
                'verify_results',
                'audit_results',
            ),
            'data' => $data,
        );

        $payload['checksum'] = self::checksum($payload['data']);

        return $payload;
    }

    /**
     * Streams the export straight to the browser and exits - called from
     * the admin_post_arnsmtclarc_export_config hook, the same "raw download
     * can't go through the JSON Command Bus" exception documented on
     * Backup_Manager::stream_download().
     */
    public static function stream_export() {
        // Raw download (not JSON): a locked product ends with a plain 403.
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'));
        }

        $payload = self::build_export_payload();
        $filename = 'arnsmtclarc-config-' . gmdate('Ymd-His') . '.json';

        ARNSMTCLARC_Logger::info('settings_portability', 'Configuration export downloaded.', array(
            'filename' => $filename,
            'checksum' => $payload['checksum'] ?? '',
        ));

        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        echo wp_json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /**
     * The "config_file" upload of the current command request, each field
     * sanitized and validated where it is read: the name as a file name, the
     * size and the error code as integers, and the temporary path only when PHP
     * reports it as a file uploaded in this request. The MIME type the browser
     * sends is not used. Command_Bus::dispatch() checks the nonce
     * (check_ajax_referer) and the capability before any command runs.
     *
     * @return array{name:string,tmp_name:string,size:int,error:int}|WP_Error
     */
    public static function uploaded_config_file() {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- the nonce is checked by check_ajax_referer() in Command_Bus::dispatch() before a command reads the upload.
        if (!is_string($_FILES['config_file']['name'] ?? null)
            || !is_string($_FILES['config_file']['tmp_name'] ?? null)
            || !is_int($_FILES['config_file']['size'] ?? null)
            || !is_int($_FILES['config_file']['error'] ?? null)) {
            return new WP_Error('arnsmtclarc_config_invalid_upload', __('Select one JSON configuration file to import.', 'arn-smart-cleanup-and-recovery'));
        }

        $file = array(
            'name' => sanitize_file_name(wp_unslash($_FILES['config_file']['name'])),
            'tmp_name' => '',
            'size' => absint($_FILES['config_file']['size']),
            'error' => absint($_FILES['config_file']['error']),
        );

        // PHP sets tmp_name itself and does not slash it; wp_unslash() would break a
        // Windows path, so it is only sanitized and then must be this request's upload.
        $tmp_name = sanitize_text_field($_FILES['config_file']['tmp_name']);
        // phpcs:enable WordPress.Security.NonceVerification.Missing
        if ($tmp_name !== '' && is_uploaded_file($tmp_name)) {
            $file['tmp_name'] = $tmp_name;
        }

        return $file;
    }

    public static function parse_uploaded_file($file) {
        if (is_wp_error($file)) {
            return $file;
        }
        // The upload error code comes first, so a file refused by PHP (for example too large) says so.
        if (is_array($file) && !empty($file['error'])) {
            return new WP_Error('arnsmtclarc_config_upload_error', __('Configuration upload failed.', 'arn-smart-cleanup-and-recovery'));
        }

        if (empty($file) || !is_array($file) || empty($file['tmp_name'])) {
            return new WP_Error('arnsmtclarc_config_missing_file', __('No configuration file was uploaded.', 'arn-smart-cleanup-and-recovery'));
        }

        // Only a file PHP received in this request is read, never a path sent in the form.
        if (!is_uploaded_file($file['tmp_name'])) {
            return new WP_Error('arnsmtclarc_config_not_uploaded', __('No configuration file was uploaded.', 'arn-smart-cleanup-and-recovery'));
        }

        $name = isset($file['name']) ? sanitize_file_name($file['name']) : '';
        if (strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'json') {
            return new WP_Error('arnsmtclarc_config_invalid_extension', __('Only JSON configuration files can be imported.', 'arn-smart-cleanup-and-recovery'));
        }

        $size = isset($file['size']) ? (int) $file['size'] : 0;
        if ($size > 1024 * 1024) {
            return new WP_Error('arnsmtclarc_config_too_large', __('Configuration file is too large. Maximum size is 1 MB.', 'arn-smart-cleanup-and-recovery'));
        }

        $raw = file_get_contents($file['tmp_name']);
        if (!is_string($raw) || trim($raw) === '') {
            return new WP_Error('arnsmtclarc_config_empty', __('Configuration file is empty.', 'arn-smart-cleanup-and-recovery'));
        }

        $payload = json_decode($raw, true);
        if (!is_array($payload)) {
            return new WP_Error('arnsmtclarc_config_invalid_json', __('Configuration file is not valid JSON.', 'arn-smart-cleanup-and-recovery'));
        }

        return self::validate_payload($payload);
    }

    public static function validate_payload($payload) {
        if (!is_array($payload)) {
            return new WP_Error('arnsmtclarc_config_invalid_payload', __('Configuration payload is invalid.', 'arn-smart-cleanup-and-recovery'));
        }

        if (($payload['schema'] ?? '') !== self::EXPORT_SCHEMA || ($payload['plugin'] ?? '') !== 'arn-smart-cleanup-and-recovery') {
            return new WP_Error('arnsmtclarc_config_wrong_schema', __('This file is not a Cleanup and Recovery configuration export.', 'arn-smart-cleanup-and-recovery'));
        }

        if (empty($payload['data']) || !is_array($payload['data'])) {
            return new WP_Error('arnsmtclarc_config_no_data', __('Configuration export has no importable data.', 'arn-smart-cleanup-and-recovery'));
        }

        if (!empty($payload['checksum'])) {
            $expected = self::checksum($payload['data']);
            if (!hash_equals((string) $expected, (string) $payload['checksum'])) {
                return new WP_Error('arnsmtclarc_config_checksum_failed', __('Configuration checksum verification failed.', 'arn-smart-cleanup-and-recovery'));
            }
        }

        return $payload;
    }

    public static function preview_payload($payload) {
        $payload = self::validate_payload($payload);
        if (is_wp_error($payload)) {
            return $payload;
        }

        $data = $payload['data'];
        $sections = array();
        foreach (self::section_labels() as $section => $label) {
            $incoming = isset($data[$section]) && is_array($data[$section]) ? $data[$section] : array();
            $sections[] = array(
                'section' => $section,
                'label' => $label,
                'incoming_keys' => count($incoming),
                'will_import' => !empty($incoming),
            );
        }

        return array(
            'schema' => $payload['schema'],
            'plugin_version' => sanitize_text_field($payload['plugin_version'] ?? ''),
            'exported_at' => sanitize_text_field($payload['exported_at'] ?? ''),
            'site_url' => esc_url_raw($payload['site_url'] ?? ''),
            'checksum' => sanitize_text_field($payload['checksum'] ?? ''),
            'sections' => $sections,
            'runtime_excluded' => isset($payload['excluded_runtime_data']) && is_array($payload['excluded_runtime_data']) ? array_map('sanitize_key', $payload['excluded_runtime_data']) : array(),
        );
    }

    public static function import_payload($payload) {
        $payload = self::validate_payload($payload);
        if (is_wp_error($payload)) {
            return $payload;
        }

        $data = $payload['data'];
        $imported = array();

        // Settings use the existing sanitizer so normal UI and import rules stay identical.
        if (isset($data['settings']) && is_array($data['settings'])) {
            $settings = $data['settings'];
            foreach (self::SITE_ONLY_SETTINGS as $site_only) {
                unset($settings[$site_only]);
            }
            // A network site administrator who is not a Super Admin cannot set the
            // backup schedule, backup folder or mirror through Settings either (Save_Backup_Policy_Command).
            if (!ARNSMTCLARC_Backup_Manager::current_user_can_manage_type('files')) {
                foreach (ARNSMTCLARC_Save_Backup_Policy_Command::FIELDS as $backup_field) {
                    unset($settings[$backup_field]);
                }
            }
            ARNSMTCLARC_Settings_Manager::update_settings($settings);
            $imported[] = 'settings';
        }

        if (isset($data['confirmed_profile']) && is_array($data['confirmed_profile']) && !empty($data['confirmed_profile'])) {
            ARNSMTCLARC_State_Manager::confirm_profile(self::sanitize_recursive($data['confirmed_profile']));
            ARNSMTCLARC_State_Manager::mark_setup_completed();
            $imported[] = 'confirmed_profile';
        }

        ARNSMTCLARC_Logger::info('settings_portability', 'Configuration import completed.', array(
            'sections' => $imported,
            'source_version' => sanitize_text_field($payload['plugin_version'] ?? ''),
            'source_site' => esc_url_raw($payload['site_url'] ?? ''),
        ));

        return array(
            'imported_sections' => $imported,
            'imported_at' => current_time('mysql'),
        );
    }

    private static function section_labels() {
        return array(
            'settings' => __('Global settings', 'arn-smart-cleanup-and-recovery'),
            'confirmed_profile' => __('Confirmed environment profile', 'arn-smart-cleanup-and-recovery'),
        );
    }

    /**
     * Sanitizes an environment profile (imported or confirmed in the Setup
     * Wizard): keys with sanitize_key(), strings with sanitize_text_field(),
     * booleans, numbers and null kept as they are.
     */
    public static function sanitize_recursive($value) {
        if (is_array($value)) {
            $clean = array();
            foreach ($value as $key => $item) {
                $clean_key = is_string($key) ? sanitize_key($key) : $key;
                $clean[$clean_key] = self::sanitize_recursive($item);
            }
            return $clean;
        }

        if (is_bool($value) || is_int($value) || is_float($value) || $value === null) {
            return $value;
        }

        return sanitize_text_field((string) $value);
    }

    private static function checksum($data) {
        return hash('sha256', wp_json_encode($data));
    }
}
