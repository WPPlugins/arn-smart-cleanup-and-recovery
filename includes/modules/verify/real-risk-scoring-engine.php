<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Real_Risk_Scoring_Engine {

    /**
     * Score one verify item.
     *
     * @param array<string,mixed> $item Preview item.
     * @param array<string,mixed> $dependency Dependency analysis.
     * @param array<string,mixed> $registry Registry validation.
     * @param array<string,mixed> $registry_impact Registry impact analysis.
     * @param array<string,mixed> $base_verify Initial classification.
     * @return array<string,mixed>
     */
    public function score(array $item, array $dependency, array $registry, array $registry_impact, array $base_verify) {
        $base_risk = sanitize_key($base_verify['risk'] ?? 'needs_review');
        $base_score = max(0, min(100, absint($base_verify['score'] ?? 40)));
        $base_score = $this->normalize_base_score($base_score, $base_risk, $item);

        $severity = $this->severity_multiplier($item);
        $protection = $this->protection_multiplier($registry, $registry_impact, $item);
        $relation = $this->relation_multiplier($dependency, $registry_impact);
        $owner = $this->owner_multiplier($item, $registry, $registry_impact);
        $confidence = $this->confidence_multiplier($item, $base_verify);

        $raw_score = (int) round($base_score * $severity['multiplier'] * $protection['multiplier'] * $relation['multiplier'] * $owner['multiplier'] * $confidence['multiplier']);
        $additive = $this->additive_risk($dependency, $registry, $registry_impact);
        $score = min(100, max(0, $raw_score + $additive));

        if (!empty($registry['registry_protected']) || $base_risk === 'protected') {
            $score = 100;
        }

        $break_probability = $this->break_probability($score, $base_risk, $dependency, $registry, $registry_impact);
        $risk = $this->risk_label($score, $break_probability, $base_risk, $registry, $registry_impact);
        $reasons = $this->reasons($risk, $base_verify, $dependency, $registry, $registry_impact, array($severity, $protection, $relation, $owner, $confidence));

        return array(
            'engine' => 'real_risk_scoring_engine',
            'risk' => $risk,
            'score' => (int) $score,
            'break_probability' => (int) $break_probability,
            'reason' => implode(' ', array_slice($reasons, 0, 2)),
            'risk_label' => $this->human_label($risk, $score),
            'risk_band' => $this->risk_band($score),
            'multipliers' => array(
                'severity' => $severity,
                'protection' => $protection,
                'relation' => $relation,
                'owner' => $owner,
                'confidence' => $confidence,
            ),
            'additive_risk' => (int) $additive,
            'reasons' => $reasons,
            'auto_review_required' => in_array($risk, array('needs_review', 'dangerous', 'protected'), true),
            'cleanup_gate' => $risk === 'safe' ? 'allowed_by_verify' : 'blocked_until_review',
        );
    }

    private function normalize_base_score($score, $risk, array $item) {
        if ($risk === 'protected') {
            return 100;
        }
        if ($risk === 'dangerous') {
            return max(75, $score);
        }
        if ($risk === 'needs_review') {
            return max(35, $score);
        }
        if (sanitize_key($item['safety_classification'] ?? '') === 'safe_to_clean') {
            return min(24, max(6, $score));
        }
        return max(20, $score);
    }

    private function severity_multiplier(array $item) {
        $severity = sanitize_key($item['severity'] ?? ($item['payload']['severity'] ?? 'medium'));
        $map = array(
            'low' => 0.85,
            'medium' => 1.00,
            'high' => 1.25,
            'critical' => 1.55,
        );
        return array(
            'value' => $severity,
            'multiplier' => $map[$severity] ?? 1.00,
            'reason' => sprintf('Severity multiplier applied: %s.', $severity ?: 'medium'),
        );
    }

    private function protection_multiplier(array $registry, array $registry_impact, array $item) {
        $multiplier = 1.0;
        $signals = array();

        if (!empty($registry['registry_protected'])) {
            $multiplier = 9.99;
            $signals[] = 'registry_protected';
        }

        if (!empty($registry_impact['protection_execution']['has_protection_signal'])) {
            $multiplier += 0.55;
            $signals[] = 'seo_builder_custom_field_protection';
        }

        if (!empty($registry_impact['arn_impact']['has_arn_impact']) || !empty($registry_impact['arn_cleanup_policy']['matched'])) {
            $multiplier += 0.45;
            $signals[] = 'arn_policy';
        }

        if (sanitize_key($item['safety_classification'] ?? '') === 'protected') {
            $multiplier = max($multiplier, 4.0);
            $signals[] = 'preview_protected';
        }

        return array(
            'signals' => array_values(array_unique($signals)),
            'multiplier' => min(9.99, round($multiplier, 2)),
            'reason' => empty($signals) ? 'No protection multiplier.' : 'Protection signals: ' . implode(', ', array_unique($signals)) . '.',
        );
    }

    private function relation_multiplier(array $dependency, array $registry_impact) {
        $relation_map = isset($registry_impact['relation_map_v2']) && is_array($registry_impact['relation_map_v2']) ? $registry_impact['relation_map_v2'] : array();
        $dependency_count = absint($dependency['dependency_count'] ?? 0);
        $multiplier = 1.0 + min(0.60, $dependency_count * 0.08);
        $signals = array();

        if (!empty($relation_map['has_relation_map'])) {
            $multiplier = max($multiplier, (float) ($relation_map['risk_multiplier'] ?? 1.25));
            $signals[] = 'relation_map';
        }

        if (!empty($relation_map['has_blocking_relation'])) {
            $multiplier += 0.45;
            $signals[] = 'blocking_relation';
        }

        if (!empty($relation_map['chains'])) {
            $multiplier += 0.25;
            $signals[] = 'dependency_chain';
        }

        foreach ((array) ($relation_map['relation_types'] ?? array()) as $type) {
            $type = sanitize_key($type);
            if (in_array($type, array('woocommerce', 'variation', 'builder', 'elementor', 'divi', 'wpbakery', 'arn', 'clonex'), true)) {
                $signals[] = $type;
            }
        }

        return array(
            'dependency_count' => $dependency_count,
            'signals' => array_values(array_unique($signals)),
            'multiplier' => min(3.25, round($multiplier, 2)),
            'reason' => empty($signals) ? 'No relation multiplier.' : 'Relation signals: ' . implode(', ', array_unique($signals)) . '.',
        );
    }

    private function owner_multiplier(array $item, array $registry, array $registry_impact) {
        $owner = sanitize_key($item['owner'] ?? ($item['payload']['owner'] ?? ''));
        $owner_status = sanitize_key($item['owner_status'] ?? ($item['payload']['owner_status'] ?? 'unknown'));
        $multiplier = 1.0;
        $signals = array();

        if ($owner_status === 'unknown' || $owner === '') {
            $multiplier += 0.20;
            $signals[] = 'unknown_owner';
        }

        if ($owner_status === 'inactive' || $owner_status === 'removed') {
            $multiplier += 0.10;
            $signals[] = $owner_status . '_owner';
        }

        if (!empty($registry['registry_matches'])) {
            $multiplier += 0.15;
            $signals[] = 'registry_owner_match';
        }

        if (!empty($registry_impact['labels'])) {
            $signals = array_merge($signals, array_map('sanitize_key', (array) $registry_impact['labels']));
        }

        return array(
            'owner' => $owner,
            'owner_status' => $owner_status,
            'signals' => array_values(array_unique(array_filter($signals))),
            'multiplier' => min(1.75, round($multiplier, 2)),
            'reason' => empty($signals) ? 'Owner is not increasing risk.' : 'Owner signals: ' . implode(', ', array_unique(array_filter($signals))) . '.',
        );
    }

    private function confidence_multiplier(array $item, array $base_verify) {
        $confidence = absint($item['confidence'] ?? ($item['payload']['confidence'] ?? 70));
        $multiplier = 1.0;
        if ($confidence > 0 && $confidence < 50) {
            $multiplier += 0.25;
        } elseif ($confidence >= 50 && $confidence < 75) {
            $multiplier += 0.10;
        }

        if (sanitize_key($base_verify['risk'] ?? '') === 'needs_review') {
            $multiplier += 0.05;
        }

        return array(
            'confidence' => $confidence,
            'multiplier' => round($multiplier, 2),
            'reason' => $confidence < 75 ? 'Lower confidence increases review risk.' : 'Confidence does not increase risk.',
        );
    }

    private function additive_risk(array $dependency, array $registry, array $registry_impact) {
        $add = 0;
        $add += min(18, absint($dependency['dependency_count'] ?? 0) * 3);
        $add += min(18, absint($registry_impact['effect_count'] ?? 0) * 4);

        $relation_map = isset($registry_impact['relation_map_v2']) && is_array($registry_impact['relation_map_v2']) ? $registry_impact['relation_map_v2'] : array();
        if (!empty($relation_map['break_probability'])) {
            $add += (int) round(absint($relation_map['break_probability']) * 0.18);
        }
        if (!empty($registry['registry_protected'])) {
            $add += 100;
        }
        return min(100, $add);
    }

    private function break_probability($score, $base_risk, array $dependency, array $registry, array $registry_impact) {
        if (!empty($registry['registry_protected']) || $base_risk === 'protected') {
            return 100;
        }

        $probability = (int) round($score * 0.72);
        $probability += min(16, absint($dependency['dependency_count'] ?? 0) * 2);
        $probability += min(14, absint($registry_impact['effect_count'] ?? 0) * 3);

        $relation_map = isset($registry_impact['relation_map_v2']) && is_array($registry_impact['relation_map_v2']) ? $registry_impact['relation_map_v2'] : array();
        if (!empty($relation_map['break_probability'])) {
            $probability = max($probability, absint($relation_map['break_probability']));
        }

        if (!empty($relation_map['has_blocking_relation'])) {
            $probability = max($probability, 72);
        }

        return min(100, max(0, $probability));
    }

    private function risk_label($score, $break_probability, $base_risk, array $registry, array $registry_impact) {
        if (!empty($registry['registry_protected']) || $base_risk === 'protected') {
            return 'protected';
        }

        $arn_policy = isset($registry_impact['arn_cleanup_policy']) && is_array($registry_impact['arn_cleanup_policy']) ? $registry_impact['arn_cleanup_policy'] : array();
        if (!empty($arn_policy['matched']) && ($arn_policy['status'] ?? '') === 'protected') {
            return 'protected';
        }

        if ($score >= 85 || $break_probability >= 82 || $base_risk === 'dangerous') {
            return 'dangerous';
        }

        if ($score >= 34 || $break_probability >= 30 || $base_risk === 'needs_review') {
            return 'needs_review';
        }

        return 'safe';
    }

    private function reasons($risk, array $base_verify, array $dependency, array $registry, array $registry_impact, array $multipliers) {
        $reasons = array();
        $base_reason = sanitize_text_field($base_verify['reason'] ?? '');
        if ($base_reason !== '') {
            $reasons[] = $base_reason;
        }

        foreach ($multipliers as $multiplier) {
            if (($multiplier['multiplier'] ?? 1.0) > 1.0 && !empty($multiplier['reason'])) {
                $reasons[] = sanitize_text_field($multiplier['reason']);
            }
        }

        if (!empty($registry['registry_protected'])) {
            $reasons[] = __('Registry protection blocks cleanup.', 'arn-smart-cleanup-and-recovery');
        }
        if (!empty($registry_impact['relation_map_v2']['has_blocking_relation'])) {
            $reasons[] = __('Blocking relation raises cleanup consequence risk.', 'arn-smart-cleanup-and-recovery');
        }
        if (empty($reasons)) {
            $reasons[] = $risk === 'safe'
                ? __('No high-risk multiplier detected.', 'arn-smart-cleanup-and-recovery')
                : __('Verify score requires review.', 'arn-smart-cleanup-and-recovery');
        }
        return array_values(array_unique($reasons));
    }

    private function human_label($risk, $score) {
        if ($risk === 'protected') {
            return __('Protected', 'arn-smart-cleanup-and-recovery');
        }
        if ($risk === 'dangerous') {
            return __('Dangerous', 'arn-smart-cleanup-and-recovery');
        }
        if ($risk === 'needs_review') {
            return __('Needs Review', 'arn-smart-cleanup-and-recovery');
        }
        return $score <= 15 ? __('Safe', 'arn-smart-cleanup-and-recovery') : __('Low Risk', 'arn-smart-cleanup-and-recovery');
    }

    private function risk_band($score) {
        $score = absint($score);
        if ($score >= 85) {
            return 'critical';
        }
        if ($score >= 65) {
            return 'high';
        }
        if ($score >= 34) {
            return 'medium';
        }
        return 'low';
    }
}
