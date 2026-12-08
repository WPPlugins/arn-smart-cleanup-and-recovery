<?php
if (!defined('ABSPATH')) { exit; }

class ARNSMTCLARC_Event_Severity_Engine {
    public static function normalize($severity, $event = '') {
        $severity = sanitize_key((string) $severity);
        $map = array('low' => 'info', 'medium' => 'warning', 'high' => 'critical', 'fatal' => 'emergency');
        if (isset($map[$severity])) { return $map[$severity]; }
        $allowed = array('info', 'warning', 'critical', 'emergency');
        if (in_array($severity, $allowed, true)) { return $severity; }
        return self::default_for_event($event);
    }
    public static function default_for_event($event) {
        $event = sanitize_key((string) $event);
        if (strpos($event, 'emergency') !== false) { return 'emergency'; }
        if (strpos($event, 'failed') !== false || strpos($event, 'critical') !== false) { return 'critical'; }
        if (strpos($event, 'blocked') !== false || strpos($event, 'warning') !== false) { return 'warning'; }
        return 'info';
    }
    public static function bypass_rate_limit($severity) {
        return in_array(self::normalize($severity), array('critical', 'emergency'), true);
    }
}
