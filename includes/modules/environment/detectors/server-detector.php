<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Server_Detector {
    public function detect() {
        return array(
            'php_version' => sanitize_text_field(PHP_VERSION),
            'memory_limit' => sanitize_text_field(ini_get('memory_limit')),
            'max_execution_time' => sanitize_text_field(ini_get('max_execution_time')),
            'upload_max_filesize' => sanitize_text_field(ini_get('upload_max_filesize')),
            'post_max_size' => sanitize_text_field(ini_get('post_max_size')),
            'server_software' => isset($_SERVER['SERVER_SOFTWARE']) ? sanitize_text_field(wp_unslash($_SERVER['SERVER_SOFTWARE'])) : '',
            'opcache_loaded' => extension_loaded('Zend OPcache') || extension_loaded('opcache'),
            'imagick_loaded' => extension_loaded('imagick'),
            'gd_loaded' => extension_loaded('gd'),
            'ffmpeg_callable' => $this->is_function_available('exec'),
            'exec_available' => $this->is_function_available('exec'),
        );
    }

    private function is_function_available($function_name) {
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        return function_exists($function_name) && !in_array($function_name, $disabled, true);
    }
}
