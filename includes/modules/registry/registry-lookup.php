<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Registry_Lookup {

    private static $manager;

    public static function manager() {
        if (!self::$manager instanceof ARNSMTCLARC_Registry_Manager) {
            self::$manager = new ARNSMTCLARC_Registry_Manager();
        }

        return self::$manager;
    }

    public static function snapshot() {
        return self::manager()->get_snapshot();
    }

    public static function refresh() {
        ARNSMTCLARC_Registry_Cache::flush();
        return self::manager()->build_snapshot();
    }

    public static function explain_item(array $item) {
        return self::manager()->explain_item($item);
    }

    public static function evaluate_item(array $item) {
        return self::manager()->evaluate_item($item);
    }

    public static function can_delete(array $item) {
        return self::manager()->can_delete($item);
    }

    public static function risk_level(array $item) {
        return self::manager()->risk_level($item);
    }

    public static function is_protected(array $item) {
        return self::manager()->is_protected($item);
    }
}
