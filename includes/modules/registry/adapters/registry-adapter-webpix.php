<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Registry_Adapter_WebPix extends ARNSMTCLARC_Abstract_Registry_Adapter {
    public function get_id() { return 'webpix'; }
    public function get_label() { return __('ARN WebPix', 'arn-smart-cleanup-and-recovery'); }
    public function is_active() { return ARNSMTCLARC_ARN_Registry::is_active('webpix'); }
    public function get_protected_meta_keys() { return array_merge(array('_arnwebpix_*', '_arn_webpix_*', '_webpix_*', '_arn_nextgen_*'), ARNSMTCLARC_ARN_Registry::protected_meta_keys()['webpix'] ?? array()); }
    public function get_protected_option_keys() { return array_merge(array('arnwebpix_*', 'arn_webpix_*', 'webpix_*', 'arn_nextgen_*'), ARNSMTCLARC_ARN_Registry::protected_option_keys()['webpix'] ?? array()); }
    public function get_protected_tables() { global $wpdb; $tables = array($wpdb->prefix . 'arnwebpix_logs', $wpdb->prefix . 'arnwebpix_queue', $wpdb->prefix . 'arn_webpix_logs', $wpdb->prefix . 'arn_webpix_queue'); return array_merge($tables, ARNSMTCLARC_ARN_Registry::custom_tables()['webpix'] ?? array()); }
    public function get_safe_option_keys() { return array('_transient_arnwebpix_*', '_transient_webpix_*', '_site_transient_arnwebpix_*'); }
    public function get_cache_patterns() { return array('/uploads/arn-nextgen/*', '/uploads/webpix/cache/*', '_transient_arnwebpix_*', '_transient_webpix_*'); }
    public function get_safe_cleanup_patterns() { return array_merge(array('_transient_arnwebpix_*', '_transient_webpix_*', '_site_transient_arnwebpix_*'), ARNSMTCLARC_ARN_Registry::safe_cache_patterns()['webpix'] ?? array()); }
    public function get_generated_file_patterns() { return array('/uploads/arn-nextgen/*', '/uploads/webpix/*'); }
    public function get_relation_keys() { return array('arn-nextgen', 'webpix', '_arnwebpix_source', '_arn_webpix_source', '_webpix_original'); }
}
