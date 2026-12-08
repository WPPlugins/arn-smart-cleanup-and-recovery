<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Emergency_Maintenance_Mode {
    const OPTION_KEY = 'arnsmtclarc_emergency_maintenance';

    /**
     * Maintenance ends on its own this many seconds after it was switched on or
     * last renewed. A restore renews it while it makes progress, so a restore
     * request that dies never leaves the site in maintenance for good.
     */
    const TTL = 900;

    public static function register_hooks() {
        add_action('template_redirect', array(__CLASS__, 'maybe_render_maintenance'), 0);
        add_action('admin_notices', array(__CLASS__, 'admin_notice'));
    }

    public static function enable($reason = '') {
        update_option(self::OPTION_KEY, array(
            'enabled' => true,
            'reason' => sanitize_text_field($reason),
            'enabled_at' => current_time('mysql'),
            'expires_at' => time() + self::TTL,
            'user_id' => get_current_user_id(),
        ), false);
    }

    /**
     * Keeps maintenance on for another TTL seconds. Switches it on again when it
     * has already ended or its row is gone, so a long restore step never leaves
     * the rest of the restore without maintenance.
     */
    public static function refresh($reason = '') {
        $status = get_option(self::OPTION_KEY, array());
        if (!is_array($status) || empty($status['enabled'])) {
            self::enable($reason);
            return;
        }

        $status['expires_at'] = time() + self::TTL;
        update_option(self::OPTION_KEY, $status, false);
    }

    public static function disable() {
        delete_option(self::OPTION_KEY);
        // delete_option() leaves the cache alone when the row is already gone, for
        // example after a database restore replaced the options table; a persistent
        // object cache would then keep serving the flag.
        wp_cache_delete(self::OPTION_KEY, 'options');
    }

    /**
     * The active maintenance window, or an empty array. A flag that has run past
     * its end time, or one without an end time (left by an earlier build or
     * brought back from an older database), is not active.
     */
    public static function status() {
        $status = get_option(self::OPTION_KEY, array());
        if (!is_array($status) || empty($status['enabled']) || (int) ($status['expires_at'] ?? 0) <= time()) {
            return array();
        }
        return $status;
    }

    public static function is_enabled() {
        return !empty(self::status());
    }

    public static function maybe_render_maintenance() {
        if (!self::is_enabled()) {
            return;
        }
        if (is_user_logged_in() && current_user_can('manage_options')) {
            return;
        }
        status_header(503);
        nocache_headers();
        header('Retry-After: 600');

        wp_enqueue_style(
            'arnsmtclarc-maintenance',
            ARNSMTCLARC_URL . 'assets/css/maintenance.css',
            array(),
            ARNSMTCLARC_VERSION
        );

        echo '<!doctype html><html><head><meta charset="utf-8">';
        echo '<title>' . esc_html__('Maintenance', 'arn-smart-cleanup-and-recovery') . '</title>';
        wp_print_styles('arnsmtclarc-maintenance');
        echo '</head><body><main class="arnsmtclarc-maintenance-box">';
        echo '<h1>' . esc_html__('Site maintenance in progress', 'arn-smart-cleanup-and-recovery') . '</h1>';
        echo '<p>' . esc_html__('The site is temporarily in recovery mode. Please check again shortly.', 'arn-smart-cleanup-and-recovery') . '</p>';
        echo '</main></body></html>';
        exit;
    }

    public static function admin_notice() {
        if (!self::is_enabled() || !current_user_can('manage_options')) {
            return;
        }
        $status = self::status();
        echo '<div class="notice notice-warning"><p><strong>ARN Smart Cleanup and Recovery:</strong> ' . esc_html__('Emergency maintenance mode is active.', 'arn-smart-cleanup-and-recovery') . ' ' . esc_html($status['reason'] ?? '') . '</p></div>';
    }
}
