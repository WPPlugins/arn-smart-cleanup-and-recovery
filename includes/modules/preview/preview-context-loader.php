<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Preview_Context_Loader {

    public function load() {
        if (!ARNSMTCLARC_State_Manager::is_profile_confirmed()) {
            return new WP_Error(
                'arnsmtclarc_environment_required',
                __('Run Setup Wizard and confirm the detected profile before requesting Preview.', 'arn-smart-cleanup-and-recovery')
            );
        }

        $environment = ARNSMTCLARC_State_Manager::get_confirmed_profile();
        $environment = is_array($environment) ? $environment : array();

        if (empty($environment)) {
            return new WP_Error(
                'arnsmtclarc_environment_required',
                __('Run Setup Wizard before requesting Preview. Preview requires a confirmed Environment Results profile.', 'arn-smart-cleanup-and-recovery')
            );
        }

        $runtime = isset($environment['runtime']) && is_array($environment['runtime']) ? $environment['runtime'] : array();
        $batch = isset($runtime['batch_profile']) && is_array($runtime['batch_profile']) ? $runtime['batch_profile'] : array();

        return array(
            'environment_loaded' => true,
            'environment' => $environment,
            'environment_version' => sanitize_text_field($environment['profile_version'] ?? 'unknown'),
            'site_type' => sanitize_key($environment['site_type'] ?? 'mixed'),
            'active_layers' => $this->array_values($environment['active_layers'] ?? array()),
            'disabled_layers' => $this->array_values($environment['disabled_layers'] ?? array()),
            'protected_data' => $this->array_values($environment['protected_data'] ?? array()),
            'cleanup_policy' => sanitize_key($environment['cleanup_policy'] ?? 'balanced'),
            'confidence_threshold' => absint($environment['confidence_threshold'] ?? 85),
            'simulation_required' => $this->array_values($environment['simulation_required'] ?? array()),
            'snapshot_required' => $this->array_values($environment['snapshot_required'] ?? array()),
            'runtime_profile' => array(
                'risk_level' => sanitize_key($environment['risk_level'] ?? 'low'),
                'batch_profile' => sanitize_key($environment['batch_profile'] ?? 'normal_hosting'),
                'scan_batch_size' => absint($batch['scan_batch_size'] ?? 75),
                'cleanup_batch_size' => absint($batch['cleanup_batch_size'] ?? 30),
                'queue_required' => !empty($batch['queue_required']),
                'incremental_scan_required' => !empty($batch['incremental_scan_required']),
                'resume_required' => !empty($batch['resume_required']),
            ),
            'policy_snapshot' => array(
                'protected_data' => $this->array_values($environment['protected_data'] ?? array()),
                'auto_clean_allowed' => $this->array_values($environment['auto_clean_allowed'] ?? array()),
                'simulation_required' => $this->array_values($environment['simulation_required'] ?? array()),
                'snapshot_required' => $this->array_values($environment['snapshot_required'] ?? array()),
                'confidence_threshold' => absint($environment['confidence_threshold'] ?? 85),
            ),
        );
    }

    private function array_values($items) {
        $items = is_array($items) ? $items : array();
        return array_values(array_unique(array_filter(array_map('sanitize_key', $items))));
    }
}
