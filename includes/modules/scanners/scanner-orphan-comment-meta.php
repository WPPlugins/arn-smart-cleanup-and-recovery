<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Scanner_Orphan_Comment_Meta extends ARNSMTCLARC_Base_Scanner {
    /** Rows listed per scan; the query asks for one more to see whether the site has more. */
    const LIMIT = 200;

    public function get_module() {
        return 'orphan-comment-meta';
    }

    public function scan($scope) {
        global $wpdb;
        $items = array();
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT cm.meta_id, cm.comment_id, cm.meta_key FROM {$wpdb->commentmeta} cm LEFT JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id WHERE c.comment_ID IS NULL LIMIT %d",
                self::LIMIT + 1
            ),
            ARRAY_A
        );
        $more = $this->over_limit($rows, self::LIMIT);
        foreach ((array) $rows as $row) {
            $meta_key = (string) ($row['meta_key'] ?? '');
            $items[] = $this->build_item('orphan-comment-meta', 'orphan_comment_meta', 'commentmeta_' . absint($row['meta_id'] ?? 0), __('Orphan comment meta', 'arn-smart-cleanup-and-recovery'), 'medium', 'medium', 88, array(
                'title' => sprintf(__('Orphan comment meta: %s', 'arn-smart-cleanup-and-recovery'), $meta_key ?: __('unknown key', 'arn-smart-cleanup-and-recovery')),
                'description' => __('Comment meta row references a comment that no longer exists.', 'arn-smart-cleanup-and-recovery'),
                'meta_id' => absint($row['meta_id'] ?? 0),
                'comment_id' => absint($row['comment_id'] ?? 0),
                'meta_key' => sanitize_text_field($meta_key),
                'cleanup_mode' => 'orphan_comment_meta_cleanup',
                'deletable' => true,
            ));
        }
        if ($more) {
            $items[] = $this->limit_note(self::LIMIT);
        }

        return $items;
    }
}
