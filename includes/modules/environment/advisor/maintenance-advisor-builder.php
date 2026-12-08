<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment, WordPress.WP.I18n.UnorderedPlaceholdersText
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Maintenance_Advisor_Builder {

    public function build($profile = array()) {
        $runtime = isset($profile['runtime']) && is_array($profile['runtime']) ? $profile['runtime'] : array();
        $batch = isset($runtime['batch_profile']) && is_array($runtime['batch_profile']) ? $runtime['batch_profile'] : array();

        return array(
            'system_gate' => $this->system_gate_advice($profile),
            'ecosystem' => $this->ecosystem_advice($profile),
            'policy' => $this->policy_advice($profile),
            'runtime' => $this->runtime_advice($profile, $batch),
            'results' => $this->results_advice($profile),
        );
    }

    private function system_gate_advice($profile = array()) {
        $has_profile = !empty($profile['profile_version']);

        return array(
            'title' => __('Cleanup and Recovery Setup Requirement', 'arn-smart-cleanup-and-recovery'),
            'summary' => $has_profile
                ? __('Environment profile is ready. Cleanup and Recovery can use this results before running deeper scan, preview, simulation or cleanup actions.', 'arn-smart-cleanup-and-recovery')
                : __('Environment profile is not ready. Advanced cleanup should stay locked until this wizard creates a profile.', 'arn-smart-cleanup-and-recovery'),
            'gain' => __('Cleanup and Recovery avoids blind cleanup. The wizard first learns the site, then builds the cleanup scenario.', 'arn-smart-cleanup-and-recovery'),
            'decisions' => array(
                __('Advanced cleanup is locked until the environment profile exists.', 'arn-smart-cleanup-and-recovery'),
                __('Auto Mode is disabled until profile, registry, simulation and snapshot are ready.', 'arn-smart-cleanup-and-recovery'),
                __('Protection layers are activated only when the wizard confirms they are relevant.', 'arn-smart-cleanup-and-recovery'),
            ),
            'next_steps' => array(
                __('Run this wizard after installation or major plugin/theme changes.', 'arn-smart-cleanup-and-recovery'),
                __('Review the generated scenario before running cleanup scans.', 'arn-smart-cleanup-and-recovery'),
            ),
            'impact_note' => __('This is the gatekeeper for the rest of Cleanup and Recovery. Later phases must read this profile first.', 'arn-smart-cleanup-and-recovery'),
        );
    }

    private function ecosystem_advice($profile = array()) {
        $ecosystem = isset($profile['detected_ecosystem']) && is_array($profile['detected_ecosystem']) ? $profile['detected_ecosystem'] : array();
        $detected = array();

        foreach ($ecosystem as $group => $values) {
            if (!is_array($values)) {
                continue;
            }

            foreach ($values as $key => $value) {
                if ($value === true && !in_array($key, array('seo_detected', 'builder_detected', 'custom_fields_detected', 'multilingual_detected', 'arn_detected'), true)) {
                    $detected[] = str_replace('_', ' ', sanitize_key($group)) . ': ' . str_replace('_', ' ', sanitize_key($key));
                }
            }
        }

        return array(
            'title' => __('Detected Systems Advisor', 'arn-smart-cleanup-and-recovery'),
            'summary' => __('This step is mostly technical. It shows which ecosystems were actually detected and which optional layers may influence protection.', 'arn-smart-cleanup-and-recovery'),
            'gain' => __('Fake systems stay inactive. Detected systems can trigger protection or registry rules.', 'arn-smart-cleanup-and-recovery'),
            'decisions' => !empty($detected) ? $detected : array(__('No optional ecosystem signals were detected yet.', 'arn-smart-cleanup-and-recovery')),
            'next_steps' => array(
                __('Use detected systems to build registry and protection rules.', 'arn-smart-cleanup-and-recovery'),
                __('Do not activate SEO, builder or custom-field behavior unless detected or manually selected.', 'arn-smart-cleanup-and-recovery'),
            ),
            'impact_note' => __('This prevents confusing cleanup scenarios for plugins the site does not use.', 'arn-smart-cleanup-and-recovery'),
        );
    }

    private function policy_advice($profile = array()) {
        $protected = isset($profile['protected_data']) && is_array($profile['protected_data']) ? $profile['protected_data'] : array();
        $policy = isset($profile['cleanup_policy']) ? sanitize_key($profile['cleanup_policy']) : 'balanced';
        $simulation = isset($profile['simulation_required']) && is_array($profile['simulation_required']) ? $profile['simulation_required'] : array();
        $snapshot = isset($profile['snapshot_required']) && is_array($profile['snapshot_required']) ? $profile['snapshot_required'] : array();

        return array(
            'title' => __('Protection Policy Advisor', 'arn-smart-cleanup-and-recovery'),
            'summary' => sprintf(__('Cleanup and Recovery selected %s behavior and created protection rules before allowing deeper cleanup.', 'arn-smart-cleanup-and-recovery'), str_replace('_', ' ', $policy)),
            'gain' => __('You get controlled cleanup: protected data, simulation-required areas and snapshot-required areas are separated before action.', 'arn-smart-cleanup-and-recovery'),
            'decisions' => array(
                sprintf(__('Protected data: %s', 'arn-smart-cleanup-and-recovery'), !empty($protected) ? implode(', ', array_map('sanitize_text_field', $protected)) : __('none', 'arn-smart-cleanup-and-recovery')),
                sprintf(__('Simulation required for: %s', 'arn-smart-cleanup-and-recovery'), !empty($simulation) ? implode(', ', array_map('sanitize_text_field', $simulation)) : __('none yet', 'arn-smart-cleanup-and-recovery')),
                sprintf(__('Snapshot required for: %s', 'arn-smart-cleanup-and-recovery'), !empty($snapshot) ? implode(', ', array_map('sanitize_text_field', $snapshot)) : __('none yet', 'arn-smart-cleanup-and-recovery')),
                __('Unknown data is protected until registry/simulation confirms it is safe.', 'arn-smart-cleanup-and-recovery'),
            ),
            'next_steps' => array(
                __('Keep advanced cleanup locked until preview and simulation produce item-level evidence.', 'arn-smart-cleanup-and-recovery'),
                __('Treat plugin-managed, builder-managed and custom-field data as protected unless a registry adapter allows cleanup.', 'arn-smart-cleanup-and-recovery'),
            ),
            'impact_note' => __('Policy decides what Cleanup and Recovery can touch and what must stay protected.', 'arn-smart-cleanup-and-recovery'),
        );
    }

    private function runtime_advice($profile = array(), $batch = array()) {
        $risk = isset($profile['risk_level']) ? sanitize_key($profile['risk_level']) : 'low';
        $batch_profile = isset($profile['batch_profile']) ? sanitize_key($profile['batch_profile']) : 'normal_hosting';

        return array(
            'title' => __('Runtime Strategy Advisor', 'arn-smart-cleanup-and-recovery'),
            'summary' => __('Cleanup and Recovery decides how carefully operations should run on this environment.', 'arn-smart-cleanup-and-recovery'),
            'gain' => __('Lower hosting limits and large databases are handled with smaller batches, queue/resume support and incremental scans.', 'arn-smart-cleanup-and-recovery'),
            'decisions' => array(
                sprintf(__('Risk level: %s.', 'arn-smart-cleanup-and-recovery'), $risk),
                sprintf(__('Batch profile: %s.', 'arn-smart-cleanup-and-recovery'), str_replace('_', ' ', $batch_profile)),
                sprintf(__('Scan batch size: %s.', 'arn-smart-cleanup-and-recovery'), isset($batch['scan_batch_size']) ? (int) $batch['scan_batch_size'] : 0),
                sprintf(__('Cleanup batch size: %s.', 'arn-smart-cleanup-and-recovery'), isset($batch['cleanup_batch_size']) ? (int) $batch['cleanup_batch_size'] : 0),
                !empty($batch['queue_required']) ? __('Queue processing: required.', 'arn-smart-cleanup-and-recovery') : __('Queue processing: optional.', 'arn-smart-cleanup-and-recovery'),
                !empty($batch['incremental_scan_required']) ? __('Incremental scan: required.', 'arn-smart-cleanup-and-recovery') : __('Incremental scan: optional.', 'arn-smart-cleanup-and-recovery'),
            ),
            'next_steps' => array(
                __('Use this runtime profile for all future scan, preview and cleanup runners.', 'arn-smart-cleanup-and-recovery'),
                __('Do not run heavy one-pass cleanup when queue or incremental scan is required.', 'arn-smart-cleanup-and-recovery'),
            ),
            'impact_note' => __('Runtime strategy protects the site from timeout, memory pressure and incomplete operations.', 'arn-smart-cleanup-and-recovery'),
        );
    }

    private function results_advice($profile = array()) {
        $active = isset($profile['active_layers']) && is_array($profile['active_layers']) ? $profile['active_layers'] : array();
        $disabled = isset($profile['disabled_layers']) && is_array($profile['disabled_layers']) ? $profile['disabled_layers'] : array();

        return array(
            'title' => __('Final Scenario Advisor', 'arn-smart-cleanup-and-recovery'),
            'summary' => __('Cleanup and Recovery generated the final environment scenario. Future phases must use this results before running advanced operations.', 'arn-smart-cleanup-and-recovery'),
            'gain' => __('Every module knows whether it is active, disabled, protected, preview-only or waiting for simulation.', 'arn-smart-cleanup-and-recovery'),
            'decisions' => array(
                sprintf(__('Active layers: %s', 'arn-smart-cleanup-and-recovery'), !empty($active) ? implode(', ', array_map('sanitize_text_field', $active)) : __('none', 'arn-smart-cleanup-and-recovery')),
                sprintf(__('Disabled layers: %s', 'arn-smart-cleanup-and-recovery'), !empty($disabled) ? implode(', ', array_map('sanitize_text_field', $disabled)) : __('none', 'arn-smart-cleanup-and-recovery')),
                __('This results is synced into Cleanup and Recovery state.', 'arn-smart-cleanup-and-recovery'),
            ),
            'next_steps' => array(
                __('Use this results to control Registry, Simulation, Snapshot, Incremental Scan and Auto Mode.', 'arn-smart-cleanup-and-recovery'),
                __('Re-run the wizard after installing/removing WooCommerce, SEO, builder or ARN ecosystem plugins.', 'arn-smart-cleanup-and-recovery'),
            ),
            'impact_note' => __('This step defines which system scenario Cleanup and Recovery will follow from now on.', 'arn-smart-cleanup-and-recovery'),
        );
    }

}
