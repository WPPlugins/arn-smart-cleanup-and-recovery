<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_SEO_Detector {

    public function detect() {
        return array(
            'yoast'          => $this->is_plugin_active('wordpress-seo/wp-seo.php'),
            'rank_math'      => $this->is_plugin_active('seo-by-rank-math/rank-math.php'),
            'aioseo'         => $this->is_plugin_active('all-in-one-seo-pack/all_in_one_seo_pack.php'),
            'seopress'       => $this->is_plugin_active('wp-seopress/seopress.php'),
            'seo_detected'   => $this->has_seo_plugin(),
        );
    }

    private function has_seo_plugin() {
        return $this->is_plugin_active('wordpress-seo/wp-seo.php')
            || $this->is_plugin_active('seo-by-rank-math/rank-math.php')
            || $this->is_plugin_active('all-in-one-seo-pack/all_in_one_seo_pack.php')
            || $this->is_plugin_active('wp-seopress/seopress.php');
    }

    private function is_plugin_active($plugin_file) {
        if (!function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        return is_plugin_active($plugin_file);
    }
}
