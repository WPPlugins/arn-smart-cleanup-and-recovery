<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Registry_Adapter_WPBakery extends ARNSMTCLARC_Abstract_Registry_Adapter {
    public function get_id() { return 'wpbakery'; }
    public function get_label() { return __('WPBakery', 'arn-smart-cleanup-and-recovery'); }
    public function is_active() { return defined('WPB_VC_VERSION') || defined('VC_VERSION') || class_exists('Vc_Manager') || function_exists('vc_map'); }
    public function get_protected_meta_keys() { return array('_wpb_*', 'wpb_*', '_vc_*', 'vc_*'); }
    public function get_protected_option_keys() { return array('wpb_*', 'vc_*', 'js_composer_*'); }
    public function get_safe_option_keys() { return array('_transient_wpb_*', '_transient_vc_*', '_site_transient_vc_*'); }
    public function get_cache_patterns() { return array('_transient_wpb_*', '_transient_vc_*', 'js_composer/*'); }
    public function get_safe_cleanup_patterns() { return array('_transient_wpb_*', '_transient_vc_*', '_site_transient_vc_*'); }
    public function get_relation_keys() { return array('_wpb_shortcodes_custom_css', '_wpb_vc_js_status', 'vc_*', 'wpb_*'); }
}
