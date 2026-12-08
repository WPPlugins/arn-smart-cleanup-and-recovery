<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Theme_Detector {
    public function detect() {
        $theme = wp_get_theme();
        $parent = $theme->parent();

        return array(
            'name' => sanitize_text_field($theme->get('Name')),
            'stylesheet' => sanitize_text_field($theme->get_stylesheet()),
            'template' => sanitize_text_field($theme->get_template()),
            'version' => sanitize_text_field($theme->get('Version')),
            'is_child_theme' => is_child_theme(),
            'parent_name' => $parent ? sanitize_text_field($parent->get('Name')) : '',
            'is_block_theme' => function_exists('wp_is_block_theme') ? wp_is_block_theme() : false,
            'theme_dir_exists' => is_dir($theme->get_stylesheet_directory()),
        );
    }
}
