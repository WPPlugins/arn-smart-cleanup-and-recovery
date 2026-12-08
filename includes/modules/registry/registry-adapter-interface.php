<?php
if (!defined('ABSPATH')) {
    exit;
}

interface ARNSMTCLARC_Registry_Adapter_Interface {

    public function get_id();

    public function get_label();

    public function is_active();

    public function get_protected_meta_keys();

    public function get_protected_option_keys();

    public function get_protected_tables();

    public function get_safe_cleanup_patterns();

    public function get_safe_option_keys();

    public function get_cache_patterns();

    public function get_generated_file_patterns();

    public function get_relation_keys();

    public function explain_match(array $item);
}
