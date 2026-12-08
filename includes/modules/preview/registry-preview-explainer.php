<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Registry_Preview_Explainer {

    public function decorate(array $item) {
        $evaluation = ARNSMTCLARC_Registry_Lookup::evaluate_item($item);

        $badges = $this->build_badges($evaluation);
        $explanations = $this->build_explanations($evaluation);
        $arn_policy = (new ARNSMTCLARC_ARN_Cleanup_Policy())->evaluate($item, $evaluation);

        if (!empty($arn_policy['matched'])) {
            foreach ((array) ($arn_policy['messages'] ?? array()) as $message) {
                $explanations[] = sanitize_text_field($message);
            }
            foreach ((array) ($arn_policy['systems'] ?? array()) as $system) {
                $badges[] = array(
                    'adapter' => sanitize_key($system),
                    'label' => 'ARN',
                    'map' => 'arn_cleanup_policy',
                    'risk' => sanitize_key($arn_policy['risk'] ?? 'needs_review'),
                    'text' => sprintf(__('ARN policy: %s', 'arn-smart-cleanup-and-recovery'), sanitize_key($arn_policy['status'] ?? 'review')),
                );
            }
        }

        $badges = $this->unique_badges($badges);
        $explanations = array_values(array_unique(array_filter($explanations)));
        $primary = $this->primary_explanation($evaluation, $explanations);

        $item['registry_preview'] = array(
            'matched' => !empty($evaluation['matched']),
            'risk' => sanitize_key($evaluation['risk'] ?? 'unknown'),
            'can_delete' => !empty($evaluation['can_delete']),
            'is_protected' => !empty($evaluation['is_protected']),
            'badges' => $badges,
            'explanations' => $explanations,
            'primary_explanation' => $primary,
            'matches' => isset($evaluation['matches']) && is_array($evaluation['matches']) ? $this->sanitize_matches($evaluation['matches']) : array(),
            'arn_cleanup_policy' => $arn_policy,
        );

        $item['registry_badges'] = $badges;
        $item['registry_explanation'] = $primary;

        if (!empty($arn_policy['matched']) && empty($arn_policy['allowed'])) {
            $item['safety_classification'] = ($arn_policy['status'] === 'protected') ? 'protected' : 'needs_review';
            $item['can_cleanup_later'] = false;
            $item['safety_reason'] = sanitize_text_field($arn_policy['reason'] ?? $primary);
        } elseif (!empty($evaluation['is_protected'])) {
            $item['safety_classification'] = 'protected';
            $item['can_cleanup_later'] = false;
            $item['safety_reason'] = $primary;
        } elseif (($evaluation['risk'] ?? '') === 'needs_review') {
            $item['safety_classification'] = 'needs_review';
            $item['can_cleanup_later'] = false;
            $item['safety_reason'] = $primary;
        } elseif (!empty($evaluation['can_delete']) && empty($item['safety_reason'])) {
            $item['safety_reason'] = $primary;
        }

        return $item;
    }

    public function summarize(array $items) {
        $summary = array(
            'matched' => 0,
            'protected' => 0,
            'needs_review' => 0,
            'safe' => 0,
            'unknown' => 0,
            'adapters' => array(),
        );

        foreach ($items as $item) {
            $registry = isset($item['registry_preview']) && is_array($item['registry_preview']) ? $item['registry_preview'] : array();
            $risk = sanitize_key($registry['risk'] ?? 'unknown');

            if (!empty($registry['matched'])) {
                $summary['matched']++;
            }

            if (isset($summary[$risk])) {
                $summary[$risk]++;
            } else {
                $summary['unknown']++;
            }

            $matches = isset($registry['matches']) && is_array($registry['matches']) ? $registry['matches'] : array();
            foreach ($matches as $match) {
                $adapter = sanitize_key($match['adapter'] ?? 'unknown');
                if (!isset($summary['adapters'][$adapter])) {
                    $summary['adapters'][$adapter] = array(
                        'adapter' => $adapter,
                        'label' => sanitize_text_field($match['label'] ?? $adapter),
                        'count' => 0,
                    );
                }
                $summary['adapters'][$adapter]['count']++;
            }
        }

        $summary['adapters'] = array_values($summary['adapters']);
        return $summary;
    }

    private function build_badges(array $evaluation) {
        $badges = array();
        $matches = isset($evaluation['matches']) && is_array($evaluation['matches']) ? $evaluation['matches'] : array();

        foreach ($matches as $match) {
            $map = sanitize_key($match['map'] ?? '');
            $label = sanitize_text_field($match['label'] ?? __('Registry', 'arn-smart-cleanup-and-recovery'));
            $text = $this->badge_text($map, $label);

            if ($text === '') {
                continue;
            }

            $badges[] = array(
                'adapter' => sanitize_key($match['adapter'] ?? ''),
                'label' => $label,
                'map' => $map,
                'risk' => sanitize_key($match['risk'] ?? 'unknown'),
                'text' => $text,
            );
        }

        return $this->unique_badges($badges);
    }

    private function build_explanations(array $evaluation) {
        $explanations = array();
        $matches = isset($evaluation['matches']) && is_array($evaluation['matches']) ? $evaluation['matches'] : array();

        foreach ($matches as $match) {
            if (!empty($match['message'])) {
                $explanations[] = sanitize_text_field($match['message']);
                continue;
            }

            $map = sanitize_key($match['map'] ?? '');
            $label = sanitize_text_field($match['label'] ?? __('Registry adapter', 'arn-smart-cleanup-and-recovery'));

            if (strpos($map, 'protected') === 0) {
                $explanations[] = sprintf(__('%s protects this item. Cleanup is blocked until a manual review path exists.', 'arn-smart-cleanup-and-recovery'), $label);
            } elseif ($map === 'generated_file') {
                $explanations[] = sprintf(__('%s generated this asset. Preview marks it as review-only.', 'arn-smart-cleanup-and-recovery'), $label);
            } elseif ($map === 'cache_pattern' || $map === 'safe_option' || $map === 'safe_cleanup') {
                $explanations[] = sprintf(__('%s marks this item as cleanup-safe through the registry.', 'arn-smart-cleanup-and-recovery'), $label);
            }
        }

        return array_values(array_unique(array_filter($explanations)));
    }

    private function primary_explanation(array $evaluation, array $explanations) {
        if (!empty($explanations[0])) {
            return $explanations[0];
        }

        if (empty($evaluation['matched'])) {
            return __('No registry adapter matched this item. Unknown data remains review-first.', 'arn-smart-cleanup-and-recovery');
        }

        if (!empty($evaluation['is_protected'])) {
            return __('Registry protected this item.', 'arn-smart-cleanup-and-recovery');
        }

        if (!empty($evaluation['can_delete'])) {
            return __('Registry marks this item as safe cleanup data.', 'arn-smart-cleanup-and-recovery');
        }

        return __('Registry matched this item and requires review before cleanup.', 'arn-smart-cleanup-and-recovery');
    }

    private function badge_text($map, $label) {
        if ($map === 'generated_file') {
            return sprintf(__('Generated by %s', 'arn-smart-cleanup-and-recovery'), $label);
        }

        if (strpos($map, 'protected') === 0) {
            return sprintf(__('Protected by %s', 'arn-smart-cleanup-and-recovery'), $label);
        }

        if ($map === 'cache_pattern' || $map === 'safe_option' || $map === 'safe_cleanup') {
            return sprintf(__('Cleanup-safe by %s', 'arn-smart-cleanup-and-recovery'), $label);
        }

        return '';
    }

    private function unique_badges(array $badges) {
        $seen = array();
        $unique = array();

        foreach ($badges as $badge) {
            $key = sanitize_key(($badge['adapter'] ?? '') . '_' . ($badge['map'] ?? '') . '_' . ($badge['text'] ?? ''));
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $unique[] = $badge;
        }

        return $unique;
    }

    private function sanitize_matches(array $matches) {
        $clean = array();

        foreach ($matches as $match) {
            $clean[] = array(
                'adapter' => sanitize_key($match['adapter'] ?? ''),
                'label' => sanitize_text_field($match['label'] ?? ''),
                'map' => sanitize_key($match['map'] ?? ''),
                'pattern' => sanitize_text_field($match['pattern'] ?? ''),
                'risk' => sanitize_key($match['risk'] ?? 'unknown'),
                'cleanup_allowed' => !empty($match['cleanup_allowed']),
                'message' => sanitize_text_field($match['message'] ?? ''),
            );
        }

        return $clean;
    }
}
