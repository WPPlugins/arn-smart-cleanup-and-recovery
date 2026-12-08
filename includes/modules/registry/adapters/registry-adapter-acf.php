<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Registry_Adapter_ACF extends ARNSMTCLARC_Abstract_Registry_Adapter {
    public function get_id() { return 'acf'; }
    public function get_label() { return __('Advanced Custom Fields', 'arn-smart-cleanup-and-recovery'); }
    public function is_active() { return class_exists('ACF') || function_exists('acf') || function_exists('get_field'); }
    public function get_protected_meta_keys() { return array('_*', 'field_*', 'acf_*', '_acf_*'); }
    public function get_protected_option_keys() { return array('acf_*', 'options_*', '_options_*', 'acf_pro_*'); }
    public function get_protected_tables() { global $wpdb; return array($wpdb->prefix . 'acf_pro'); }
    public function get_safe_option_keys() { return array('_transient_acf_*', '_site_transient_acf_*'); }
    public function get_cache_patterns() { return array('_transient_acf_*', '_site_transient_acf_*'); }
    public function get_safe_cleanup_patterns() { return array('_transient_acf_*', '_site_transient_acf_*'); }
    public function get_relation_keys() { return array('field_*', 'acf-field-group', 'acf-field', 'relationship', 'post_object', 'taxonomy', 'repeater', 'flexible_content', 'clone'); }
}
