<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Registry_Cache {

    private static $runtime = array();

    public static function get($key, $default = null) {
        $key = sanitize_key($key);
        return array_key_exists($key, self::$runtime) ? self::$runtime[$key] : $default;
    }

    public static function set($key, $value) {
        self::$runtime[sanitize_key($key)] = $value;
    }

    public static function flush() {
        self::$runtime = array();
    }
}
