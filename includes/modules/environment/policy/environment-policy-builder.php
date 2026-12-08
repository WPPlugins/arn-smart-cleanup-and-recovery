<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Environment_Policy_Builder {

    public function build($context = array()) {
        $protected_data = (new ARNSMTCLARC_Protection_Policy_Builder())->build($context);
        $cleanup_policy = (new ARNSMTCLARC_Cleanup_Policy_Builder())->build($context, $protected_data);
        $simulation_required = (new ARNSMTCLARC_Simulation_Policy_Builder())->build($context);
        $snapshot_required = (new ARNSMTCLARC_Snapshot_Policy_Builder())->build($context);
        $confidence_threshold = (new ARNSMTCLARC_Confidence_Policy_Builder())->build($context);

        return array(
            'cleanup_policy' => $cleanup_policy['cleanup_sensitivity'],
            'protected_data' => $protected_data,
            'auto_clean_allowed' => $cleanup_policy['auto_clean_allowed'],
            'cleanup_restrictions' => $cleanup_policy['cleanup_restrictions'],
            'simulation_required' => $simulation_required,
            'snapshot_required' => $snapshot_required,
            'confidence_threshold' => $confidence_threshold,
            'policy_version' => '12.6.0',
        );
    }
}
