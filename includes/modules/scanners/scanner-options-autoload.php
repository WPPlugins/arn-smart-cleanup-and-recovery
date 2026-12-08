<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Scanner_Options_Autoload extends ARNSMTCLARC_Base_Scanner {
    /** Rows listed per scan; the query asks for one more to see whether the site has more. */
    const LIMIT = 100;

    public function get_module() {
        return 'options-autoload';
    }

    public function scan($scope) {
        global $wpdb;
        $items = array();
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT option_name, LENGTH(option_value) AS bytes FROM {$wpdb->options} WHERE autoload IN ('yes', 'on', 'auto-on', 'auto') AND LENGTH(option_value) > 102400 ORDER BY LENGTH(option_value) DESC LIMIT %d",
                self::LIMIT + 1
            ),
            ARRAY_A
        );
        $more = $this->over_limit($rows, self::LIMIT);
        foreach ((array) $rows as $row) {
            $option_name = (string) ($row['option_name'] ?? '');
            $bytes = absint($row['bytes'] ?? 0);
            $items[] = $this->build_item('options-autoload', 'heavy_autoload_option', 'autoload_' . md5($option_name), __('Heavy autoload option', 'arn-smart-cleanup-and-recovery'), $bytes > 1048576 ? 'high' : 'medium', $bytes > 1048576 ? 'high' : 'medium', 78, array(
                'title' => sprintf(__('Heavy autoload option: %s', 'arn-smart-cleanup-and-recovery'), $option_name),
                'description' => __('Large autoloaded option can slow every request. This is advisory/review-only unless a registry adapter explicitly marks it safe.', 'arn-smart-cleanup-and-recovery'),
                'option_name' => sanitize_text_field($option_name),
                'bytes' => $bytes,
                'cleanup_mode' => 'autoload_review',
                'deletable' => false,
            ));
        }
        if ($more) {
            $items[] = $this->limit_note(self::LIMIT);
        }

        return $items;
    }
}
