<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Protection_Execution_Analyzer {

    public function analyze(array $item, array $registry = array(), array $dependency = array()) {
        $signals = array();
        $categories = array(
            'builder' => array(),
            'seo' => array(),
            'custom_fields' => array(),
            'arn_tables' => array(),
        );

        $this->collect_registry_signals($signals, $categories, $registry);
        $this->collect_item_signals($signals, $categories, $item);
        $this->collect_dependency_signals($signals, $categories, $dependency);

        $messages = $this->build_messages($categories);
        $risk = !empty($signals) ? 'needs_review' : 'unknown';

        return array(
            'has_protection_signal' => !empty($signals),
            'risk' => $risk,
            'signals' => array_values($signals),
            'categories' => array(
                'builder' => array_values(array_unique($categories['builder'])),
                'seo' => array_values(array_unique($categories['seo'])),
                'custom_fields' => array_values(array_unique($categories['custom_fields'])),
                'arn_tables' => array_values(array_unique($categories['arn_tables'])),
            ),
            'messages' => $messages,
            'summary' => $this->summary($messages, $categories),
        );
    }

    private function collect_registry_signals(array &$signals, array &$categories, array $registry) {
        $matches = isset($registry['registry_matches']) && is_array($registry['registry_matches']) ? $registry['registry_matches'] : array();

        foreach ($matches as $match) {
            $adapter = sanitize_key($match['adapter'] ?? '');
            $map = sanitize_key($match['map'] ?? '');
            $pattern = strtolower((string) ($match['pattern'] ?? ''));

            if (in_array($adapter, array('elementor', 'divi', 'wpbakery'), true)) {
                $categories['builder'][] = $this->adapter_label($adapter);
                $signals[] = $this->signal('builder', $adapter, $map, $pattern);
            }

            if (in_array($adapter, array('yoast', 'rankmath'), true) || strpos($pattern, 'schema') !== false || strpos($pattern, 'canonical') !== false || strpos($pattern, 'opengraph') !== false || strpos($pattern, 'twitter') !== false) {
                $categories['seo'][] = $this->adapter_label($adapter ?: 'seo');
                $signals[] = $this->signal('seo', $adapter ?: 'seo', $map, $pattern);
            }

            if (in_array($adapter, array('acf', 'pods', 'metabox'), true) || strpos($pattern, 'field_') !== false || strpos($pattern, 'rwmb') !== false || strpos($pattern, 'pods') !== false) {
                $categories['custom_fields'][] = $this->adapter_label($adapter ?: 'custom_fields');
                $signals[] = $this->signal('custom_fields', $adapter ?: 'custom_fields', $map, $pattern);
            }

            if ($adapter === 'arn_ecosystem' && (strpos($map, 'table') !== false || strpos($pattern, 'arn') !== false)) {
                $categories['arn_tables'][] = 'ARN managed table';
                $signals[] = $this->signal('arn_tables', 'arn_ecosystem', $map, $pattern);
            }
        }
    }

    private function collect_item_signals(array &$signals, array &$categories, array $item) {
        $pool = strtolower(implode(' ', array_filter(array(
            (string) ($item['item_type'] ?? ''),
            (string) ($item['title'] ?? ''),
            (string) ($item['meta_key'] ?? ''),
            (string) ($item['option_name'] ?? ''),
            (string) ($item['item_key'] ?? ''),
            (string) ($item['table'] ?? ''),
            (string) ($item['table_name'] ?? ''),
            (string) ($item['path'] ?? ''),
            (string) ($item['file'] ?? ''),
        ))));

        $this->match_group($signals, $categories, 'builder', array(
            'Elementor' => array('_elementor_', 'elementor', 'e_submissions', 'e_events'),
            'Divi' => array('_et_', 'et_pb_', 'divi', 'et_builder'),
            'Gutenberg' => array('<!-- wp:', 'wp_block', 'block_editor', '_wp_pattern', '_wp_block'),
            'WPBakery' => array('_wpb_', 'wpb_', 'vc_', 'js_composer', 'visual_composer'),
        ), $pool);

        $this->match_group($signals, $categories, 'seo', array(
            'Yoast SEO' => array('_yoast_wpseo_', 'wpseo'),
            'Rank Math' => array('rank_math_'),
            'Schema' => array('schema', 'json_ld', 'json-ld'),
            'Canonical' => array('canonical'),
            'Open Graph / Social Meta' => array('opengraph', '_og_', 'og:', 'twitter_', 'twitter:'),
        ), $pool);

        $this->match_group($signals, $categories, 'custom_fields', array(
            'ACF' => array('acf', 'field_', '_field_', 'acf-field', 'acf-field-group'),
            'Pods' => array('pods_', '_pods_', 'pod_', 'wp_pods'),
            'MetaBox' => array('rwmb_', '_rwmb_', 'meta_box', 'metabox'),
            'Custom Field Relation' => array('relationship', 'repeater', 'flexible_content', 'clone_field'),
        ), $pool);

        $table = (string) ($item['table'] ?? $item['table_name'] ?? '');
        if ($table !== '') {
            $match = ARNSMTCLARC_ARN_Registry::table_match($table);
            if (!empty($match['matched'])) {
                $categories['arn_tables'][] = sanitize_text_field($match['label'] ?? 'ARN managed table');
                $signals[] = $this->signal('arn_tables', sanitize_key($match['product'] ?? 'arn'), 'table_awareness', $table);
            }
        }
    }

    private function match_group(array &$signals, array &$categories, $category, array $groups, $pool) {
        foreach ($groups as $label => $patterns) {
            foreach ($patterns as $pattern) {
                if (strpos($pool, strtolower($pattern)) !== false) {
                    $categories[$category][] = $label;
                    $signals[] = $this->signal($category, sanitize_key($label), 'pattern', $pattern);
                    break;
                }
            }
        }
    }

    private function collect_dependency_signals(array &$signals, array &$categories, array $dependency) {
        if (empty($dependency['warnings']) || !is_array($dependency['warnings'])) {
            return;
        }

        foreach ($dependency['warnings'] as $warning) {
            $value = strtolower((string) $warning);

            if (strpos($value, 'builder') !== false || strpos($value, 'layout') !== false) {
                $categories['builder'][] = 'Builder relation';
                $signals[] = $this->signal('builder', 'dependency', 'dependency_warning', $warning);
            }

            if (strpos($value, 'seo') !== false || strpos($value, 'schema') !== false || strpos($value, 'canonical') !== false) {
                $categories['seo'][] = 'SEO relation';
                $signals[] = $this->signal('seo', 'dependency', 'dependency_warning', $warning);
            }

            if (strpos($value, 'field') !== false || strpos($value, 'meta') !== false) {
                $categories['custom_fields'][] = 'Custom field relation';
                $signals[] = $this->signal('custom_fields', 'dependency', 'dependency_warning', $warning);
            }
        }
    }

    private function build_messages(array $categories) {
        $messages = array();

        if (!empty($categories['builder'])) {
            $messages[] = sprintf(__('This item contains builder relations: %s.', 'arn-smart-cleanup-and-recovery'), implode(', ', array_values(array_unique($categories['builder']))));
        }

        if (!empty($categories['seo'])) {
            $messages[] = sprintf(__('This item contains SEO protection signals: %s.', 'arn-smart-cleanup-and-recovery'), implode(', ', array_values(array_unique($categories['seo']))));
        }

        if (!empty($categories['custom_fields'])) {
            $messages[] = sprintf(__('This item contains custom field protection signals: %s.', 'arn-smart-cleanup-and-recovery'), implode(', ', array_values(array_unique($categories['custom_fields']))));
        }

        if (!empty($categories['arn_tables'])) {
            $messages[] = sprintf(__('This item is connected to ARN-managed tables: %s.', 'arn-smart-cleanup-and-recovery'), implode(', ', array_values(array_unique($categories['arn_tables']))));
        }

        return array_values(array_unique($messages));
    }

    private function summary(array $messages, array $categories) {
        if (empty($messages)) {
            return __('No SEO, builder or custom field protection signal detected.', 'arn-smart-cleanup-and-recovery');
        }

        $labels = array();
        if (!empty($categories['builder'])) { $labels[] = __('builder relation', 'arn-smart-cleanup-and-recovery'); }
        if (!empty($categories['seo'])) { $labels[] = __('SEO relation', 'arn-smart-cleanup-and-recovery'); }
        if (!empty($categories['custom_fields'])) { $labels[] = __('custom field relation', 'arn-smart-cleanup-and-recovery'); }
        if (!empty($categories['arn_tables'])) { $labels[] = __('ARN table awareness', 'arn-smart-cleanup-and-recovery'); }

        return sprintf(__('Protection execution detected %s. Manual review is required before cleanup.', 'arn-smart-cleanup-and-recovery'), implode(', ', $labels));
    }

    private function signal($category, $adapter, $map, $pattern) {
        return array(
            'category' => sanitize_key($category),
            'adapter' => sanitize_key($adapter),
            'map' => sanitize_key($map),
            'pattern' => sanitize_text_field((string) $pattern),
        );
    }

    private function adapter_label($adapter) {
        $labels = array(
            'elementor' => 'Elementor',
            'divi' => 'Divi',
            'wpbakery' => 'WPBakery',
            'yoast' => 'Yoast SEO',
            'rankmath' => 'Rank Math',
            'acf' => 'ACF',
            'pods' => 'Pods',
            'metabox' => 'MetaBox',
            'seo' => 'SEO metadata',
            'custom_fields' => 'Custom Fields',
        );

        return $labels[$adapter] ?? sanitize_text_field($adapter);
    }
}
