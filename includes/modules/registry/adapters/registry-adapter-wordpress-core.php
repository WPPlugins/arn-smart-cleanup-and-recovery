<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Registry_Adapter_WordPress_Core extends ARNSMTCLARC_Abstract_Registry_Adapter {

    public function get_id() {
        return 'wordpress_core';
    }

    public function get_label() {
        return __('WordPress Core', 'arn-smart-cleanup-and-recovery');
    }

    public function is_active() {
        return true;
    }

    public function get_protected_meta_keys() {
        return array('_edit_lock', '_edit_last', '_thumbnail_id', '_wp_page_template', '_wp_attached_file', '_wp_attachment_metadata', '_wp_pattern_sync_status', '_wp_block', '_wp_old_slug');
    }

    public function get_protected_option_keys() {
        return array(
            'siteurl', 'home', 'active_plugins', 'template', 'stylesheet', 'rewrite_rules', 'cron',
            'action_scheduler_%', 'schema-ActionSchedulerStore', 'woocommerce_queue_flush_rewrite_rules'
        );
    }

    public function get_protected_tables() {
        global $wpdb;
        return array(
            $wpdb->prefix . 'actionscheduler_actions',
            $wpdb->prefix . 'actionscheduler_claims',
            $wpdb->prefix . 'actionscheduler_groups',
            $wpdb->prefix . 'actionscheduler_logs'
        );
    }

    public function get_safe_option_keys() {
        return array('_transient_*', '_site_transient_*', '_transient_timeout_*', '_site_transient_timeout_*');
    }

    public function get_cache_patterns() {
        return array('_transient_*', '_site_transient_*', '_transient_timeout_*', '_site_transient_timeout_*');
    }

    public function get_safe_cleanup_patterns() {
        return array(
            'revision',
            'autosave',
            'trash_post',
            'expired_transient',
            'orphan_post_meta',
            'orphan_comment_meta',
            'orphan_user_meta',
            'orphan_post_meta_cleanup',
            'orphan_comment_meta_cleanup',
            'orphan_user_meta_cleanup',
            '_transient_*',
            '_site_transient_*',
            '_transient_timeout_*',
            '_site_transient_timeout_*'
        );
    }

    public function get_relation_keys() {
        return array('_thumbnail_id', '_wp_attached_file', '_wp_attachment_metadata', 'post_parent', 'menu_order', 'wp_block', 'block_editor', '<!-- wp:');
    }
}
