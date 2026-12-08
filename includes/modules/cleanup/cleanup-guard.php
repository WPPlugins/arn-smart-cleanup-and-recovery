<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Cleanup_Guard {

    public function evaluate(array $item) {
        $registry = ARNSMTCLARC_Registry_Lookup::evaluate_item($item);

        $classification = sanitize_key($item['safety_classification'] ?? '');
        $preview_allows_cleanup = !empty($item['can_cleanup_later']) || $classification === 'safe_to_clean';
        $risk_level = sanitize_key($registry['risk'] ?? 'unknown');
        $is_protected = !empty($registry['is_protected']);
        $registry_allows_delete = !empty($registry['can_delete']);

        $arn_policy = (new ARNSMTCLARC_ARN_Cleanup_Policy())->evaluate($item, $registry);

        $smart_review = isset($item['smart_auto_review']) && is_array($item['smart_auto_review']) ? $item['smart_auto_review'] : array();
        if (!empty($smart_review)) {
            $smart_decision = sanitize_key($smart_review['decision'] ?? 'needs_review');
            if ($smart_decision === 'dangerous') {
                return $this->decision(false, 'verify_dangerous', $this->smart_reason($smart_review, __('Smart Auto Review blocks cleanup for this item.', 'arn-smart-cleanup-and-recovery')), $registry, array(), $smart_review);
            }
            if ($smart_decision === 'needs_review') {
                return $this->decision(false, 'manual_review_required', $this->smart_reason($smart_review, __('Smart Auto Review requires manual approval before cleanup.', 'arn-smart-cleanup-and-recovery')), $registry, array(), $smart_review);
            }
            if ($smart_decision === 'safe' && empty($smart_review['cleanup_allowed'])) {
                return $this->decision(false, 'verify_not_allowed', __('Verify did not explicitly allow cleanup for this item.', 'arn-smart-cleanup-and-recovery'), $registry, array(), $smart_review);
            }
        }

        if (!empty($arn_policy['matched'])) {
            if ($arn_policy['status'] === 'protected') {
                return $this->decision(false, 'arn_protected', $arn_policy['reason'], $registry, $arn_policy);
            }

            if ($arn_policy['status'] === 'needs_review') {
                return $this->decision(false, 'arn_needs_review', $arn_policy['reason'], $registry, $arn_policy);
            }

            if (!empty($arn_policy['allowed'])) {
                return $this->decision(true, 'arn_safe_cache', $arn_policy['reason'], $registry, $arn_policy);
            }

            return $this->decision(false, 'arn_policy_blocked', $arn_policy['reason'], $registry, $arn_policy);
        }

        if ($is_protected) {
            return $this->decision(false, 'protected', $this->reason($registry, __('Registry marks this item as protected.', 'arn-smart-cleanup-and-recovery')), $registry);
        }

        if (!$preview_allows_cleanup) {
            return $this->decision(false, 'preview_blocked', __('Preview did not classify this item as safe to clean.', 'arn-smart-cleanup-and-recovery'), $registry);
        }

        if ($risk_level === 'needs_review') {
            return $this->decision(false, 'needs_review', $this->reason($registry, __('Registry requires manual review before cleanup.', 'arn-smart-cleanup-and-recovery')), $registry);
        }

        if ($risk_level === 'dangerous' || $risk_level === 'critical') {
            return $this->decision(false, 'dangerous', __('Registry risk level blocks cleanup.', 'arn-smart-cleanup-and-recovery'), $registry);
        }

        if (!$registry_allows_delete) {
            return $this->decision(false, 'unknown', __('Registry did not explicitly allow this cleanup candidate. Unknown data is blocked.', 'arn-smart-cleanup-and-recovery'), $registry);
        }

        return $this->decision(true, 'allowed', __('Registry-aware cleanup check passed.', 'arn-smart-cleanup-and-recovery'), $registry);
    }

    private function smart_reason(array $smart_review, $fallback) {
        if (!empty($smart_review['review_reasons']) && is_array($smart_review['review_reasons'])) {
            return sanitize_text_field((string) reset($smart_review['review_reasons']));
        }

        return $fallback;
    }

    private function reason(array $registry, $fallback) {
        if (!empty($registry['matches'][0]['message'])) {
            return sanitize_text_field($registry['matches'][0]['message']);
        }

        return $fallback;
    }

    private function decision($allowed, $status, $reason, array $registry, array $arn_policy = array(), array $smart_review = array()) {
        return array(
            'allowed' => (bool) $allowed,
            'status' => sanitize_key($status),
            'reason' => sanitize_text_field($reason),
            'registry' => $registry,
            'risk_level' => sanitize_key($registry['risk'] ?? 'unknown'),
            'is_protected' => !empty($registry['is_protected']),
            'can_delete' => !empty($registry['can_delete']),
            'arn_policy' => $arn_policy,
            'smart_auto_review' => $smart_review,
        );
    }
}
