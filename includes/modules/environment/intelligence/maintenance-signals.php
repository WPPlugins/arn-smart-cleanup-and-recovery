<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Derives signals from wordpress-intelligence.php's real computed tiers - do
 * not replace with static/hardcoded values.
 */
class ARNSMTCLARC_Maintenance_Signals {

    public function build($wp_intelligence = array()) {
        $signals = array();

        if (($wp_intelligence['transient_density'] ?? 'low') !== 'low') {
            $signals[] = 'transient_review_recommended';
        }

        if (($wp_intelligence['autoload_weight'] ?? 'low') !== 'low') {
            $signals[] = 'autoload_review_recommended';
        }

        return $signals;
    }
}
