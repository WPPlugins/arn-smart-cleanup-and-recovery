<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Converts the relation graph derived by ARNSMTCLARC_Dependency_Analyzer into a
 * Verify-ready dependency map.
 * Does not delete data and does not decide the final cleanup action itself;
 * gives Verify normalized relation signals, consequence hints, and risk
 * multipliers.
 */
class ARNSMTCLARC_Relation_Map_Engine {

    /**
     * Analyze a preview/residue item and return a normalized relation map.
     *
     * @param array<string,mixed> $item Preview item.
     * @param array<string,mixed> $dependency Dependency analysis.
     * @return array<string,mixed>
     */
    public function analyze(array $item, array $dependency = array()) {
        $payload = isset($item['payload']) && is_array($item['payload']) ? $item['payload'] : array();
        $graph = isset($payload['relation_graph']) && is_array($payload['relation_graph']) ? $payload['relation_graph'] : array();

        if (empty($graph) && isset($dependency['relation_graph']) && is_array($dependency['relation_graph'])) {
            $graph = $dependency['relation_graph'];
        }

        $relation_types = $this->sanitize_list($graph['relation_types'] ?? array());
        $nodes = $this->sanitize_nodes($graph['nodes'] ?? array());
        $edges = $this->sanitize_edges($graph['edges'] ?? array());
        $chains = $this->sanitize_chains($graph['chains'] ?? array());
        $warnings = $this->sanitize_list($graph['warnings'] ?? array(), 'text');

        $relation_count = absint($graph['relation_count'] ?? 0);
        if ($relation_count <= 0) {
            $relation_count = max(0, count($nodes) - 1) + count($edges) + count($chains);
        }

        $systems = $this->systems_from_relation_types($relation_types, $item, $payload);
        $risk_multiplier = $this->calculate_multiplier($relation_types, $relation_count, $warnings, $chains);
        $break_probability = $this->calculate_break_probability($relation_types, $relation_count, $warnings, $chains);
        $consequences = $this->build_consequences($relation_types, $systems, $warnings, $chains, $payload);

        $requires_review = $relation_count > 0 || !empty($warnings) || !empty($chains);
        $has_blocking_relation = $this->has_blocking_relation($relation_types, $warnings);

        return array(
            'engine' => 'relation_map_engine',
            'has_relation_map' => $relation_count > 0 || !empty($relation_types),
            'requires_review' => (bool) $requires_review,
            'has_blocking_relation' => (bool) $has_blocking_relation,
            'relation_count' => (int) $relation_count,
            'relation_types' => array_values($relation_types),
            'affected_systems' => array_values($systems),
            'nodes' => array_slice($nodes, 0, 20),
            'edges' => array_slice($edges, 0, 30),
            'chains' => array_slice($chains, 0, 10),
            'warnings' => array_values(array_unique($warnings)),
            'risk_multiplier' => (float) $risk_multiplier,
            'break_probability' => (int) $break_probability,
            'consequences' => $consequences,
            'chain_depth' => $this->chain_depth($chains),
            'orphan_chain_group' => $this->orphan_chain_group($relation_types, $systems, $payload),
            'runtime_impact_hints' => $this->runtime_impact_hints($relation_types, $systems, $relation_count, $chains),
            'summary' => $requires_review
                ? __('Relation map detected connected data. Cleanup must be reviewed by Verify.', 'arn-smart-cleanup-and-recovery')
                : __('No relation map signal detected.', 'arn-smart-cleanup-and-recovery'),
        );
    }

    /**
     * Merge relation map signals back into dependency analysis.
     *
     * @param array<string,mixed> $dependency Dependency analysis.
     * @param array<string,mixed> $relation_map Relation map result.
     * @return array<string,mixed>
     */
    public function merge_dependency(array $dependency, array $relation_map) {
        if (empty($relation_map['has_relation_map'])) {
            $dependency['relation_map_v2'] = $relation_map;
            return $dependency;
        }

        $dependencies = isset($dependency['dependencies']) && is_array($dependency['dependencies']) ? $dependency['dependencies'] : array();
        foreach ((array) ($relation_map['relation_types'] ?? array()) as $type) {
            $type = sanitize_key($type);
            if ($type === '') {
                continue;
            }
            $dependencies[] = array(
                'type' => 'relation_map_' . $type,
                'label' => sprintf(__('Relation map dependency: %s', 'arn-smart-cleanup-and-recovery'), $type),
            );
        }

        $warnings = isset($dependency['warnings']) && is_array($dependency['warnings']) ? $dependency['warnings'] : array();
        foreach ((array) ($relation_map['warnings'] ?? array()) as $warning) {
            $warnings[] = sanitize_text_field($warning);
        }
        if (!empty($relation_map['requires_review'])) {
            $warnings[] = __('Relation Map Engine requires manual review before cleanup.', 'arn-smart-cleanup-and-recovery');
        }

        $dependency['dependencies'] = $dependencies;
        $dependency['warnings'] = array_values(array_unique(array_map('sanitize_text_field', $warnings)));
        $dependency['dependency_count'] = count($dependencies);
        $dependency['relation_map_v2'] = $relation_map;

        return $dependency;
    }

    private function chain_depth(array $chains) {
        $depth = 0;
        foreach ($chains as $chain) {
            if (is_array($chain)) {
                $depth = max($depth, count($chain));
            }
        }
        return (int) $depth;
    }

    private function orphan_chain_group(array $relation_types, array $systems, array $payload) {
        $group = sanitize_key($payload['orphan_group'] ?? '');
        if ($group !== '') {
            return $group;
        }
        if (in_array('woocommerce', $systems, true)) {
            return 'woocommerce_relation_chain';
        }
        if (in_array('elementor', $systems, true) || in_array('divi', $systems, true) || in_array('wpbakery', $systems, true)) {
            return 'builder_relation_chain';
        }
        if (in_array('media', $systems, true)) {
            return 'media_reference_chain';
        }
        if (!empty($relation_types)) {
            return 'generic_relation_chain';
        }
        return 'none';
    }

    private function runtime_impact_hints(array $relation_types, array $systems, $relation_count, array $chains) {
        $hints = array();
        if (in_array('woocommerce', $systems, true)) {
            $hints[] = __('May affect catalog integrity, lookup tables, customer access, or order-related reporting.', 'arn-smart-cleanup-and-recovery');
        }
        if (in_array('elementor', $systems, true) || in_array('divi', $systems, true) || in_array('wpbakery', $systems, true)) {
            $hints[] = __('May affect front-end builder rendering or stored page layout data.', 'arn-smart-cleanup-and-recovery');
        }
        if (in_array('seo', $systems, true)) {
            $hints[] = __('May affect SEO metadata, schema, redirects, or canonical fields.', 'arn-smart-cleanup-and-recovery');
        }
        if ((int) $relation_count > 3 || !empty($chains)) {
            $hints[] = __('Connected relation chain detected; Verify requires manual review before cleanup.', 'arn-smart-cleanup-and-recovery');
        }
        return array_values(array_unique($hints));
    }

    private function calculate_multiplier(array $relation_types, $relation_count, array $warnings, array $chains) {
        $multiplier = 1.0;
        $weights = array(
            'builder' => 0.35,
            'elementor' => 0.35,
            'divi' => 0.35,
            'wpbakery' => 0.35,
            'block_editor' => 0.25,
            'woocommerce' => 0.45,
            'product' => 0.35,
            'variation' => 0.45,
            'arn' => 0.35,
            'webpix' => 0.35,
            'linkix' => 0.35,
            'clonex' => 0.40,
            'shortcode' => 0.25,
            'media' => 0.20,
            'parent_child' => 0.20,
            'seo' => 0.25,
            'custom_field' => 0.25,
            'custom_fields' => 0.25,
            'builder_divi' => 0.35,
            'builder_wpbakery' => 0.35,
            'seo_rankmath' => 0.25,
            'translation_wpml' => 0.30,
            'translation_polylang' => 0.25,
            'order' => 0.50,
            'customer' => 0.50,
            'download_permission' => 0.45,
            'lookup' => 0.25,
            'theme' => 0.20,
            'subscription' => 0.55,
            'renewal' => 0.55,
            'payment_token' => 0.50,
            'marketplace' => 0.50,
            'vendor' => 0.45,
        );

        foreach ($relation_types as $type) {
            $type = sanitize_key($type);
            if (isset($weights[$type])) {
                $multiplier += (float) $weights[$type];
            }
        }

        if ((int) $relation_count >= 5) {
            $multiplier += 0.25;
        }
        if (!empty($warnings)) {
            $multiplier += 0.15;
        }
        if (!empty($chains)) {
            $multiplier += 0.20;
        }

        return min(3.0, round($multiplier, 2));
    }

    private function calculate_break_probability(array $relation_types, $relation_count, array $warnings, array $chains) {
        $probability = 0;
        $probability += min(35, (int) $relation_count * 6);
        $probability += count($warnings) * 5;
        $probability += count($chains) * 7;

        $high_risk = array('builder', 'elementor', 'divi', 'wpbakery', 'builder_divi', 'builder_wpbakery', 'woocommerce', 'variation', 'order', 'customer', 'download_permission', 'arn', 'clonex', 'subscription', 'renewal', 'payment_token', 'marketplace', 'vendor');
        foreach ($relation_types as $type) {
            if (in_array(sanitize_key($type), $high_risk, true)) {
                $probability += 12;
            }
        }

        return min(100, max(0, (int) $probability));
    }

    private function has_blocking_relation(array $relation_types, array $warnings) {
        $blocking = array('woocommerce', 'variation', 'order', 'customer', 'download_permission', 'builder', 'elementor', 'divi', 'wpbakery', 'builder_divi', 'builder_wpbakery', 'arn', 'clonex');
        foreach ($relation_types as $type) {
            if (in_array(sanitize_key($type), $blocking, true)) {
                return true;
            }
        }

        foreach ($warnings as $warning) {
            $warning = strtolower((string) $warning);
            if (strpos($warning, 'protected') !== false || strpos($warning, 'relation') !== false || strpos($warning, 'frontend') !== false) {
                return true;
            }
        }

        return false;
    }

    private function build_consequences(array $relation_types, array $systems, array $warnings, array $chains, array $payload) {
        $consequences = array();

        foreach ($systems as $system) {
            $severity = in_array(sanitize_key($system), array('woocommerce', 'elementor', 'divi', 'wpbakery', 'clonex', 'arn'), true) ? 'high' : 'medium';
            $consequences[] = ARNSMTCLARC_Verify_Consequence::make(
                $system,
                sprintf(__('Removing this item may affect %s related data.', 'arn-smart-cleanup-and-recovery'), $system),
                $severity,
                sanitize_key($system),
                array('source' => 'relation_map_engine')
            );
        }

        foreach ($relation_types as $type) {
            $type = sanitize_key($type);
            if ($type === '') {
                continue;
            }
            $consequences[] = ARNSMTCLARC_Verify_Consequence::make(
                __('Relation map', 'arn-smart-cleanup-and-recovery'),
                sprintf(__('Relation chain detected: %s.', 'arn-smart-cleanup-and-recovery'), $type),
                in_array($type, array('builder', 'woocommerce', 'arn', 'clonex'), true) ? 'high' : 'medium',
                $type,
                array('source' => 'relation_type')
            );
        }

        foreach (array_slice($warnings, 0, 5) as $warning) {
            $consequences[] = ARNSMTCLARC_Verify_Consequence::make(
                __('Relation warning', 'arn-smart-cleanup-and-recovery'),
                $warning,
                'medium',
                'relation_warning',
                array('source' => 'relation_map_warning')
            );
        }

        if (!empty($chains)) {
            $consequences[] = ARNSMTCLARC_Verify_Consequence::make(
                __('Dependency chain', 'arn-smart-cleanup-and-recovery'),
                __('This residue belongs to a linked dependency chain and should stay review-only.', 'arn-smart-cleanup-and-recovery'),
                'high',
                'dependency_chain',
                array('source' => 'relation_chain')
            );
        }

        return $consequences;
    }

    private function systems_from_relation_types(array $relation_types, array $item, array $payload) {
        $systems = array();
        $map = array(
            'builder' => 'Builder',
            'elementor' => 'Elementor',
            'divi' => 'Divi',
            'wpbakery' => 'WPBakery',
            'block_editor' => 'Gutenberg',
            'woocommerce' => 'WooCommerce',
            'product' => 'WooCommerce',
            'variation' => 'WooCommerce',
            'arn' => 'ARN Ecosystem',
            'webpix' => 'WebPix',
            'linkix' => 'Linkix',
            'clonex' => 'Clonex',
            'shortcode' => 'Shortcodes',
            'media' => 'Media Library',
            'parent_child' => 'Parent/Child Content',
            'seo' => 'SEO Plugins',
            'custom_field' => 'Custom Fields',
            'custom_fields' => 'Custom Fields',
            'builder_divi' => 'Divi',
            'builder_wpbakery' => 'WPBakery',
            'seo_rankmath' => 'SEO Plugins',
            'translation_wpml' => 'WPML',
            'translation_polylang' => 'Polylang',
            'order' => 'WooCommerce',
            'customer' => 'WooCommerce',
            'download_permission' => 'WooCommerce',
            'lookup' => 'WooCommerce Lookup Tables',
            'theme' => 'Theme System',
            'option' => 'Options',
            'table' => 'Database Tables',
        );

        foreach ($relation_types as $type) {
            $type = sanitize_key($type);
            if (isset($map[$type])) {
                $systems[$map[$type]] = true;
            }
        }

        foreach ((array) ($payload['affected_arn_systems'] ?? array()) as $system) {
            $label = sanitize_text_field($system);
            if ($label !== '') {
                $systems[$label] = true;
            }
        }

        return array_values(array_keys($systems));
    }

    private function sanitize_list($value, $mode = 'key') {
        $out = array();
        foreach ((array) $value as $item) {
            $item = $mode === 'text' ? sanitize_text_field($item) : sanitize_key($item);
            if ($item !== '') {
                $out[$item] = $item;
            }
        }
        return array_values($out);
    }

    private function sanitize_nodes($nodes) {
        $clean = array();
        foreach ((array) $nodes as $node) {
            if (!is_array($node)) {
                continue;
            }
            $clean[] = array(
                'id' => sanitize_text_field($node['id'] ?? ''),
                'type' => sanitize_key($node['type'] ?? ''),
                'label' => sanitize_text_field($node['label'] ?? ''),
            );
        }
        return $clean;
    }

    private function sanitize_edges($edges) {
        $clean = array();
        foreach ((array) $edges as $edge) {
            if (!is_array($edge)) {
                continue;
            }
            $clean[] = array(
                'from' => sanitize_text_field($edge['from'] ?? ''),
                'to' => sanitize_text_field($edge['to'] ?? ''),
                'type' => sanitize_key($edge['type'] ?? ''),
            );
        }
        return $clean;
    }

    private function sanitize_chains($chains) {
        $clean = array();
        foreach ((array) $chains as $chain) {
            if (!is_array($chain)) {
                continue;
            }
            $row = array();
            foreach ($chain as $node) {
                $node = sanitize_text_field($node);
                if ($node !== '') {
                    $row[] = $node;
                }
            }
            if (!empty($row)) {
                $clean[] = $row;
            }
        }
        return $clean;
    }
}
