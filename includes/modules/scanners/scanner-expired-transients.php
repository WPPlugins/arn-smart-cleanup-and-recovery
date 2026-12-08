<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Scanner_Expired_Transients extends ARNSMTCLARC_Base_Scanner {
    /** Rows listed per scan; the query asks for one more to see whether the site has more. */
    const LIMIT = 500;

    public function get_module() {
        return 'expired-transients';
    }

    public function scan($scope) {
        global $wpdb;

        $transient_timeout_like = $wpdb->esc_like('_transient_timeout_') . '%';
        $site_transient_timeout_like = $wpdb->esc_like('_site_transient_timeout_') . '%';
        $now = time();

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT option_id, option_name, option_value
                 FROM {$wpdb->options}
                 WHERE (option_name LIKE %s OR option_name LIKE %s)
                 AND CAST(option_value AS UNSIGNED) > 0
                 AND CAST(option_value AS UNSIGNED) < %d
                 ORDER BY option_id DESC
                 LIMIT %d",
                $transient_timeout_like,
                $site_transient_timeout_like,
                $now,
                self::LIMIT + 1
            ),
            ARRAY_A
        );
        $more = $this->over_limit($rows, self::LIMIT);

        $items = array();

        foreach ($rows as $row) {
            // Site transients first: '_site_transient_timeout_' contains '_transient_timeout_'.
            $prefix = strpos($row['option_name'], '_site_transient_timeout_') === 0 ? '_site_transient_timeout_' : '_transient_timeout_';
            $transient_key = substr($row['option_name'], strlen($prefix));
            $title = sprintf(__('Expired transient: %s', 'arn-smart-cleanup-and-recovery'), $transient_key);

            $items[] = $this->build_item(
                $this->get_module(),
                'expired_transient',
                'expired_transient_' . md5($row['option_name']),
                $title,
                'low',
                'low',
                95,
                array(
                    'option_id' => (int) $row['option_id'],
                    'option_name' => sanitize_text_field($row['option_name']),
                    'transient_key' => sanitize_text_field($transient_key),
                    'expired_at' => date_i18n('Y-m-d H:i:s', (int) $row['option_value']),
                    'description' => __('Expired transient detected. Safe to remove once approved through Preview and Verify.', 'arn-smart-cleanup-and-recovery'),
                )
            );
        }

        if ($more) {
            $items[] = $this->limit_note(self::LIMIT);
        }

        return $items;
    }
}
