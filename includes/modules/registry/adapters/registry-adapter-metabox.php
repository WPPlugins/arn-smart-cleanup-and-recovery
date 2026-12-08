<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Registry_Adapter_MetaBox extends ARNSMTCLARC_Abstract_Registry_Adapter {
    public function get_id() { return 'metabox'; }
    public function get_label() { return __('Meta Box', 'arn-smart-cleanup-and-recovery'); }
    public function is_active() { return defined('RWMB_VER') || class_exists('RWMB_Loader') || function_exists('rwmb_meta'); }
    public function get_protected_meta_keys() { return array('rwmb_*', '_rwmb_*', 'meta_box_*', '_meta_box_*'); }
    public function get_protected_option_keys() { return array('rwmb_*', 'meta_box_*'); }
    public function get_safe_option_keys() { return array('_transient_rwmb_*', '_site_transient_rwmb_*'); }
    public function get_cache_patterns() { return array('_transient_rwmb_*', '_site_transient_rwmb_*'); }
    public function get_safe_cleanup_patterns() { return array('_transient_rwmb_*', '_site_transient_rwmb_*'); }
    public function get_relation_keys() { return array('rwmb_*', '_rwmb_*', 'meta_box_*'); }
}
