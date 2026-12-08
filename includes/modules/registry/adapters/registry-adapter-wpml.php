<?php
if (!defined('ABSPATH')) { exit; }

class ARNSMTCLARC_Registry_Adapter_WPML extends ARNSMTCLARC_Abstract_Registry_Adapter {
    public function get_id() { return 'wpml'; }
    public function get_label() { return __('WPML', 'arn-smart-cleanup-and-recovery'); }
    public function is_active() { return defined('ICL_SITEPRESS_VERSION') || class_exists('SitePress') || function_exists('icl_object_id'); }
    public function get_protected_meta_keys() {
        return array('_icl_lang_duplicate_of', '_wpml_media_featured', '_wpml_media_duplicate', '_wpml_word_count', 'wpml_media_processed');
    }
    public function get_protected_option_keys() {
        return array('icl_sitepress_settings', 'wpml_%', '_icl_%', 'wpml_string_%');
    }
    public function get_protected_tables() {
        global $wpdb;
        $p = isset($wpdb->prefix) ? $wpdb->prefix : '';
        return array($p . 'icl_*', $p . 'wpml_*');
    }
    public function get_safe_cleanup_patterns() { return array('wpml_cache_%', '_transient_wpml_%', '_site_transient_wpml_%'); }
    public function get_cache_patterns() { return array('wpml_cache_%', '_transient_wpml_%', '_site_transient_wpml_%'); }
    public function get_relation_keys() { return array('language_code', 'source_language_code', 'trid', 'translation_id', 'element_id', 'element_type'); }
}
