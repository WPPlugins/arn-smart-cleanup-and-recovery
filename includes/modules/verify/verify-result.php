<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Normalizes Verify item payloads and summary payloads into a stable
 * contract. Does not delete or mutate WordPress data.
 */
class ARNSMTCLARC_Verify_Result {

    public static function item(array $preview_item, array $verify, array $dependency, array $registry, array $registry_impact, array $consequences = array()) {
        $risk = sanitize_key($verify['risk'] ?? 'needs_review');
        if (!in_array($risk, array('safe', 'needs_review', 'dangerous', 'protected'), true)) {
            $risk = 'needs_review';
        }

        $score = max(0, min(100, absint($verify['score'] ?? 40)));

        return array(
            'risk' => $risk,
            'score' => $score,
            'reason' => sanitize_text_field($verify['reason'] ?? __('Verify requires review.', 'arn-smart-cleanup-and-recovery')),
            'break_probability' => absint($verify['break_probability'] ?? self::break_probability($score, $risk)),
            'risk_label' => sanitize_text_field($verify['risk_label'] ?? ''),
            'risk_band' => sanitize_key($verify['risk_band'] ?? ''),
            'risk_multipliers' => isset($verify['multipliers']) && is_array($verify['multipliers']) ? $verify['multipliers'] : array(),
            'auto_review_required' => !empty($verify['auto_review_required']),
            'cleanup_gate' => sanitize_key($verify['cleanup_gate'] ?? ''),
            'dependency_count' => absint($dependency['dependency_count'] ?? 0),
            'registry_impact_count' => absint($registry_impact['effect_count'] ?? 0),
            'has_registry_protection' => !empty($registry['registry_protected']),
            'has_relation_graph' => !empty($dependency['relation_graph']),
            'consequence_count' => count($consequences),
            'consequences' => self::sanitize_consequences($consequences),
            'source_item_key' => sanitize_text_field($preview_item['item_key'] ?? ''),
            'source_item_type' => sanitize_key($preview_item['item_type'] ?? ''),
        );
    }

    public static function summary(array $summary, array $items) {
        $summary['engine'] = $summary['engine'] ?? 'real_risk_scoring_engine';
        $summary['verify_core_version'] = '1.0.0';
        $summary['consequence_count'] = self::count_consequences($items);
        $summary['high_consequence_count'] = self::count_consequences_by_severity($items, array('high', 'critical'));
        $summary['break_probability_avg'] = self::average_break_probability($items);
        $summary['core_ready'] = true;
        return $summary;
    }

    private static function sanitize_consequences(array $consequences) {
        $clean = array();
        foreach ($consequences as $consequence) {
            if (!is_array($consequence)) {
                continue;
            }
            $clean[] = array(
                'system' => sanitize_text_field($consequence['system'] ?? ''),
                'message' => sanitize_text_field($consequence['message'] ?? ''),
                'severity' => sanitize_key($consequence['severity'] ?? 'medium'),
                'relation_type' => sanitize_key($consequence['relation_type'] ?? ''),
                'context' => isset($consequence['context']) && is_array($consequence['context']) ? $consequence['context'] : array(),
            );
        }
        return $clean;
    }

    private static function break_probability($score, $risk) {
        $score = max(0, min(100, absint($score)));
        if ($risk === 'protected') {
            return 100;
        }
        if ($risk === 'dangerous') {
            return max(75, $score);
        }
        if ($risk === 'needs_review') {
            return max(35, min(85, $score));
        }
        return min(25, $score);
    }

    private static function count_consequences(array $items) {
        $count = 0;
        foreach ($items as $item) {
            $count += absint($item['verify_v2']['consequence_count'] ?? 0);
        }
        return $count;
    }

    private static function count_consequences_by_severity(array $items, array $severities) {
        $count = 0;
        foreach ($items as $item) {
            foreach ((array) ($item['verify_v2']['consequences'] ?? array()) as $consequence) {
                if (in_array(sanitize_key($consequence['severity'] ?? ''), $severities, true)) {
                    $count++;
                }
            }
        }
        return $count;
    }

    private static function average_break_probability(array $items) {
        if (empty($items)) {
            return 0;
        }
        $total = 0;
        $count = 0;
        foreach ($items as $item) {
            $total += absint($item['verify_v2']['break_probability'] ?? 0);
            $count++;
        }
        return $count > 0 ? (int) round($total / $count) : 0;
    }
}
