<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Registry_Adapter_Divi extends ARNSMTCLARC_Abstract_Registry_Adapter {
    public function get_id() { return 'divi'; }
    public function get_label() { return __('Divi Builder', 'arn-smart-cleanup-and-recovery'); }
    public function is_active() { return defined('ET_CORE_VERSION') || defined('ET_BUILDER_VERSION') || function_exists('et_setup_theme') || class_exists('ET_Builder_Plugin'); }
    public function get_protected_meta_keys() { return array('_et_*', 'et_*', '_et_pb_*', 'et_pb_*'); }
    public function get_protected_option_keys() { return array('et_*', 'divi_*', 'et_pb_*'); }
    public function get_safe_option_keys() { return array('_transient_et_*', '_site_transient_et_*', '_transient_divi_*'); }
    public function get_cache_patterns() { return array('_transient_et_*', '_site_transient_et_*', 'et-cache/*', '/uploads/et-cache/*'); }
    public function get_safe_cleanup_patterns() { return array('_transient_et_*', '_site_transient_et_*', '_transient_divi_*'); }
    public function get_generated_file_patterns() { return array('/uploads/et-cache/*'); }
    public function get_relation_keys() { return array('_et_builder_version', '_et_pb_use_builder', '_et_pb_old_content', 'et_pb_*'); }
}
