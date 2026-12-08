<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Confidence_Policy_Builder {

    public function build($context = array()) {
        $user_config = isset($context['user_configuration']) && is_array($context['user_configuration'])
            ? $context['user_configuration']
            : array();

        $sensitivity = isset($user_config['cleanup_sensitivity'])
            ? sanitize_key($user_config['cleanup_sensitivity'])
            : 'balanced';

        if ($sensitivity === 'conservative') {
            return 95;
        }

        if ($sensitivity === 'advanced') {
            return 75;
        }

        if ($sensitivity === 'manual_only') {
            return 100;
        }

        return 85;
    }
}
