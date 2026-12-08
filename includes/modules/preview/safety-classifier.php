<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Safety_Classifier {

    public function classify(array $item, array $context) {
        $module = sanitize_key($item['module'] ?? '');
        $cleanup_mode = sanitize_key($item['cleanup_mode'] ?? '');
        $confidence = absint($item['confidence'] ?? 0);
        $risk = sanitize_key($item['risk'] ?? 'low');

        $protected_data = isset($context['protected_data']) && is_array($context['protected_data']) ? $context['protected_data'] : array();
        $simulation_required = isset($context['simulation_required']) && is_array($context['simulation_required']) ? $context['simulation_required'] : array();
        $snapshot_required = isset($context['snapshot_required']) && is_array($context['snapshot_required']) ? $context['snapshot_required'] : array();
        $threshold = absint($context['confidence_threshold'] ?? 85);

        if ($this->is_false_positive_guarded_item($item)) {
            return array(
                'classification' => 'protected',
                'reason' => __('Protected by the false-positive guard. This is plugin/core managed data, not residue.', 'arn-smart-cleanup-and-recovery'),
                'can_cleanup' => false,
            );
        }

        $registry = ARNSMTCLARC_Registry_Lookup::evaluate_item($item);
        if (!empty($registry['is_protected'])) {
            return array(
                'classification' => 'protected',
                'reason' => $this->registry_reason($registry, __('Protected by Registry protection map.', 'arn-smart-cleanup-and-recovery')),
                'can_cleanup' => false,
                'registry' => $registry,
            );
        }

        if (($registry['risk'] ?? '') === 'needs_review') {
            return array(
                'classification' => 'needs_review',
                'reason' => $this->registry_reason($registry, __('Registry requires manual review for this item.', 'arn-smart-cleanup-and-recovery')),
                'can_cleanup' => false,
                'registry' => $registry,
            );
        }

        if ($this->is_protected_item($item, $protected_data)) {
            return array(
                'classification' => 'protected',
                'reason' => __('Protected by Environment Results policy.', 'arn-smart-cleanup-and-recovery'),
                'can_cleanup' => false,
            );
        }

        if ($this->matches_required($module, $cleanup_mode, $snapshot_required)) {
            return array(
                'classification' => 'snapshot_required',
                'reason' => __('Snapshot is required before this area can be cleaned.', 'arn-smart-cleanup-and-recovery'),
                'can_cleanup' => false,
            );
        }

        if ($this->matches_required($module, $cleanup_mode, $simulation_required)) {
            return array(
                'classification' => 'verify_required',
                'reason' => __('Verify is required before this item can move to cleanup.', 'arn-smart-cleanup-and-recovery'),
                'can_cleanup' => false,
            );
        }

        if (in_array($risk, array('high', 'critical'), true)) {
            return array(
                'classification' => 'needs_review',
                'reason' => __('High-risk preview item. Manual review required.', 'arn-smart-cleanup-and-recovery'),
                'can_cleanup' => false,
            );
        }

        if ($confidence < $threshold) {
            return array(
                'classification' => 'needs_review',
                'reason' => __('Confidence is below the Environment Results threshold.', 'arn-smart-cleanup-and-recovery'),
                'can_cleanup' => false,
            );
        }

        return array(
            'classification' => 'safe_to_clean',
            'reason' => __('Safe preview candidate. Cleanup still requires explicit later action.', 'arn-smart-cleanup-and-recovery'),
            'can_cleanup' => true,
        );
    }

    private function is_false_positive_guarded_item(array $item) {
        $fields = array('table', 'table_name', 'option_name', 'meta_key', 'item_key', 'title', 'path', 'file');
        $haystack = '';
        foreach ($fields as $field) {
            if (!empty($item[$field])) {
                $haystack .= ' ' . strtolower((string) $item[$field]);
            }
        }

        if ($haystack === '') {
            return false;
        }

        $protected_needles = array(
            'actionscheduler_', 'action_scheduler',
            'woocommerce_', '_woocommerce_', 'wc_', '_wc_',
            'arndualfix_', 'arn_dualfix_', 'arn_webpix_', 'arnwebpix_', 'arn_linkix_', 'arnlinkix_', 'arn_clonex_', 'arnclonex_',
            'rank_math_', 'wpseo_', 'yoast_',
            'elementor_', '_elementor_', 'wpb_', '_wpb_',
            'acf_', '_acf_', 'pods_', '_pods_'
        );

        foreach ($protected_needles as $needle) {
            if (strpos($haystack, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    private function registry_reason(array $registry, $fallback) {
        if (!empty($registry['matches'][0]['message'])) {
            return sanitize_text_field($registry['matches'][0]['message']);
        }

        return $fallback;
    }

    private function is_protected_item(array $item, array $protected_data) {
        $module = sanitize_key($item['module'] ?? '');
        $item_type = sanitize_key($item['item_type'] ?? '');
        $cleanup_mode = sanitize_key($item['cleanup_mode'] ?? '');
        $path = (string) ($item['path'] ?? '');
        $title = strtolower((string) ($item['title'] ?? ''));

        if (in_array('builder', $protected_data, true) && (strpos($cleanup_mode, 'builder') !== false || strpos($item_type, 'builder') !== false)) {
            return true;
        }

        if (in_array('seo', $protected_data, true) && (strpos($cleanup_mode, 'seo') !== false || strpos($item_type, 'seo') !== false)) {
            return true;
        }

        return false;
    }

    private function matches_required($module, $cleanup_mode, array $required) {
        foreach ($required as $rule) {
            $rule = sanitize_key($rule);

            if ($rule === $module || $rule === $cleanup_mode) {
                return true;
            }

            if (strpos($cleanup_mode, $rule) !== false || strpos($module, $rule) !== false) {
                return true;
            }
        }

        return false;
    }
}
