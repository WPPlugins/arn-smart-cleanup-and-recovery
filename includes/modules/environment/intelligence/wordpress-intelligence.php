<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Every field here must be computed from wordpress-detector.php's and
 * database-detector.php's real numbers - downstream consumers depend on
 * these being real, not hardcoded.
 */
class ARNSMTCLARC_WordPress_Intelligence {

    public function analyze($payload = array()) {
        $database  = isset($payload['database']) && is_array($payload['database']) ? $payload['database'] : array();
        $wordpress = isset($payload['wordpress']) && is_array($payload['wordpress']) ? $payload['wordpress'] : array();

        $revision_density  = $this->tier((int) ($database['revision_count'] ?? 0), 100, 500);
        $transient_density = $this->tier((int) ($database['transient_count'] ?? 0), 50, 200);
        $autoload_weight   = $this->tier((int) ($database['autoload_bytes'] ?? 0), 1048576, 3145728); // 1MB / 3MB
        $cron_load = !empty($wordpress['cron_disabled'])
            ? 'disabled'
            : $this->tier((int) ($wordpress['cron_event_count'] ?? 0), 20, 60, 'normal', 'elevated', 'heavy');

        return array(
            'revision_density'    => $revision_density,
            'transient_density'   => $transient_density,
            'autoload_weight'     => $autoload_weight,
            'cron_load'           => $cron_load,
            'core_cleanup_signal' => $revision_density !== 'low' || $transient_density !== 'low' || $autoload_weight !== 'low',
        );
    }

    private function tier($value, $medium_at, $high_at, $low = 'low', $medium = 'medium', $high = 'high') {
        if ($value >= $high_at) {
            return $high;
        }

        if ($value >= $medium_at) {
            return $medium;
        }

        return $low;
    }
}
