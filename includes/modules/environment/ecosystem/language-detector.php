<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Language_Detector {

    public function detect() {
        return array(
            'wpml'                  => $this->is_plugin_active('sitepress-multilingual-cms/sitepress.php'),
            'polylang'              => $this->is_plugin_active('polylang/polylang.php') || $this->is_plugin_active('polylang-pro/polylang.php'),
            'multisite'             => is_multisite(),
            'locale'                => get_locale(),
            'multilingual_detected' => $this->has_multilingual_plugin(),
        );
    }

    private function has_multilingual_plugin() {
        return $this->is_plugin_active('sitepress-multilingual-cms/sitepress.php')
            || $this->is_plugin_active('polylang/polylang.php')
            || $this->is_plugin_active('polylang-pro/polylang.php');
    }

    private function is_plugin_active($plugin_file) {
        if (!function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        return is_plugin_active($plugin_file);
    }
}
