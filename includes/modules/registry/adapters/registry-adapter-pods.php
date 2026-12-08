<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Registry_Adapter_Pods extends ARNSMTCLARC_Abstract_Registry_Adapter {
    public function get_id() { return 'pods'; }
    public function get_label() { return __('Pods', 'arn-smart-cleanup-and-recovery'); }
    public function is_active() { return defined('PODS_VERSION') || function_exists('pods') || class_exists('Pods'); }
    public function get_protected_meta_keys() { return array('pods_*', '_pods_*', 'pod_*', '_pod_*'); }
    public function get_protected_option_keys() { return array('pods_*', '_pods_*'); }
    public function get_protected_tables() { global $wpdb; return array($wpdb->prefix . 'podsrel'); }
    public function get_safe_option_keys() { return array('_transient_pods_*', '_site_transient_pods_*'); }
    public function get_cache_patterns() { return array('_transient_pods_*', '_site_transient_pods_*', 'pods/cache/*'); }
    public function get_safe_cleanup_patterns() { return array('_transient_pods_*', '_site_transient_pods_*'); }
    public function get_relation_keys() { return array('podsrel', 'pods_*', '_pods_*'); }
}
