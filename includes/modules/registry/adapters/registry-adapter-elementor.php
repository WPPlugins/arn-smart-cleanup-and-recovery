<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Registry_Adapter_Elementor extends ARNSMTCLARC_Abstract_Registry_Adapter {

    public function get_id() { return 'elementor'; }

    public function get_label() { return __('Elementor', 'arn-smart-cleanup-and-recovery'); }

    public function is_active() {
        return defined('ELEMENTOR_VERSION') || did_action('elementor/loaded') || class_exists('Elementor\Plugin');
    }

    public function get_protected_meta_keys() {
        return array('_elementor_data', '_elementor_edit_mode', '_elementor_template_type', '_elementor_page_settings', '_elementor_css', '_elementor_controls_usage', '_elementor_version', '_elementor_pro_version', '_elementor_global_widget', '_elementor_library_type', '_elementor_conditions', '_elementor_location', '_elementor_inline_svg', '_elementor_custom_css', '_elementor_page_assets', '_elementor_popup_display_settings');
    }

    public function get_protected_option_keys() { return array('elementor_*', '_elementor_*'); }

    public function get_protected_tables() {
        global $wpdb;
        return array($wpdb->prefix . 'e_events', $wpdb->prefix . 'e_submissions', $wpdb->prefix . 'e_submissions_values', $wpdb->prefix . 'e_notes', $wpdb->prefix . 'e_notes_users_relations');
    }

    public function get_safe_option_keys() { return array('_transient_elementor_*', '_site_transient_elementor_*'); }

    public function get_cache_patterns() { return array('elementor/css/*', 'elementor/tmp/*', '_transient_elementor_*'); }

    public function get_safe_cleanup_patterns() { return array('_transient_elementor_*', '_site_transient_elementor_*', 'elementor/css/*'); }

    public function get_generated_file_patterns() { return array('/uploads/elementor/css/*', '/uploads/elementor/thumbs/*', '/uploads/elementor/tmp/*'); }

    public function get_relation_keys() { return array('_elementor_data', '_elementor_page_settings', '_elementor_template_type', '_elementor_conditions', '_elementor_location', 'elementor_library', 'elementor-hf', 'elementor-popup', 'elementor_theme_builder'); }
}
