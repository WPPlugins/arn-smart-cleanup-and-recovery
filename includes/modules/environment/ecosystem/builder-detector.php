<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Builder_Detector {

    public function detect() {
        return array(
            'elementor'       => $this->is_plugin_active('elementor/elementor.php'),
            'elementor_pro'   => $this->is_plugin_active('elementor-pro/elementor-pro.php'),
            'divi'            => $this->is_divi_detected(),
            'wpbakery'        => $this->is_plugin_active('js_composer/js_composer.php'),
            'bricks'          => $this->is_bricks_detected(),
            'builder_detected'=> $this->has_builder(),
        );
    }

    private function has_builder() {
        return $this->is_plugin_active('elementor/elementor.php')
            || $this->is_plugin_active('elementor-pro/elementor-pro.php')
            || $this->is_plugin_active('js_composer/js_composer.php')
            || $this->is_divi_detected()
            || $this->is_bricks_detected();
    }

    private function is_divi_detected() {
        $theme = wp_get_theme();

        return strtolower($theme->get('Name')) === 'divi'
            || strtolower($theme->get_template()) === 'divi';
    }

    private function is_bricks_detected() {
        $theme = wp_get_theme();

        return strtolower($theme->get('Name')) === 'bricks'
            || strtolower($theme->get_template()) === 'bricks';
    }

    private function is_plugin_active($plugin_file) {
        if (!function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        return is_plugin_active($plugin_file);
    }
}
