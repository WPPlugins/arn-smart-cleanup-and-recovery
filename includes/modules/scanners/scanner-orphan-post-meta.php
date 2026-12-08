<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Scanner_Orphan_Post_Meta extends ARNSMTCLARC_Base_Scanner {
    /** Rows listed per scan; the query asks for one more to see whether the site has more. */
    const LIMIT = 200;

    public function get_module() {
        return 'orphan-post-meta';
    }

    public function scan($scope) {
        global $wpdb;
        $items = array();
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT pm.meta_id, pm.post_id, pm.meta_key FROM {$wpdb->postmeta} pm LEFT JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE p.ID IS NULL LIMIT %d",
                self::LIMIT + 1
            ),
            ARRAY_A
        );
        $more = $this->over_limit($rows, self::LIMIT);
        foreach ((array) $rows as $row) {
            $meta_key = (string) ($row['meta_key'] ?? '');
            $items[] = $this->build_item('orphan-post-meta', 'orphan_post_meta', 'postmeta_' . absint($row['meta_id'] ?? 0), __('Orphan post meta', 'arn-smart-cleanup-and-recovery'), 'medium', 'medium', 88, array(
                'title' => sprintf(__('Orphan post meta: %s', 'arn-smart-cleanup-and-recovery'), $meta_key ?: __('unknown key', 'arn-smart-cleanup-and-recovery')),
                'description' => __('Post meta row references a post that no longer exists.', 'arn-smart-cleanup-and-recovery'),
                'meta_id' => absint($row['meta_id'] ?? 0),
                'post_id' => absint($row['post_id'] ?? 0),
                'meta_key' => sanitize_text_field($meta_key),
                'cleanup_mode' => 'orphan_post_meta_cleanup',
                'deletable' => true,
            ));
        }
        if ($more) {
            $items[] = $this->limit_note(self::LIMIT);
        }

        return $items;
    }
}
