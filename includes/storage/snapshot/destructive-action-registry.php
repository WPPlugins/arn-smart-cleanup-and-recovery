<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * This is the single source of truth for every simple "one row, one
 * primary key" destructive item_type. Snapshot_Manager's before-row capture
 * and Restore_Engine's table allowlist read from this SAME map instead of
 * keeping their own copy - change a table here and both adapters move
 * together, by construction.
 *
 * Deliberately does NOT cover expired_transient
 * (option-store lookup by name, not a numeric-PK table row) - that stays
 * its own explicit path in Snapshot_Manager, same shape as before.
 */
class ARNSMTCLARC_Destructive_Action_Registry {

    /**
     * item_type => array('table' => full table name, 'pk' => primary key
     * column name, 'value_field' => the item payload field holding the PK
     * value). `table` is a callable so it can read the live `$wpdb->prefix`
     * at call time rather than caching a stale prefix.
     */
    public static function table_map() {
        global $wpdb;

        return array(
            'revision'                => array('table' => $wpdb->posts, 'pk' => 'ID', 'value_field' => 'post_id'),
            'autosave'                => array('table' => $wpdb->posts, 'pk' => 'ID', 'value_field' => 'post_id'),
            'trash_post'              => array('table' => $wpdb->posts, 'pk' => 'ID', 'value_field' => 'post_id'),
            'orphan_post_meta'        => array('table' => $wpdb->postmeta, 'pk' => 'meta_id', 'value_field' => 'meta_id'),
            'orphan_comment_meta'     => array('table' => $wpdb->commentmeta, 'pk' => 'meta_id', 'value_field' => 'meta_id'),
            'orphan_user_meta'        => array('table' => $wpdb->usermeta, 'pk' => 'umeta_id', 'value_field' => 'meta_id'),
        );
    }

    public static function for_type($item_type) {
        $map = self::table_map();
        return $map[sanitize_key($item_type)] ?? array();
    }

    /**
     * Every table suffix any entry above (plus the base wp_options/postmeta/
     * termmeta/usermeta/commentmeta/posts capture in Snapshot_Manager) is
     * allowed to write back to. Restore_Engine reads this instead of
     * keeping its own separate list.
     */
    public static function restorable_table_suffixes() {
        return array('options', 'postmeta', 'termmeta', 'usermeta', 'commentmeta', 'posts');
    }
}
