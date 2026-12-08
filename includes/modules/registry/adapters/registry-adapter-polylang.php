<?php
if (!defined('ABSPATH')) { exit; }

class ARNSMTCLARC_Registry_Adapter_Polylang extends ARNSMTCLARC_Abstract_Registry_Adapter {
    public function get_id() { return 'polylang'; }
    public function get_label() { return __('Polylang', 'arn-smart-cleanup-and-recovery'); }
    public function is_active() { return defined('POLYLANG_VERSION') || function_exists('pll_languages_list') || class_exists('Polylang'); }
    public function get_protected_meta_keys() { return array('_pll_language', '_translations', 'pll_sync_post'); }
    public function get_protected_option_keys() { return array('polylang', 'polylang_%', 'pll_%', '_transient_pll_%', '_site_transient_pll_%'); }
    public function get_protected_tables() { return array(); }
    public function get_safe_cleanup_patterns() { return array('_transient_pll_%', '_site_transient_pll_%'); }
    public function get_cache_patterns() { return array('_transient_pll_%', '_site_transient_pll_%'); }
    public function get_relation_keys() { return array('language', 'term_language', 'translations', 'pll_language'); }
}
