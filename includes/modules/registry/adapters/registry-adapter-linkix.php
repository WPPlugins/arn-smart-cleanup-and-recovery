<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Registry_Adapter_Linkix extends ARNSMTCLARC_Abstract_Registry_Adapter {
    public function get_id() { return 'linkix'; }
    public function get_label() { return __('ARN Linkix', 'arn-smart-cleanup-and-recovery'); }
    public function is_active() { return ARNSMTCLARC_ARN_Registry::is_active('linkix'); }
    public function get_protected_meta_keys() { return array_merge(array('_arnlinkix_*', '_arn_linkix_*', '_linkix_*'), ARNSMTCLARC_ARN_Registry::protected_meta_keys()['linkix'] ?? array()); }
    public function get_protected_option_keys() { return array_merge(array('arnlinkix_*', 'arn_linkix_*', 'linkix_*'), ARNSMTCLARC_ARN_Registry::protected_option_keys()['linkix'] ?? array()); }
    public function get_protected_tables() { global $wpdb; $tables = array($wpdb->prefix . 'arnlinkix_links', $wpdb->prefix . 'arnlinkix_clicks', $wpdb->prefix . 'arnlinkix_qr', $wpdb->prefix . 'arn_linkix_links', $wpdb->prefix . 'arn_linkix_clicks', $wpdb->prefix . 'arn_linkix_qr'); return array_merge($tables, ARNSMTCLARC_ARN_Registry::custom_tables()['linkix'] ?? array()); }
    public function get_safe_option_keys() { return array('_transient_arnlinkix_*', '_transient_linkix_*', '_site_transient_arnlinkix_*'); }
    public function get_cache_patterns() { return array('/uploads/linkix-qr/*', '_transient_arnlinkix_*', '_transient_linkix_*'); }
    public function get_safe_cleanup_patterns() { return array_merge(array('_transient_arnlinkix_*', '_transient_linkix_*', '_site_transient_arnlinkix_*'), ARNSMTCLARC_ARN_Registry::safe_cache_patterns()['linkix'] ?? array()); }
    public function get_generated_file_patterns() { return array('/uploads/linkix-qr/*'); }
    public function get_relation_keys() { return array('linkix', 'shortlink', 'qr', 'bio_page', 'redirect_id', 'campaign_id'); }
}
