<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Environment_Blueprint_Builder {

    public function build($context = array(), $layers = array()) {
        $user_config = $this->section($context, 'user_configuration');
        $policy = $this->section($context, 'environment_policy');
        $runtime = $this->section($context, 'environment_runtime');
        $woocommerce = $this->section($context, 'woocommerce');
        $ecosystem = $this->section($context, 'ecosystem_detection');

        $risk_profile = $runtime['risk_profile'] ?? array();
        $batch_profile = $runtime['batch_profile'] ?? array();

        return array(
            'profile_version' => '12.8.0',
            'generated_at' => current_time('mysql'),
            'site_type' => $user_config['site_type'] ?? 'mixed',
            'cleanup_policy' => $policy['cleanup_policy'] ?? ($user_config['cleanup_sensitivity'] ?? 'balanced'),
            'risk_level' => $risk_profile['risk_level'] ?? 'low',
            'risk_score' => $risk_profile['risk_score'] ?? 0,
            'batch_profile' => $batch_profile['batch_profile'] ?? 'normal_hosting',
            'active_layers' => $layers['active_layers'] ?? array(),
            'disabled_layers' => $layers['disabled_layers'] ?? array(),
            'protected_data' => $policy['protected_data'] ?? array(),
            'confidence_threshold' => $policy['confidence_threshold'] ?? 85,
            'auto_clean_allowed' => $policy['auto_clean_allowed'] ?? array(),
            'simulation_required' => $policy['simulation_required'] ?? array(),
            'snapshot_required' => $policy['snapshot_required'] ?? array(),
            'runtime' => $runtime,
            'woocommerce_enabled' => !empty($woocommerce['enabled']),
            'ecosystem_profile' => $ecosystem['ecosystem_profile'] ?? array(),
            'detected_ecosystem' => $ecosystem,
        );
    }

    private function section($context, $key) {
        return isset($context[$key]) && is_array($context[$key]) ? $context[$key] : array();
    }
}
