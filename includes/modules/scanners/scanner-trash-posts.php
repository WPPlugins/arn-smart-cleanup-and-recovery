<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Scanner_Trash_Posts extends ARNSMTCLARC_Base_Scanner {
    /** Rows listed per scan; the query asks for one more to see whether the site has more. */
    const LIMIT = 500;

    public function get_module() {
        return 'trash-posts';
    }

    public function scan($scope) {
        global $wpdb;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ID, post_type, post_title, post_modified_gmt
                 FROM {$wpdb->posts}
                 WHERE post_status = 'trash'
                 ORDER BY ID DESC
                 LIMIT %d",
                self::LIMIT + 1
            ),
            ARRAY_A
        );
        $more = $this->over_limit($rows, self::LIMIT);

        $items = array();

        foreach ($rows as $row) {
            $title = $row['post_title'] ? $row['post_title'] : sprintf(__('Trash item #%d', 'arn-smart-cleanup-and-recovery'), (int) $row['ID']);

            $items[] = $this->build_item(
                $this->get_module(),
                'trash_post',
                'trash_post_' . (int) $row['ID'],
                $title,
                'medium',
                'medium',
                85,
                array(
                    'post_id' => (int) $row['ID'],
                    'post_type' => sanitize_key($row['post_type']),
                    'modified_gmt' => sanitize_text_field($row['post_modified_gmt']),
                    'description' => __('Trash post detected. Safe to remove once approved through Preview and Verify.', 'arn-smart-cleanup-and-recovery'),
                )
            );
        }

        if ($more) {
            $items[] = $this->limit_note(self::LIMIT);
        }

        return $items;
    }
}
