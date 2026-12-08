<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Scanner_Orphan_User_Meta extends ARNSMTCLARC_Base_Scanner {
    /** Rows listed per scan; the query asks for one more to see whether the site has more. */
    const LIMIT = 200;

    public function get_module() {
        return 'orphan-user-meta';
    }

    /**
     * wp_usermeta is shared by every site of a network: there only a Super Admin
     * (manage_network_users) scans and cleans its orphan rows.
     */
    public static function allowed() {
        return !is_multisite() || current_user_can('manage_network_users');
    }

    public function scan($scope) {
        global $wpdb;
        $items = array();
        if (!self::allowed()) {
            return $items;
        }
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT um.umeta_id, um.user_id, um.meta_key FROM {$wpdb->usermeta} um LEFT JOIN {$wpdb->users} u ON u.ID = um.user_id WHERE u.ID IS NULL LIMIT %d",
                self::LIMIT + 1
            ),
            ARRAY_A
        );
        $more = $this->over_limit($rows, self::LIMIT);
        foreach ((array) $rows as $row) {
            $meta_key = (string) ($row['meta_key'] ?? '');
            $items[] = $this->build_item('orphan-user-meta', 'orphan_user_meta', 'usermeta_' . absint($row['umeta_id'] ?? 0), __('Orphan user meta', 'arn-smart-cleanup-and-recovery'), 'medium', 'medium', 86, array(
                'title' => sprintf(__('Orphan user meta: %s', 'arn-smart-cleanup-and-recovery'), $meta_key ?: __('unknown key', 'arn-smart-cleanup-and-recovery')),
                'description' => __('User meta row references a user that no longer exists.', 'arn-smart-cleanup-and-recovery'),
                'meta_id' => absint($row['umeta_id'] ?? 0),
                'user_id' => absint($row['user_id'] ?? 0),
                'meta_key' => sanitize_text_field($meta_key),
                'cleanup_mode' => 'orphan_user_meta_cleanup',
                'deletable' => true,
            ));
        }
        if ($more) {
            $items[] = $this->limit_note(self::LIMIT);
        }

        return $items;
    }
}
