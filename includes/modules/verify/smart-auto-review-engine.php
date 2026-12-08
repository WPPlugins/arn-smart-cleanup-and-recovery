<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Smart_Auto_Review_Engine {

    const SAFE_MAX_SCORE = 34;
    const REVIEW_MIN_SCORE = 35;
    const DANGEROUS_MIN_SCORE = 82;
    const DANGEROUS_BREAK_PROBABILITY = 85;

    public function decide(array $item, array $verify, array $dependency, array $registry, array $registry_impact) {
        $risk_score = absint($verify['risk_score'] ?? $verify['score'] ?? 40);
        $break_probability = absint($verify['break_probability'] ?? 0);
        $confidence = absint($verify['confidence'] ?? $item['confidence'] ?? 50);
        $risk = sanitize_key($verify['risk'] ?? 'needs_review');
        $reasons = array();
        $signals = array();

        $relation_map = isset($registry_impact['relation_map_v2']) && is_array($registry_impact['relation_map_v2']) ? $registry_impact['relation_map_v2'] : array();
        $protection = isset($registry_impact['protection_execution']) && is_array($registry_impact['protection_execution']) ? $registry_impact['protection_execution'] : array();
        $arn_policy = isset($registry_impact['arn_cleanup_policy']) && is_array($registry_impact['arn_cleanup_policy']) ? $registry_impact['arn_cleanup_policy'] : array();

        $has_protected_owner = !empty($registry['registry_protected']) || !empty($registry['is_protected']) || $risk === 'protected';
        $has_active_relation = !empty($relation_map['has_blocking_relation']) || !empty($relation_map['requires_review']) || absint($dependency['dependency_count'] ?? 0) > 0;
        $has_unknown_owner = $this->has_unknown_owner($item, $registry, $registry_impact);
        $has_protection_signal = !empty($protection['has_protection_signal']);
        $has_dangerous_arn_policy = !empty($arn_policy['matched']) && empty($arn_policy['allowed']) && in_array(sanitize_key($arn_policy['status'] ?? ''), array('protected', 'dangerous'), true);
        $chain_depth = $this->chain_depth($relation_map);

        if ($has_protected_owner) {
            $signals[] = 'protected_owner';
            $reasons[] = __('Protected owner detected by registry/protection map.', 'arn-smart-cleanup-and-recovery');
        }

        if ($has_dangerous_arn_policy) {
            $signals[] = 'arn_policy_block';
            $reasons[] = sanitize_text_field($arn_policy['reason'] ?? __('ARN cleanup policy blocks this item.', 'arn-smart-cleanup-and-recovery'));
        }

        if ($has_protection_signal) {
            $signals[] = 'protection_signal';
            $reasons[] = sanitize_text_field($protection['summary'] ?? __('Builder, SEO, custom field or protected data signal detected.', 'arn-smart-cleanup-and-recovery'));
        }

        if ($has_active_relation) {
            $signals[] = 'active_relation';
            $reasons[] = sanitize_text_field($relation_map['summary'] ?? __('Active relation or dependency signal detected.', 'arn-smart-cleanup-and-recovery'));
        }

        if ($chain_depth > 2) {
            $signals[] = 'deep_relation_chain';
            $reasons[] = sprintf(__('Deep relation chain depth is %d. Cleanup is blocked until manually reviewed.', 'arn-smart-cleanup-and-recovery'), $chain_depth);
        }

        if ($chain_depth > 1) {
            $signals[] = 'relation_chain';
            $reasons[] = sprintf(__('Relation chain depth is %d.', 'arn-smart-cleanup-and-recovery'), $chain_depth);
        }

        if ($has_unknown_owner) {
            $signals[] = 'unknown_owner';
            $reasons[] = __('Unknown owner detected. Unknown data requires manual review.', 'arn-smart-cleanup-and-recovery');
        }

        if ($break_probability >= self::DANGEROUS_BREAK_PROBABILITY) {
            $signals[] = 'high_break_probability';
            $reasons[] = sprintf(__('Break probability is %d%%.', 'arn-smart-cleanup-and-recovery'), $break_probability);
        }

        if ($confidence < 45) {
            $signals[] = 'low_confidence';
            $reasons[] = sprintf(__('Confidence is low (%d%%).', 'arn-smart-cleanup-and-recovery'), $confidence);
        }

        $decision = 'needs_review';
        $recommendation = 'manual_review_required';
        $cleanup_allowed = false;
        $auto_mode_allowed = false;

        if ($this->has_high_value_relation($relation_map) || $has_protected_owner || $has_dangerous_arn_policy || $risk === 'dangerous' || $risk_score >= self::DANGEROUS_MIN_SCORE || $break_probability >= self::DANGEROUS_BREAK_PROBABILITY) {
            $decision = 'dangerous';
            $recommendation = 'cleanup_not_recommended';
        } elseif ($has_active_relation || $has_unknown_owner || $has_protection_signal || $chain_depth > 1 || $confidence < 60 || $risk === 'needs_review') {
            $decision = 'needs_review';
            $recommendation = 'manual_review_required';
        } elseif ($risk === 'safe' && $risk_score <= self::SAFE_MAX_SCORE && $confidence >= 70) {
            $decision = 'safe';
            $recommendation = 'safe_cleanup';
            $cleanup_allowed = true;
            $auto_mode_allowed = true;
            $reasons[] = __('High confidence and low risk. Cleanup may proceed through the safe plan.', 'arn-smart-cleanup-and-recovery');
        }

        if (empty($reasons)) {
            $reasons[] = __('Smart Auto Review requires manual review because no explicit safe decision was produced.', 'arn-smart-cleanup-and-recovery');
        }

        return array(
            'engine' => 'smart_auto_review',
            'decision' => $decision,
            'recommendation' => $recommendation,
            'cleanup_allowed' => (bool) $cleanup_allowed,
            'auto_mode_allowed' => (bool) $auto_mode_allowed,
            'manual_approval_required' => $decision === 'needs_review',
            'blocked' => $decision === 'dangerous',
            'review_reasons' => $this->dedupe($reasons),
            'signals' => $this->dedupe($signals),
            'score' => $risk_score,
            'break_probability' => $break_probability,
            'confidence' => $confidence,
            'chain_depth' => $chain_depth,
            'thresholds' => array(
                'safe_max_score' => self::SAFE_MAX_SCORE,
                'dangerous_min_score' => self::DANGEROUS_MIN_SCORE,
                'dangerous_break_probability' => self::DANGEROUS_BREAK_PROBABILITY,
            ),
        );
    }

    private function has_high_value_relation(array $relation_map) {
        $types = isset($relation_map['relation_types']) && is_array($relation_map['relation_types']) ? $relation_map['relation_types'] : array();
        $systems = isset($relation_map['affected_systems']) && is_array($relation_map['affected_systems']) ? $relation_map['affected_systems'] : array();
        $blocked = array('subscription','renewal','payment_token','marketplace','vendor','order','customer');
        foreach (array_merge($types, $systems) as $value) {
            if (in_array(sanitize_key($value), $blocked, true)) {
                return true;
            }
        }
        return false;
    }

    private function has_unknown_owner(array $item, array $registry, array $registry_impact) {
        if (!empty($registry['registry_matches']) || !empty($registry['matches'])) {
            return false;
        }

        if (!empty($registry_impact['arn_cleanup_policy']['matched']) || !empty($registry_impact['protection_execution']['has_protection_signal'])) {
            return false;
        }

        $owner = sanitize_key($item['owner'] ?? $item['plugin_owner'] ?? $item['source_plugin'] ?? '');
        if ($owner === '' || $owner === 'unknown') {
            $type = sanitize_key($item['item_type'] ?? '');
            return !in_array($type, array('revision', 'autosave', 'trash_post', 'expired_transient'), true);
        }

        return false;
    }

    private function chain_depth(array $relation_map) {
        $depth = absint($relation_map['chain_depth'] ?? 0);
        $chains = isset($relation_map['chains']) && is_array($relation_map['chains']) ? $relation_map['chains'] : array();

        foreach ($chains as $chain) {
            if (is_array($chain)) {
                $depth = max($depth, count($chain));
            }
        }

        return $depth;
    }

    private function dedupe(array $items) {
        $out = array();
        foreach ($items as $item) {
            $item = sanitize_text_field((string) $item);
            if ($item !== '') {
                $out[$item] = true;
            }
        }
        return array_values(array_keys($out));
    }
}
