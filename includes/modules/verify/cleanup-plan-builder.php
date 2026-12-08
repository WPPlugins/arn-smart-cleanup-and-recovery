<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Cleanup_Plan_Builder {

    public function build(array $items, array $summary) {
        $safe_bytes = 0;
        $balanced_bytes = 0;
        $aggressive_bytes = 0;

        foreach ($items as $item) {
            $bytes = (int) ($item['impact']['estimated_recovery_bytes'] ?? 0);
            $risk = sanitize_key($item['verify_risk'] ?? 'needs_review');

            if ($risk === 'safe') {
                $safe_bytes += $bytes;
                $balanced_bytes += $bytes;
                $aggressive_bytes += $bytes;
            } elseif ($risk === 'needs_review') {
                $balanced_bytes += $bytes;
                $aggressive_bytes += $bytes;
            } elseif ($risk !== 'protected' && $risk !== 'dangerous') {
                $aggressive_bytes += $bytes;
            }
        }

        return array(
            array(
                'id' => 'conservative',
                'label' => __('Conservative', 'arn-smart-cleanup-and-recovery'),
                'risk' => 'low',
                'estimated_recovery_bytes' => $safe_bytes,
                'description' => __('Only items classified as safe by Verify.', 'arn-smart-cleanup-and-recovery'),
            ),
            array(
                'id' => 'balanced',
                'label' => __('Balanced', 'arn-smart-cleanup-and-recovery'),
                'risk' => 'medium',
                'estimated_recovery_bytes' => $balanced_bytes,
                'description' => __('Safe items plus review candidates after manual approval.', 'arn-smart-cleanup-and-recovery'),
            ),
            array(
                'id' => 'aggressive',
                'label' => __('Aggressive', 'arn-smart-cleanup-and-recovery'),
                'risk' => 'high',
                'estimated_recovery_bytes' => $aggressive_bytes,
                'description' => __('Maximum recovery forecast. Dangerous/protected data remains blocked.', 'arn-smart-cleanup-and-recovery'),
            ),
        );
    }
}
