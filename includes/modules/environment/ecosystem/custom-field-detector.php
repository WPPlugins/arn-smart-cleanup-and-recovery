<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Custom_Field_Detector {

    public function detect() {
        return array(
            'acf'                    => $this->is_plugin_active('advanced-custom-fields/acf.php') || $this->is_plugin_active('advanced-custom-fields-pro/acf.php'),
            'pods'                   => $this->is_plugin_active('pods/init.php'),
            'meta_box'               => $this->is_plugin_active('meta-box/meta-box.php'),
            'jetengine'              => $this->is_plugin_active('jet-engine/jet-engine.php'),
            'custom_fields_detected' => $this->has_custom_field_plugin(),
        );
    }

    private function has_custom_field_plugin() {
        return $this->is_plugin_active('advanced-custom-fields/acf.php')
            || $this->is_plugin_active('advanced-custom-fields-pro/acf.php')
            || $this->is_plugin_active('pods/init.php')
            || $this->is_plugin_active('meta-box/meta-box.php')
            || $this->is_plugin_active('jet-engine/jet-engine.php');
    }

    private function is_plugin_active($plugin_file) {
        if (!function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        return is_plugin_active($plugin_file);
    }
}
