<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Dependency_Analyzer {

    public function analyze(array $item, array $context = array()) {
        $type = sanitize_key($item['item_type'] ?? '');
        $dependencies = array();
        $warnings = array();

        if (!empty($item['post_id'])) {
            $post_id = absint($item['post_id']);
            $post = get_post($post_id);

            if ($post && !in_array($type, array('revision', 'autosave', 'trash_post'), true)) {
                $dependencies[] = array(
                    'type' => 'post',
                    'id' => $post_id,
                    'label' => get_the_title($post_id),
                );
            }
        }

        $payload = isset($item['payload']) && is_array($item['payload']) ? $item['payload'] : array();
        $meta_key = strtolower((string) ($item['meta_key'] ?? $payload['meta_key'] ?? ''));
        $option_name = strtolower((string) ($item['option_name'] ?? $payload['option_name'] ?? ''));
        $table = strtolower((string) ($item['table'] ?? $payload['table'] ?? ''));

        $payload_id_fields = array('post_id','product_id','variation_id','order_id','customer_id','user_id','attachment_id','term_id','subscription_id','renewal_order_id','vendor_id');
        foreach ($payload_id_fields as $field) {
            $value = absint($item[$field] ?? $payload[$field] ?? 0);
            if ($value > 0) {
                $dependencies[] = array('type' => sanitize_key($field), 'id' => $value, 'label' => sprintf(__('Linked %1$s #%2$d', 'arn-smart-cleanup-and-recovery'), $field, $value));
            }
        }

        if (strpos($meta_key, 'subscription') !== false || strpos($option_name, 'wcs_') === 0 || strpos($table, 'actionscheduler') !== false || strpos($type, 'subscription') !== false || strpos($type, 'renewal') !== false) {
            $warnings[] = __('WooCommerce subscription or renewal relation detected.', 'arn-smart-cleanup-and-recovery');
            $dependencies[] = array('type' => 'subscription', 'label' => __('Subscription / renewal relation', 'arn-smart-cleanup-and-recovery'));
        }

        if (strpos($meta_key, 'dokan') !== false || strpos($meta_key, 'wcfm') !== false || strpos($meta_key, 'wcmp') !== false || strpos($meta_key, 'vendor') !== false || strpos($table, 'dokan') !== false || strpos($table, 'wcfm') !== false || strpos($table, 'wcmp') !== false) {
            $warnings[] = __('Marketplace/vendor relation detected.', 'arn-smart-cleanup-and-recovery');
            $dependencies[] = array('type' => 'marketplace', 'label' => __('Marketplace / vendor relation', 'arn-smart-cleanup-and-recovery'));
        }

        if (strpos($type, 'woocommerce') !== false || strpos($type, 'wc_') === 0 || strpos($type, 'variation') !== false || strpos($type, 'product') !== false || strpos($table, 'woocommerce') !== false || strpos($table, 'wc_') !== false) {
            $warnings[] = __('WooCommerce relation check required before cleanup.', 'arn-smart-cleanup-and-recovery');
            $dependencies[] = array('type' => 'commerce', 'label' => __('WooCommerce data relation', 'arn-smart-cleanup-and-recovery'));
            if (!empty($item['post_id']) || !empty($payload['post_id'])) {
                $dependencies[] = array('type' => 'wc_product_post', 'label' => __('WooCommerce product or variation post relation', 'arn-smart-cleanup-and-recovery'));
            }
        }

        if (strpos($meta_key, '_elementor_') === 0 || strpos($option_name, 'elementor_') === 0) {
            $warnings[] = __('Elementor-managed data requires registry protection.', 'arn-smart-cleanup-and-recovery');
            $dependencies[] = array('type' => 'builder_elementor', 'label' => __('Elementor builder relation', 'arn-smart-cleanup-and-recovery'));
        }

        if (strpos($meta_key, '_yoast_') === 0 || strpos($meta_key, '_wpseo_') === 0 || strpos($option_name, 'wpseo') === 0 || strpos($option_name, 'yoast') === 0) {
            $warnings[] = __('SEO metadata relation detected.', 'arn-smart-cleanup-and-recovery');
            $dependencies[] = array('type' => 'seo', 'label' => __('SEO plugin metadata relation', 'arn-smart-cleanup-and-recovery'));
        }

        if (strpos($meta_key, 'rank_math') !== false || strpos($option_name, 'rank_math') === 0) {
            $warnings[] = __('Rank Math metadata relation detected.', 'arn-smart-cleanup-and-recovery');
            $dependencies[] = array('type' => 'seo_rankmath', 'label' => __('Rank Math SEO relation', 'arn-smart-cleanup-and-recovery'));
        }

        if (strpos($meta_key, '_icl_') === 0 || strpos($meta_key, 'wpml') !== false || strpos($option_name, 'icl_') === 0 || strpos($option_name, 'wpml') === 0 || strpos($table, 'icl_') !== false || strpos($table, 'wpml_') !== false) {
            $warnings[] = __('WPML translation relation detected.', 'arn-smart-cleanup-and-recovery');
            $dependencies[] = array('type' => 'translation_wpml', 'label' => __('WPML translation relation', 'arn-smart-cleanup-and-recovery'));
        }

        if (strpos($meta_key, 'pll') !== false || strpos($option_name, 'polylang') === 0 || strpos($option_name, 'pll_') === 0) {
            $warnings[] = __('Polylang translation relation detected.', 'arn-smart-cleanup-and-recovery');
            $dependencies[] = array('type' => 'translation_polylang', 'label' => __('Polylang translation relation', 'arn-smart-cleanup-and-recovery'));
        }

        if (strpos($type, 'legacy_generated_variant') !== false || strpos($type, 'media') !== false || strpos($type, 'attachment') !== false) {
            $dependencies[] = array('type' => 'media', 'label' => __('Media reference check', 'arn-smart-cleanup-and-recovery'));
        }

        if (strpos($meta_key, '_et_') === 0 || strpos($meta_key, 'et_pb_') !== false || strpos($option_name, 'et_') === 0 || strpos($option_name, 'divi') !== false) {
            $warnings[] = __('Divi builder relation detected.', 'arn-smart-cleanup-and-recovery');
            $dependencies[] = array('type' => 'builder_divi', 'label' => __('Divi builder relation', 'arn-smart-cleanup-and-recovery'));
        }

        if (strpos($meta_key, 'vc_') === 0 || strpos($meta_key, '_wpb_') === 0 || strpos($option_name, 'js_composer') !== false || strpos($option_name, 'vc_') === 0) {
            $warnings[] = __('WPBakery builder relation detected.', 'arn-smart-cleanup-and-recovery');
            $dependencies[] = array('type' => 'builder_wpbakery', 'label' => __('WPBakery builder relation', 'arn-smart-cleanup-and-recovery'));
        }

        if (strpos($meta_key, 'field_') === 0 || strpos($meta_key, '_acf') !== false || strpos($option_name, 'acf_') === 0 || strpos($meta_key, 'rwmb_') !== false || strpos($meta_key, 'pods_') !== false) {
            $warnings[] = __('Custom field relation detected.', 'arn-smart-cleanup-and-recovery');
            $dependencies[] = array('type' => 'custom_field', 'label' => __('Custom field relation', 'arn-smart-cleanup-and-recovery'));
        }

        if (strpos($meta_key, '_wp_') === 0 || strpos($type, 'block') !== false || strpos(strtolower((string) ($item['title'] ?? '')), 'gutenberg') !== false) {
            $warnings[] = __('Block Editor relation detected.', 'arn-smart-cleanup-and-recovery');
            $dependencies[] = array('type' => 'block_editor', 'label' => __('Block Editor relation', 'arn-smart-cleanup-and-recovery'));
        }

        if (!empty($payload['post_parent']) || !empty($payload['parent_id'])) {
            $dependencies[] = array('type' => 'parent_child', 'label' => __('Parent / child relation', 'arn-smart-cleanup-and-recovery'));
        }

        if (strpos($type, 'builder') !== false || strpos(strtolower((string) ($item['title'] ?? '')), 'elementor') !== false) {
            $warnings[] = __('Builder data may be referenced by page layout.', 'arn-smart-cleanup-and-recovery');
            $dependencies[] = array('type' => 'builder', 'label' => __('Builder relation', 'arn-smart-cleanup-and-recovery'));
        }

        $relation_graph = isset($payload['relation_graph']) && is_array($payload['relation_graph']) ? $payload['relation_graph'] : array();

        if (empty($relation_graph) && !empty($dependencies)) {
            $relation_types = array();
            $nodes = array(array('id' => 'item:' . sanitize_text_field($item['item_key'] ?? $item['id'] ?? md5(wp_json_encode($item))), 'type' => 'candidate', 'label' => sanitize_text_field($item['title'] ?? __('Cleanup candidate', 'arn-smart-cleanup-and-recovery'))));
            $edges = array();
            foreach ($dependencies as $index => $dependency) {
                $dep_type = sanitize_key($dependency['type'] ?? 'dependency');
                $dep_label = sanitize_text_field($dependency['label'] ?? $dep_type);
                $relation_types[$dep_type] = $dep_type;
                $node_id = 'dep:' . $index . ':' . $dep_type;
                $nodes[] = array('id' => $node_id, 'type' => $dep_type, 'label' => $dep_label);
                $edges[] = array('from' => $nodes[0]['id'], 'to' => $node_id, 'type' => 'depends_on');
            }
            $relation_graph = array(
                'relation_types' => array_values($relation_types),
                'relation_count' => count($dependencies),
                'nodes' => $nodes,
                'edges' => $edges,
                'chains' => count($dependencies) > 1 ? array(array_column($nodes, 'id')) : array(),
                'warnings' => $warnings,
            );
        }

        if (!empty($relation_graph)) {
            foreach ((array) ($relation_graph['relation_types'] ?? array()) as $relation_type) {
                $relation_type = sanitize_key($relation_type);
                if ($relation_type === '') {
                    continue;
                }
                $dependencies[] = array(
                    'type' => 'relation_graph',
                    'label' => sprintf(__('Relation graph: %s', 'arn-smart-cleanup-and-recovery'), $relation_type),
                );
            }

            foreach ((array) ($relation_graph['warnings'] ?? array()) as $warning) {
                $warnings[] = sanitize_text_field($warning);
            }
        }

        return array(
            'dependency_count' => count($dependencies),
            'dependencies' => $dependencies,
            'warnings' => array_values(array_unique($warnings)),
            'relation_graph' => $relation_graph,
        );
    }
}
