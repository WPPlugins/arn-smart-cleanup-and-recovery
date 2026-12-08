<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Verify -> Cleanup gate normalizer. Produces one stable gate contract for
 * state, AJAX, UI and the cleanup executor:
 * - ready: safe items can be cleaned now.
 * - review_required: safe items may be cleaned, review items stay blocked until manual approval.
 * - blocked: no cleanup is allowed.
 */
class ARNSMTCLARC_Cleanup_Gate {

    public function evaluate_summary(array $verify_summary) {
        $reasons = array();

        if (empty($verify_summary)) {
            return $this->decision(false, 'blocked', 'verify_missing', array(__('Verify is required before cleanup.', 'arn-smart-cleanup-and-recovery')), 0, 0, 0);
        }

        if (sanitize_text_field($verify_summary['preview_id'] ?? '') === '') {
            return $this->decision(false, 'blocked', 'verify_preview_missing', array(__('Verify is not connected to a Preview ID.', 'arn-smart-cleanup-and-recovery')), 0, 0, 0);
        }

        $safe_count = absint($verify_summary['safe_count'] ?? $verify_summary['auto_cleanup_allowed_count'] ?? 0);
        $auto_safe_count = absint($verify_summary['auto_review_safe_count'] ?? 0);
        $explicit_allowed_count = absint($verify_summary['auto_cleanup_allowed_count'] ?? 0);
        // Cleanup gate opens when Verify produced safe items. Dangerous/
        // review items remain item-level blocked; they must not block the
        // safe subset.
        $safe_allowed_count = max($safe_count, $auto_safe_count, $explicit_allowed_count);
        $review_count = absint($verify_summary['needs_review_count'] ?? $verify_summary['auto_review_manual_count'] ?? 0);
        $dangerous_count = absint($verify_summary['dangerous_count'] ?? $verify_summary['auto_review_blocked_count'] ?? 0);
        $status = sanitize_key($verify_summary['status'] ?? '');

        if (($dangerous_count > 0 || $status === 'blocked') && $safe_allowed_count < 1) {
            $reasons[] = sprintf(
                /* translators: %d: dangerous item count. */
                _n('%d dangerous/restricted item blocks cleanup because no safe item was approved.', '%d dangerous/restricted items block cleanup because no safe item was approved.', max(1, $dangerous_count), 'arn-smart-cleanup-and-recovery'),
                max(1, $dangerous_count)
            );
            return $this->decision(false, 'blocked', 'dangerous_items_blocked', $reasons, $safe_allowed_count, $review_count, $dangerous_count);
        }

        if ($safe_allowed_count < 1) {
            $reasons[] = __('Verify did not approve any safe cleanup item.', 'arn-smart-cleanup-and-recovery');
            if ($review_count > 0) {
                $reasons[] = __('Only review-required items were found. Manual approval is required before cleanup.', 'arn-smart-cleanup-and-recovery');
            }
            return $this->decision(false, 'blocked', 'no_safe_items_approved', $reasons, $safe_allowed_count, $review_count, $dangerous_count);
        }

        if ($review_count > 0 || $dangerous_count > 0 || !empty($verify_summary['manual_approval_required']) || $status === 'blocked') {
            $reasons[] = sprintf(
                /* translators: %d: safe item count. */
                _n('%d safe item can run now.', '%d safe items can run now.', $safe_allowed_count, 'arn-smart-cleanup-and-recovery'),
                $safe_allowed_count
            );
            if ($review_count > 0) {
                $reasons[] = sprintf(
                    /* translators: %d: review item count. */
                    _n('%d item requires manual review and will stay blocked.', '%d items require manual review and will stay blocked.', max(1, $review_count), 'arn-smart-cleanup-and-recovery'),
                    max(1, $review_count)
                );
            }
            if ($dangerous_count > 0 || $status === 'blocked') {
                $reasons[] = sprintf(
                    /* translators: %d: dangerous item count. */
                    _n('%d dangerous/restricted item will stay blocked.', '%d dangerous/restricted items will stay blocked.', max(1, $dangerous_count), 'arn-smart-cleanup-and-recovery'),
                    max(1, $dangerous_count)
                );
            }
            return $this->decision(true, 'review_required', 'safe_items_with_review_required', $reasons, $safe_allowed_count, $review_count, $dangerous_count);
        }

        $reasons[] = sprintf(
            /* translators: %d: safe item count. */
            _n('%d safe item approved by Verify.', '%d safe items approved by Verify.', $safe_allowed_count, 'arn-smart-cleanup-and-recovery'),
            $safe_allowed_count
        );
        return $this->decision(true, 'ready', 'cleanup_ready', $reasons, $safe_allowed_count, $review_count, $dangerous_count);
    }

    public function evaluate_item(array $item) {
        $decision = sanitize_key($item['auto_review_decision'] ?? $item['verify_risk'] ?? 'needs_review');
        $recommendation = sanitize_key($item['cleanup_recommendation'] ?? 'manual_review_required');
        $allowed_by_verify = !empty($item['cleanup_allowed_by_verify']);

        if ($decision === 'dangerous') {
            return $this->decision(false, 'blocked', 'item_dangerous', array(__('Verify marks this item as dangerous.', 'arn-smart-cleanup-and-recovery')), 0, 0, 1);
        }

        if ($decision === 'needs_review') {
            return $this->decision(false, 'review_required', 'item_needs_review', array(__('Verify requires manual review for this item.', 'arn-smart-cleanup-and-recovery')), 0, 1, 0);
        }

        if ($decision !== 'safe') {
            return $this->decision(false, 'blocked', 'item_not_approved', array(__('Verify did not mark this item as safe.', 'arn-smart-cleanup-and-recovery')), 0, 0, 0);
        }

        if ($recommendation === 'cleanup_not_recommended') {
            return $this->decision(false, 'blocked', 'item_not_recommended', array(__('Verify does not recommend cleanup for this item.', 'arn-smart-cleanup-and-recovery')), 0, 0, 0);
        }

        // Some older payloads mark items as safe but do not set the explicit
        // cleanup_allowed flag. Safe items are treated as cleanup-eligible
        // while needs_review/dangerous items stay blocked at item level.
        if (!$allowed_by_verify && $recommendation !== 'safe_cleanup') {
            $recommendation = 'safe_cleanup';
        }

        return $this->decision(true, 'ready', 'item_allowed', array(__('Verify item gate approved cleanup.', 'arn-smart-cleanup-and-recovery')), 1, 0, 0);
    }

    private function decision($allowed, $status, $code, array $reasons, $safe_count = 0, $review_count = 0, $dangerous_count = 0) {
        $clean_reasons = array();
        foreach ($reasons as $reason) {
            $reason = sanitize_text_field($reason);
            if ($reason !== '') {
                $clean_reasons[] = $reason;
            }
        }

        return array(
            'allowed' => (bool) $allowed,
            'status' => sanitize_key($status),
            'code' => sanitize_key($code),
            'reason' => isset($clean_reasons[0]) ? $clean_reasons[0] : '',
            'reasons' => $clean_reasons,
            'safe_item_count' => absint($safe_count),
            'review_item_count' => absint($review_count),
            'dangerous_item_count' => absint($dangerous_count),
        );
    }
}
