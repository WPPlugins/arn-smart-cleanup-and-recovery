<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Registry_Adapter_Block_Editor extends ARNSMTCLARC_Abstract_Registry_Adapter {
    public function get_id() { return 'block_editor'; }
    public function get_label() { return __('Block Editor / Gutenberg', 'arn-smart-cleanup-and-recovery'); }
    public function is_active() { return function_exists('register_block_type') || class_exists('WP_Block_Type_Registry'); }
    public function get_protected_meta_keys() { return array('_wp_page_template', '_wp_pattern_sync_status', '_wp_block_*', '_wp_ignored_hooked_blocks', '_wp_attachment_context'); }
    public function get_protected_option_keys() { return array('wp_global_styles_*', 'wp_theme_*', 'wp_block_*', 'core_updater_*'); }
    public function get_safe_option_keys() { return array('_transient_wp_core_block_css_files', '_site_transient_wp_theme_files_patterns-*'); }
    public function get_cache_patterns() { return array('wp_global_styles_*', '_transient_wp_core_block_css_files'); }
    public function get_safe_cleanup_patterns() { return array('_transient_wp_core_block_css_files'); }
    public function get_relation_keys() { return array('wp_block', 'wp_template', 'wp_template_part', 'wp_global_styles', '<!-- wp:', 'core/block', 'pattern'); }
}
