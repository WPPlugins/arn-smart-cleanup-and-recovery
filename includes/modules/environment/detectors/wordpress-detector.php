<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_WordPress_Detector {
    public function detect() {
        global $wp_version;

        return array(
            'wp_version' => sanitize_text_field($wp_version),
            'multisite' => is_multisite(),
            'locale' => sanitize_text_field(get_locale()),
            'debug_mode' => defined('WP_DEBUG') && WP_DEBUG,
            'cron_disabled' => defined('DISABLE_WP_CRON') && DISABLE_WP_CRON,
            'cron_event_count' => $this->cron_event_count(),
            'object_cache' => wp_using_ext_object_cache(),
            'rest_url' => esc_url_raw(rest_url()),
            'home_url' => esc_url_raw(home_url()),
            'site_url' => esc_url_raw(site_url()),
            'admin_email_set' => (bool) get_option('admin_email'),
            'timezone' => sanitize_text_field(wp_timezone_string()),
        );
    }

    /**
     * Feeds intelligence/wordpress-intelligence.php's cron_load tier.
     */
    private function cron_event_count() {
        $count = 0;
        $crons = function_exists('_get_cron_array') ? _get_cron_array() : array();

        foreach ((array) $crons as $timestamp => $hooks) {
            if (!is_numeric($timestamp)) {
                continue; // skips the 'version' key _get_cron_array() includes
            }
            foreach ((array) $hooks as $instances) {
                $count += count((array) $instances);
            }
        }

        return $count;
    }
}
