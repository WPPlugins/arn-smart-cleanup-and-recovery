<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Batch_Profile_Builder {

    public function build($context = array(), $risk_profile = array()) {
        $risk_level = $risk_profile['risk_level'] ?? 'low';
        $ecosystem = isset($context['ecosystem_detection']) && is_array($context['ecosystem_detection'])
            ? $context['ecosystem_detection']
            : array();

        $profile = 'normal_hosting';

        if (!empty($ecosystem['language']['multisite'])) {
            $profile = 'multisite_safe';
        } elseif (in_array($risk_level, array('high', 'critical'), true)) {
            $profile = 'safe_shared_hosting';
        } elseif ($risk_level === 'low') {
            $profile = 'high_capacity';
        }

        return $this->settings_for_profile($profile);
    }

    private function settings_for_profile($profile) {
        $profiles = array(
            'safe_shared_hosting' => array(
                'batch_profile' => 'safe_shared_hosting',
                'scan_batch_size' => 25,
                'cleanup_batch_size' => 10,
                'timeout_strategy' => 'short_batches',
                'queue_required' => true,
                'incremental_scan_required' => true,
                'resume_required' => true,
            ),
            'normal_hosting' => array(
                'batch_profile' => 'normal_hosting',
                'scan_batch_size' => 75,
                'cleanup_batch_size' => 30,
                'timeout_strategy' => 'balanced_batches',
                'queue_required' => false,
                'incremental_scan_required' => false,
                'resume_required' => true,
            ),
            'high_capacity' => array(
                'batch_profile' => 'high_capacity',
                'scan_batch_size' => 150,
                'cleanup_batch_size' => 75,
                'timeout_strategy' => 'standard_batches',
                'queue_required' => false,
                'incremental_scan_required' => false,
                'resume_required' => false,
            ),
            'multisite_safe' => array(
                'batch_profile' => 'multisite_safe',
                'scan_batch_size' => 20,
                'cleanup_batch_size' => 8,
                'timeout_strategy' => 'site_scoped_batches',
                'queue_required' => true,
                'incremental_scan_required' => true,
                'resume_required' => true,
            ),
        );

        return $profiles[$profile] ?? $profiles['normal_hosting'];
    }
}
