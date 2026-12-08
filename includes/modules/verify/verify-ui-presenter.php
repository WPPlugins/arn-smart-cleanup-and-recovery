<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Verify_UI_Presenter {

    public function build(array $summary, array $items) {
        $risk_rows = array();
        $system_rows = array();
        $reason_rows = array();
        $chain_rows = array();

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $title = sanitize_text_field($item['title'] ?? $item['label'] ?? $item['item_key'] ?? __('Detected item', 'arn-smart-cleanup-and-recovery'));
            $decision = sanitize_key($item['auto_review_decision'] ?? $item['verify_risk'] ?? 'needs_review');
            $score = absint($item['verify_score'] ?? ($item['verify_v2']['score'] ?? 0));
            $probability = absint($item['verify_v2']['break_probability'] ?? ($item['relation_map_v2']['break_probability'] ?? 0));
            $recommendation = sanitize_key($item['cleanup_recommendation'] ?? 'manual_review_required');

            $risk_rows[] = array(
                'title' => $title,
                'decision' => $decision,
                'score' => $score,
                'break_probability' => $probability,
                'recommendation' => $recommendation,
                'reason' => sanitize_text_field($item['verify_reason'] ?? $item['consequence_summary'] ?? ''),
            );

            foreach ((array) ($item['affected_systems'] ?? array()) as $system) {
                $system = sanitize_text_field($system);
                if ($system !== '') {
                    $system_rows[$system] = isset($system_rows[$system]) ? $system_rows[$system] + 1 : 1;
                }
            }

            foreach ((array) ($item['review_reasons'] ?? array()) as $reason) {
                $reason = sanitize_text_field($reason);
                if ($reason !== '') {
                    $reason_rows[$reason] = isset($reason_rows[$reason]) ? $reason_rows[$reason] + 1 : 1;
                }
            }

            foreach ((array) ($item['danger_reasons'] ?? array()) as $reason) {
                $reason = sanitize_text_field($reason);
                if ($reason !== '') {
                    $reason_rows[$reason] = isset($reason_rows[$reason]) ? $reason_rows[$reason] + 1 : 1;
                }
            }

            $relation_map = isset($item['relation_map_v2']) && is_array($item['relation_map_v2']) ? $item['relation_map_v2'] : array();
            if (!empty($relation_map['has_relation_map'])) {
                $chain_rows[] = array(
                    'title' => $title,
                    'depth' => absint($relation_map['chain_depth'] ?? 0),
                    'break_probability' => absint($relation_map['break_probability'] ?? 0),
                    'summary' => sanitize_text_field($relation_map['summary'] ?? ''),
                    'systems' => array_values(array_map('sanitize_text_field', (array) ($relation_map['affected_systems'] ?? array()))),
                );
            }
        }

        usort($risk_rows, function ($a, $b) {
            return ($b['score'] <=> $a['score']) ?: ($b['break_probability'] <=> $a['break_probability']);
        });

        arsort($system_rows);
        arsort($reason_rows);

        return array(
            'headline' => $this->headline($summary),
            'cleanup_gate_label' => $this->gate_label($summary),
            'risk_rows' => array_slice($risk_rows, 0, 8),
            'affected_system_rows' => $this->assoc_to_rows($system_rows, 'system'),
            'reason_rows' => array_slice($this->assoc_to_rows($reason_rows, 'reason'), 0, 8),
            'relation_chain_rows' => array_slice($chain_rows, 0, 6),
        );
    }

    private function headline(array $summary) {
        if (($summary['status'] ?? '') === 'blocked') {
            return __('Cleanup is blocked because Verify found dangerous items.', 'arn-smart-cleanup-and-recovery');
        }

        if (!empty($summary['manual_approval_required'])) {
            return __('Manual review is required before cleanup can continue.', 'arn-smart-cleanup-and-recovery');
        }

        if (!empty($summary['cleanup_allowed'])) {
            return __('Verify approved safe cleanup candidates.', 'arn-smart-cleanup-and-recovery');
        }

        return __('Verify completed, but no cleanup candidate was explicitly approved.', 'arn-smart-cleanup-and-recovery');
    }

    private function gate_label(array $summary) {
        if (($summary['status'] ?? '') === 'blocked') {
            return 'blocked';
        }

        if (!empty($summary['manual_approval_required'])) {
            return 'manual_review_required';
        }

        if (!empty($summary['cleanup_allowed'])) {
            return 'cleanup_allowed';
        }

        return 'not_ready';
    }

    private function assoc_to_rows(array $data, $label_key) {
        $rows = array();
        foreach ($data as $label => $count) {
            $rows[] = array(
                $label_key => sanitize_text_field($label),
                'count' => absint($count),
            );
        }
        return $rows;
    }
}
