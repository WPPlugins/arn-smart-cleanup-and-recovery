<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Registry_Adapter_Clonex extends ARNSMTCLARC_Abstract_Registry_Adapter {
    public function get_id() { return 'clonex'; }
    public function get_label() { return __('ARN Clonex', 'arn-smart-cleanup-and-recovery'); }
    public function is_active() { return ARNSMTCLARC_ARN_Registry::is_active('clonex'); }
    public function get_protected_meta_keys() { return array_merge(array('_arnclonex_*', '_arn_clonex_*', '_clonex_*', '_arnsmart_content_toolkit_*'), ARNSMTCLARC_ARN_Registry::protected_meta_keys()['clonex'] ?? array()); }
    public function get_protected_option_keys() { return array_merge(array('arnclonex_*', 'arn_clonex_*', 'clonex_*', 'arnsmart_content_toolkit_*'), ARNSMTCLARC_ARN_Registry::protected_option_keys()['clonex'] ?? array()); }
    public function get_protected_tables() { global $wpdb; $tables = array($wpdb->prefix . 'arnclonex_jobs', $wpdb->prefix . 'arnclonex_templates', $wpdb->prefix . 'arnclonex_datasets', $wpdb->prefix . 'arn_clonex_jobs', $wpdb->prefix . 'arn_clonex_templates', $wpdb->prefix . 'arn_clonex_datasets'); return array_merge($tables, ARNSMTCLARC_ARN_Registry::custom_tables()['clonex'] ?? array()); }
    public function get_safe_option_keys() { return array('_transient_arnclonex_*', '_transient_clonex_*', '_site_transient_arnclonex_*'); }
    public function get_cache_patterns() { return array('_transient_arnclonex_*', '_transient_clonex_*'); }
    public function get_safe_cleanup_patterns() { return array_merge(array('_transient_arnclonex_*', '_transient_clonex_*', '_site_transient_arnclonex_*'), ARNSMTCLARC_ARN_Registry::safe_cache_patterns()['clonex'] ?? array()); }
    public function get_relation_keys() { return array('_arnclonex_source_id', '_arn_clonex_source_id', '_arnclonex_template_id', '_arn_clonex_template_id', '_arnclonex_batch_id', '_arn_clonex_batch_id'); }
}
