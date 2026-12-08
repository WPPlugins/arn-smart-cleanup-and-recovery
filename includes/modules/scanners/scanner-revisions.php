<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Scanner_Revisions extends ARNSMTCLARC_Base_Scanner {
    /** Rows listed per scan; the query asks for one more to see whether the site has more. */
    const LIMIT = 500;

    public function get_module() {
        return 'revisions';
    }

    public function scan($scope) {
        global $wpdb;

        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ID, post_parent, post_title, post_modified_gmt
                 FROM {$wpdb->posts}
                 WHERE post_type = 'revision'
                 AND post_name NOT LIKE %s
                 ORDER BY ID DESC
                 LIMIT %d",
                '%' . $wpdb->esc_like('-autosave') . '%',
                self::LIMIT + 1
            ),
            ARRAY_A
        );
        $more = $this->over_limit($rows, self::LIMIT);

        $items = array();

        foreach ($rows as $row) {
            $title = $row['post_title'] ? $row['post_title'] : sprintf(__('Revision #%d', 'arn-smart-cleanup-and-recovery'), (int) $row['ID']);

            $items[] = $this->build_item(
                $this->get_module(),
                'revision',
                'revision_' . (int) $row['ID'],
                $title,
                'low',
                'low',
                90,
                array(
                    'post_id' => (int) $row['ID'],
                    'post_parent' => (int) $row['post_parent'],
                    'modified_gmt' => sanitize_text_field($row['post_modified_gmt']),
                    'description' => __('WordPress revision detected. Cleanup runs only after Preview creates a valid preview_id.', 'arn-smart-cleanup-and-recovery'),
                )
            );
        }

        if ($more) {
            $items[] = $this->limit_note(self::LIMIT);
        }

        return $items;
    }
}
