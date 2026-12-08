<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Encrypted storage for the notification secrets: the webhook, Slack and Discord
 * addresses (their tokens are part of the address) and the Telegram bot token.
 *
 * They are never kept in the normal settings option: that option is exported by
 * Config Portability and read all over the admin. Values are encrypted with
 * AES-256-GCM using a dedicated, randomly generated key for this site. The key
 * and encrypted values are stored in separate, non-autoloaded options. Saving
 * requires OpenSSL with AES-256-GCM.
 *
 * A secret can also be fixed in wp-config.php with a constant named
 * ARNSMTCLARC_<NAME> (for example ARNSMTCLARC_NOTIFY_WEBHOOK_URL). A constant wins
 * and is never copied into the database.
 */
class ARNSMTCLARC_Credential_Vault {

    const OPTION = 'arnsmtclarc_credential_vault_v2';
    const KEY_OPTION = 'arnsmtclarc_credential_vault_key';
    const CIPHER = 'aes-256-gcm';

    /** Secret names this vault accepts. */
    public static function names() {
        return array('notify_webhook_url', 'notify_slack_webhook', 'notify_discord_webhook', 'notify_telegram_bot_token');
    }

    public static function available() {
        return function_exists('openssl_encrypt') && in_array(self::CIPHER, openssl_get_cipher_methods(), true);
    }

    /** Whether a constant or a readable saved value exists. */
    public static function has($name) {
        return self::get($name) !== '';
    }

    public static function get($name) {
        if (!in_array($name, self::names(), true)) {
            return '';
        }

        $constant = self::constant_name($name);
        if ($constant !== '') {
            return (string) constant($constant);
        }

        $stored = self::stored();
        if (!isset($stored[$name]) || !is_string($stored[$name]) || !self::available()) {
            return '';
        }

        $raw = base64_decode($stored[$name], true);
        if ($raw === false || strlen($raw) < 29) {
            return '';
        }

        $key = self::key();
        if ($key === '') {
            return '';
        }

        $plain = openssl_decrypt(substr($raw, 28), self::CIPHER, $key, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));

        return $plain === false ? '' : $plain;
    }

    /**
     * @return true|WP_Error
     */
    public static function set($name, $value) {
        if (!in_array($name, self::names(), true)) {
            return new WP_Error('arnsmtclarc_vault_name', __('Unknown secret.', 'arn-smart-cleanup-and-recovery'));
        }
        if (self::constant_name($name) !== '') {
            return true;
        }
        if (!self::available()) {
            return new WP_Error('arnsmtclarc_vault_unavailable', __('This server cannot encrypt secrets (OpenSSL AES-256-GCM is missing), so they were not saved. Define them as constants in wp-config.php instead.', 'arn-smart-cleanup-and-recovery'));
        }

        try {
            $key = self::key(true);
            $iv = $key !== '' ? random_bytes(12) : '';
        } catch (Exception $e) {
            $iv = '';
        }
        $tag = '';
        $cipher = $iv === '' ? false : openssl_encrypt((string) $value, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if ($cipher === false) {
            return new WP_Error('arnsmtclarc_vault_encrypt', __('The secret could not be encrypted, so it was not saved.', 'arn-smart-cleanup-and-recovery'));
        }

        $stored = self::stored();
        $stored[$name] = base64_encode($iv . $tag . $cipher);
        if (!update_option(self::OPTION, $stored, false)) {
            return new WP_Error('arnsmtclarc_vault_save', __('The encrypted secret could not be saved.', 'arn-smart-cleanup-and-recovery'));
        }

        return true;
    }

    /** Deletes the saved values of the given names; constants are not affected. */
    public static function delete(array $names) {
        $stored = array_diff_key(self::stored(), array_flip($names));
        if ($stored) {
            update_option(self::OPTION, $stored, false);
        } else {
            delete_option(self::OPTION);
        }
    }

    private static function stored() {
        $stored = get_option(self::OPTION, array());
        return is_array($stored) ? $stored : array();
    }

    private static function constant_name($name) {
        $constant = 'ARNSMTCLARC_' . strtoupper((string) $name);
        return defined($constant) && (string) constant($constant) !== '' ? $constant : '';
    }

    private static function key($create = false) {
        $encoded = get_option(self::KEY_OPTION);
        if ($encoded === false) {
            $encoded = $create ? self::create_key_option() : self::read_key_option();
        }
        return is_string($encoded) && preg_match('/^[a-f0-9]{64}$/D', $encoded) === 1 ? hex2bin($encoded) : '';
    }

    private static function create_key_option() {
        global $wpdb;

        $candidate = bin2hex(random_bytes(32));
        $suppress_errors = $wpdb->suppress_errors(true);
        try {
            // The option name is unique. A concurrent first save must keep the key that already won.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Atomic insert into the core options table. Both values are prepared, and caches are cleared below.
            $wpdb->query($wpdb->prepare("INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::KEY_OPTION, $candidate));
        } finally {
            $wpdb->suppress_errors($suppress_errors);
        }

        wp_cache_delete(self::KEY_OPTION, 'options');
        wp_cache_delete('notoptions', 'options');

        return self::read_key_option();
    }

    private static function read_key_option() {
        global $wpdb;

        // A cached miss can outlive the winning concurrent insert. Use its actual database value.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table is the core options table. This one read must bypass the option cache.
        return $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::KEY_OPTION));
    }
}
