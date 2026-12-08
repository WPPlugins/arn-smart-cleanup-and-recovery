<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Impact_Calculator {

    public function calculate_item(array $item, array $classification, array $context) {
        $bytes = absint($item['bytes'] ?? 0);
        $risk = sanitize_key($item['risk'] ?? 'low');
        $confidence = absint($item['confidence'] ?? 0);
        $safety = sanitize_key($classification['classification'] ?? 'needs_review');

        if ($safety === 'protected') {
            $recoverable = 0;
        } elseif (in_array($safety, array('safe_to_clean', 'needs_review', 'verify_required', 'snapshot_required'), true)) {
            $recoverable = $bytes;
        } else {
            $recoverable = 0;
        }

        return array(
            'estimated_recovery_bytes' => $recoverable,
            'performance_gain' => $this->performance_gain($recoverable, $risk),
            'cleanup_value' => $this->cleanup_value($recoverable, $confidence, $safety),
            'confidence' => $confidence,
            'risk' => $risk,
        );
    }

    public function summarize(array $items, array $context) {
        $totals = array(
            'estimated_recovery_bytes' => 0,
            'safe_recovery_bytes' => 0,
            'review_recovery_bytes' => 0,
            'protected_bytes' => 0,
            'safe_to_clean' => 0,
            'needs_review' => 0,
            'protected' => 0,
            'verify_required' => 0,
            'snapshot_required' => 0,
        );

        $modules = array();

        foreach ($items as $item) {
            $module = sanitize_key($item['module'] ?? 'unknown');
            $safety = sanitize_key($item['safety_classification'] ?? 'needs_review');
            $impact = isset($item['impact']) && is_array($item['impact']) ? $item['impact'] : array();
            $bytes = absint($impact['estimated_recovery_bytes'] ?? 0);
            $raw_bytes = absint($item['bytes'] ?? 0);

            if (!isset($modules[$module])) {
                $modules[$module] = array(
                    'items' => 0,
                    'estimated_recovery_bytes' => 0,
                    'safe_to_clean' => 0,
                    'needs_review' => 0,
                    'protected' => 0,
                    'verify_required' => 0,
                    'snapshot_required' => 0,
                );
            }

            $modules[$module]['items']++;
            $modules[$module]['estimated_recovery_bytes'] += $bytes;

            if (isset($modules[$module][$safety])) {
                $modules[$module][$safety]++;
            }

            if (isset($totals[$safety])) {
                $totals[$safety]++;
            }

            $totals['estimated_recovery_bytes'] += $bytes;

            if ($safety === 'safe_to_clean') {
                $totals['safe_recovery_bytes'] += $bytes;
            } elseif ($safety === 'protected') {
                $totals['protected_bytes'] += $raw_bytes;
            } else {
                $totals['review_recovery_bytes'] += $bytes;
            }
        }

        return array(
            'totals' => $totals,
            'modules' => $modules,
            'estimated_speed_gain' => $this->overall_speed_gain($totals['estimated_recovery_bytes']),
        );
    }

    private function performance_gain($bytes, $risk) {
        if ($bytes >= 50 * MB_IN_BYTES) {
            return 'high';
        }

        if ($bytes >= 10 * MB_IN_BYTES || in_array($risk, array('medium', 'high'), true)) {
            return 'medium';
        }

        if ($bytes > 0) {
            return 'low';
        }

        return 'none';
    }

    private function cleanup_value($bytes, $confidence, $safety) {
        if ($safety === 'protected') {
            return 'none';
        }

        if ($bytes >= 20 * MB_IN_BYTES && $confidence >= 90) {
            return 'high';
        }

        if ($bytes >= 5 * MB_IN_BYTES || $confidence >= 80) {
            return 'medium';
        }

        return 'low';
    }

    private function overall_speed_gain($bytes) {
        if ($bytes >= 200 * MB_IN_BYTES) {
            return '10–18%';
        }

        if ($bytes >= 50 * MB_IN_BYTES) {
            return '6–12%';
        }

        if ($bytes > 0) {
            return '2–6%';
        }

        return '0%';
    }
}
