<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Consequence_Engine {

    public function compose(array $item, array $verify, array $dependency, array $registry, array $registry_impact, array $base_consequences = array()) {
        $consequences = $this->normalize_base_consequences($base_consequences);

        $consequences = array_merge(
            $consequences,
            $this->builder_consequences($item, $dependency, $registry_impact),
            $this->seo_consequences($item, $registry_impact),
            $this->custom_field_consequences($item, $registry_impact),
            $this->woocommerce_consequences($item, $dependency, $registry_impact),
            $this->arn_consequences($item, $registry_impact),
            $this->shortcode_consequences($item, $dependency, $registry_impact),
            $this->chain_consequences($registry_impact),
            $this->risk_explanation_consequences($verify, $dependency, $registry, $registry_impact)
        );

        $consequences = $this->dedupe_consequences($consequences);
        $affected_systems = $this->affected_systems($consequences, $registry_impact);
        $review_reasons = $this->review_reasons($verify, $dependency, $registry, $registry_impact, $affected_systems);
        $danger_reasons = $this->danger_reasons($verify, $registry, $registry_impact);

        return array(
            'engine' => 'consequence_engine',
            'consequences' => $consequences,
            'affected_systems' => $affected_systems,
            'review_reasons' => $review_reasons,
            'danger_reasons' => $danger_reasons,
            'why_needs_review' => implode(' ', array_slice($review_reasons, 0, 3)),
            'why_dangerous' => implode(' ', array_slice($danger_reasons, 0, 3)),
            'chain_summary' => $this->chain_summary($registry_impact),
            'message_summary' => $this->message_summary($verify, $affected_systems, $review_reasons, $danger_reasons),
        );
    }

    private function normalize_base_consequences(array $base_consequences) {
        $items = array();
        foreach ($base_consequences as $consequence) {
            if (!is_array($consequence)) {
                continue;
            }
            $items[] = ARNSMTCLARC_Verify_Consequence::make(
                $consequence['system'] ?? __('Verify', 'arn-smart-cleanup-and-recovery'),
                $consequence['message'] ?? '',
                $consequence['severity'] ?? 'medium',
                $consequence['relation_type'] ?? '',
                isset($consequence['context']) && is_array($consequence['context']) ? $consequence['context'] : array()
            );
        }
        return $items;
    }

    private function builder_consequences(array $item, array $dependency, array $registry_impact) {
        $items = array();
        $relation_types = $this->relation_types($registry_impact);
        $protection = $this->protection($registry_impact);
        $categories = isset($protection['categories']) && is_array($protection['categories']) ? $protection['categories'] : array();

        if (!empty($categories['builder']) || $this->has_any($relation_types, array('builder', 'elementor', 'divi', 'wpbakery', 'block_editor'))) {
            $items[] = ARNSMTCLARC_Verify_Consequence::make(
                __('Builder structure', 'arn-smart-cleanup-and-recovery'),
                __('Removing this item may affect builder layout structure, reusable sections, or frontend rendering.', 'arn-smart-cleanup-and-recovery'),
                'high',
                'builder'
            );
        }

        if ($this->has_any($relation_types, array('elementor'))) {
            $items[] = ARNSMTCLARC_Verify_Consequence::make(
                'Elementor',
                __('Removing this item may affect Elementor layout data or widget relations.', 'arn-smart-cleanup-and-recovery'),
                'high',
                'elementor'
            );
        }
        if ($this->has_any($relation_types, array('divi'))) {
            $items[] = ARNSMTCLARC_Verify_Consequence::make('Divi', __('Removing this item may affect Divi shortcode/layout data.', 'arn-smart-cleanup-and-recovery'), 'high', 'divi');
        }
        if ($this->has_any($relation_types, array('wpbakery'))) {
            $items[] = ARNSMTCLARC_Verify_Consequence::make('WPBakery', __('Removing this item may affect WPBakery shortcode/layout data.', 'arn-smart-cleanup-and-recovery'), 'high', 'wpbakery');
        }
        if ($this->has_any($relation_types, array('block_editor'))) {
            $items[] = ARNSMTCLARC_Verify_Consequence::make(__('Block Editor', 'arn-smart-cleanup-and-recovery'), __('Removing this item may affect Gutenberg block structure.', 'arn-smart-cleanup-and-recovery'), 'medium', 'block_editor');
        }

        return $items;
    }

    private function seo_consequences(array $item, array $registry_impact) {
        $items = array();
        $relation_types = $this->relation_types($registry_impact);
        $protection = $this->protection($registry_impact);
        $categories = isset($protection['categories']) && is_array($protection['categories']) ? $protection['categories'] : array();

        if (!empty($categories['seo']) || $this->has_any($relation_types, array('seo', 'yoast', 'rankmath', 'schema', 'canonical', 'open_graph'))) {
            $items[] = ARNSMTCLARC_Verify_Consequence::make(
                __('SEO metadata', 'arn-smart-cleanup-and-recovery'),
                __('Removing this item may affect SEO schema, canonical URLs, Open Graph data, or search appearance metadata.', 'arn-smart-cleanup-and-recovery'),
                'high',
                'seo'
            );
        }

        return $items;
    }

    private function custom_field_consequences(array $item, array $registry_impact) {
        $items = array();
        $relation_types = $this->relation_types($registry_impact);
        $protection = $this->protection($registry_impact);
        $categories = isset($protection['categories']) && is_array($protection['categories']) ? $protection['categories'] : array();

        if (!empty($categories['custom_fields']) || $this->has_any($relation_types, array('custom_field', 'acf', 'pods', 'metabox'))) {
            $items[] = ARNSMTCLARC_Verify_Consequence::make(
                __('Custom fields', 'arn-smart-cleanup-and-recovery'),
                __('Removing this item may affect custom field definitions, field values, or template bindings.', 'arn-smart-cleanup-and-recovery'),
                'high',
                'custom_field'
            );
        }

        return $items;
    }

    private function woocommerce_consequences(array $item, array $dependency, array $registry_impact) {
        $items = array();
        $relation_types = $this->relation_types($registry_impact);
        if ($this->has_any($relation_types, array('woocommerce', 'product', 'variation', 'order', 'coupon'))) {
            $items[] = ARNSMTCLARC_Verify_Consequence::make(
                'WooCommerce',
                __('Removing this item may affect WooCommerce product relations, variation integrity, lookup data, or store runtime records.', 'arn-smart-cleanup-and-recovery'),
                'critical',
                'woocommerce'
            );
        }
        return $items;
    }

    private function arn_consequences(array $item, array $registry_impact) {
        $items = array();
        $relation_types = $this->relation_types($registry_impact);
        $arn_policy = isset($registry_impact['arn_cleanup_policy']) && is_array($registry_impact['arn_cleanup_policy']) ? $registry_impact['arn_cleanup_policy'] : array();
        $has_arn = !empty($registry_impact['arn_impact']['has_arn_impact']) || !empty($arn_policy['matched']) || $this->has_any($relation_types, array('arn', 'webpix', 'linkix', 'clonex'));

        if (!$has_arn) {
            return $items;
        }

        $items[] = ARNSMTCLARC_Verify_Consequence::make(
            __('ARN ecosystem', 'arn-smart-cleanup-and-recovery'),
            __('Removing this item may affect ARN-managed generated files, mappings, runtime cache, or product-specific relations.', 'arn-smart-cleanup-and-recovery'),
            'high',
            'arn'
        );

        if ($this->has_any($relation_types, array('webpix')) || $this->has_system($registry_impact, 'webpix')) {
            $items[] = ARNSMTCLARC_Verify_Consequence::make('WebPix', __('Removing this item may affect WebPix generated image variants or conversion maps.', 'arn-smart-cleanup-and-recovery'), 'high', 'webpix');
        }
        if ($this->has_any($relation_types, array('linkix')) || $this->has_system($registry_impact, 'linkix')) {
            $items[] = ARNSMTCLARC_Verify_Consequence::make('Linkix', __('Removing this item may affect Linkix QR mappings, redirect assets, or analytics bindings.', 'arn-smart-cleanup-and-recovery'), 'high', 'linkix');
        }
        if ($this->has_any($relation_types, array('clonex')) || $this->has_system($registry_impact, 'clonex')) {
            $items[] = ARNSMTCLARC_Verify_Consequence::make('Clonex', __('Removing this item may affect Clonex generated content relations or variation structures.', 'arn-smart-cleanup-and-recovery'), 'high', 'clonex');
        }

        return $items;
    }

    private function shortcode_consequences(array $item, array $dependency, array $registry_impact) {
        $relation_types = $this->relation_types($registry_impact);
        if (!$this->has_any($relation_types, array('shortcode'))) {
            return array();
        }

        return array(
            ARNSMTCLARC_Verify_Consequence::make(
                __('Shortcode chain', 'arn-smart-cleanup-and-recovery'),
                __('Removing this item may leave dead shortcode output or break content generated by an inactive plugin.', 'arn-smart-cleanup-and-recovery'),
                'medium',
                'shortcode'
            ),
        );
    }

    private function chain_consequences(array $registry_impact) {
        $items = array();
        $relation_map = $this->relation_map($registry_impact);
        $chains = isset($relation_map['chains']) && is_array($relation_map['chains']) ? $relation_map['chains'] : array();
        foreach (array_slice($chains, 0, 4) as $chain) {
            $label = is_array($chain) ? implode(' → ', array_map('sanitize_text_field', $chain)) : sanitize_text_field((string) $chain);
            if ($label === '') {
                continue;
            }
            $items[] = ARNSMTCLARC_Verify_Consequence::make(
                __('Dependency chain', 'arn-smart-cleanup-and-recovery'),
                sprintf(__('Relation chain detected: %s.', 'arn-smart-cleanup-and-recovery'), $label),
                'high',
                'dependency_chain',
                array('chain' => $label)
            );
        }
        return $items;
    }

    private function risk_explanation_consequences(array $verify, array $dependency, array $registry, array $registry_impact) {
        $items = array();
        $risk = sanitize_key($verify['risk'] ?? 'needs_review');
        $break_probability = absint($verify['break_probability'] ?? 0);
        $score = absint($verify['score'] ?? 0);

        if ($risk === 'dangerous' || $risk === 'protected') {
            $items[] = ARNSMTCLARC_Verify_Consequence::make(
                __('Cleanup gate', 'arn-smart-cleanup-and-recovery'),
                __('Cleanup is blocked because protected or high-risk relations were detected.', 'arn-smart-cleanup-and-recovery'),
                'critical',
                'cleanup_gate',
                array('score' => $score, 'break_probability' => $break_probability)
            );
        } elseif ($risk === 'needs_review') {
            $items[] = ARNSMTCLARC_Verify_Consequence::make(
                __('Manual review', 'arn-smart-cleanup-and-recovery'),
                __('Manual review is required because this item has dependency, ownership, protection, or confidence signals.', 'arn-smart-cleanup-and-recovery'),
                'medium',
                'manual_review',
                array('score' => $score, 'break_probability' => $break_probability)
            );
        }

        return $items;
    }

    private function review_reasons(array $verify, array $dependency, array $registry, array $registry_impact, array $affected_systems) {
        $reasons = array();
        $risk = sanitize_key($verify['risk'] ?? 'needs_review');
        if (in_array($risk, array('needs_review', 'dangerous', 'protected'), true)) {
            $reasons[] = __('Verify did not classify this item as safe.', 'arn-smart-cleanup-and-recovery');
        }
        if (absint($dependency['dependency_count'] ?? 0) > 0) {
            $reasons[] = __('Dependency signals are attached to this item.', 'arn-smart-cleanup-and-recovery');
        }
        if (!empty($registry['registry_protected'])) {
            $reasons[] = __('Registry marks this item as protected.', 'arn-smart-cleanup-and-recovery');
        }
        if (!empty($registry_impact['relation_map_v2']['has_relation_map'])) {
            $reasons[] = __('Relation map detected connected data.', 'arn-smart-cleanup-and-recovery');
        }
        if (!empty($registry_impact['protection_execution']['has_protection_signal'])) {
            $reasons[] = __('Builder, SEO, or custom field protection signal exists.', 'arn-smart-cleanup-and-recovery');
        }
        if (!empty($registry_impact['arn_cleanup_policy']['matched'])) {
            $reasons[] = __('ARN cleanup policy matched this item.', 'arn-smart-cleanup-and-recovery');
        }
        if (!empty($affected_systems)) {
            $reasons[] = sprintf(__('Affected systems: %s.', 'arn-smart-cleanup-and-recovery'), implode(', ', array_slice($affected_systems, 0, 6)));
        }
        return array_values(array_unique($reasons));
    }

    private function danger_reasons(array $verify, array $registry, array $registry_impact) {
        $reasons = array();
        $risk = sanitize_key($verify['risk'] ?? 'needs_review');
        if ($risk === 'dangerous' || $risk === 'protected') {
            $reasons[] = __('Risk score reached the cleanup block threshold.', 'arn-smart-cleanup-and-recovery');
        }
        if (!empty($registry['registry_protected'])) {
            $reasons[] = __('Protected registry-managed data cannot be deleted automatically.', 'arn-smart-cleanup-and-recovery');
        }
        if (!empty($registry_impact['relation_map_v2']['has_blocking_relation'])) {
            $reasons[] = __('Blocking relation detected in dependency graph.', 'arn-smart-cleanup-and-recovery');
        }
        if (!empty($registry_impact['arn_cleanup_policy']['risk']) && sanitize_key($registry_impact['arn_cleanup_policy']['risk']) === 'dangerous') {
            $reasons[] = __('ARN policy classifies this cleanup target as dangerous.', 'arn-smart-cleanup-and-recovery');
        }
        return array_values(array_unique($reasons));
    }

    private function affected_systems(array $consequences, array $registry_impact) {
        $systems = array();
        foreach ($consequences as $consequence) {
            $system = sanitize_text_field($consequence['system'] ?? '');
            if ($system !== '') {
                $systems[$system] = true;
            }
        }
        foreach ((array) ($registry_impact['affected_arn_systems'] ?? array()) as $system) {
            $system = sanitize_text_field($system);
            if ($system !== '') {
                $systems[$system] = true;
            }
        }
        foreach ((array) ($this->relation_map($registry_impact)['affected_systems'] ?? array()) as $system) {
            $system = sanitize_text_field($system);
            if ($system !== '') {
                $systems[$system] = true;
            }
        }
        return array_values(array_keys($systems));
    }

    private function message_summary(array $verify, array $affected_systems, array $review_reasons, array $danger_reasons) {
        $risk = sanitize_key($verify['risk'] ?? 'needs_review');
        if ($risk === 'safe') {
            return __('No blocking consequence was detected for this item.', 'arn-smart-cleanup-and-recovery');
        }
        if ($risk === 'dangerous' || $risk === 'protected') {
            return !empty($danger_reasons) ? $danger_reasons[0] : __('Cleanup is blocked by consequence analysis.', 'arn-smart-cleanup-and-recovery');
        }
        if (!empty($affected_systems)) {
            return sprintf(__('Manual review required because removal may affect: %s.', 'arn-smart-cleanup-and-recovery'), implode(', ', array_slice($affected_systems, 0, 5)));
        }
        return !empty($review_reasons) ? $review_reasons[0] : __('Manual review required by consequence analysis.', 'arn-smart-cleanup-and-recovery');
    }

    private function chain_summary(array $registry_impact) {
        $chains = (array) ($this->relation_map($registry_impact)['chains'] ?? array());
        if (empty($chains)) {
            return '';
        }
        $first = reset($chains);
        if (is_array($first)) {
            return implode(' → ', array_map('sanitize_text_field', $first));
        }
        return sanitize_text_field((string) $first);
    }

    private function protection(array $registry_impact) {
        return isset($registry_impact['protection_execution']) && is_array($registry_impact['protection_execution']) ? $registry_impact['protection_execution'] : array();
    }

    private function relation_map(array $registry_impact) {
        return isset($registry_impact['relation_map_v2']) && is_array($registry_impact['relation_map_v2']) ? $registry_impact['relation_map_v2'] : array();
    }

    private function relation_types(array $registry_impact) {
        return array_map('sanitize_key', (array) ($this->relation_map($registry_impact)['relation_types'] ?? array()));
    }

    private function has_any(array $haystack, array $needles) {
        foreach ($needles as $needle) {
            if (in_array(sanitize_key($needle), $haystack, true)) {
                return true;
            }
        }
        return false;
    }

    private function has_system(array $registry_impact, $needle) {
        $needle = sanitize_key($needle);
        $systems = array_merge(
            array_map('sanitize_key', (array) ($registry_impact['affected_arn_systems'] ?? array())),
            array_map('sanitize_key', (array) ($this->relation_map($registry_impact)['affected_systems'] ?? array()))
        );
        return in_array($needle, $systems, true);
    }

    private function dedupe_consequences(array $consequences) {
        $seen = array();
        $clean = array();
        foreach ($consequences as $consequence) {
            if (!is_array($consequence)) {
                continue;
            }
            $message = sanitize_text_field($consequence['message'] ?? '');
            if ($message === '') {
                continue;
            }
            $key = md5(sanitize_text_field($consequence['system'] ?? '') . '|' . $message . '|' . sanitize_key($consequence['relation_type'] ?? ''));
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $clean[] = $consequence;
        }
        return array_slice($clean, 0, 20);
    }
}
