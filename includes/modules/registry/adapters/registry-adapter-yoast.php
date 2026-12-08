<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Registry_Adapter_Yoast extends ARNSMTCLARC_Abstract_Registry_Adapter {
    public function get_id() { return 'yoast'; }
    public function get_label() { return __('Yoast SEO', 'arn-smart-cleanup-and-recovery'); }
    public function is_active() { return defined('WPSEO_VERSION') || class_exists('WPSEO_Options') || defined('YOAST_SEO_VERSION'); }
    public function get_protected_meta_keys() { return array('_yoast_wpseo_*', 'wpseo_*', '_yoast_indexnow_*'); }
    public function get_protected_option_keys() { return array('wpseo*', 'yoast_*'); }
    public function get_protected_tables() { global $wpdb; return array($wpdb->prefix . 'yoast_indexable', $wpdb->prefix . 'yoast_indexable_hierarchy', $wpdb->prefix . 'yoast_migrations', $wpdb->prefix . 'yoast_primary_term', $wpdb->prefix . 'yoast_seo_links', $wpdb->prefix . 'yoast_seo_meta'); }
    public function get_safe_option_keys() { return array('_transient_wpseo_*', '_site_transient_wpseo_*', '_transient_yoast_*'); }
    public function get_cache_patterns() { return array('_transient_wpseo_*', '_site_transient_wpseo_*', '_transient_yoast_*'); }
    public function get_safe_cleanup_patterns() { return array('_transient_wpseo_*', '_site_transient_wpseo_*', '_transient_yoast_*'); }
    public function get_relation_keys() { return array('_yoast_wpseo_primary_*', '_yoast_wpseo_metadesc', '_yoast_wpseo_title', '_yoast_wpseo_canonical', '_yoast_wpseo_schema_*', '_yoast_wpseo_opengraph-*', '_yoast_wpseo_twitter-*', 'yoast_indexable_id'); }
}
