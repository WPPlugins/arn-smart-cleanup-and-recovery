<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Registry_Impact_Analyzer {

    public function analyze(array $item, array $registry, array $dependency = array()) {
        $matches = isset($registry['registry_matches']) && is_array($registry['registry_matches']) ? $registry['registry_matches'] : array();
        $adapter_ids = array();
        $effects = array();
        $warnings = array();
        $labels = array();

        foreach ($matches as $match) {
            $adapter = sanitize_key($match['adapter'] ?? '');
            $label = sanitize_text_field($match['label'] ?? $adapter);
            $map = sanitize_key($match['map'] ?? '');

            if ($adapter !== '') {
                $adapter_ids[$adapter] = true;
            }

            if ($label !== '') {
                $labels[$label] = true;
            }

            $effect = $this->effect_for_match($adapter, $label, $map, $item);
            if ($effect !== '') {
                $effects[] = $effect;
            }
        }

        $type = sanitize_key($item['item_type'] ?? '');
        $title = strtolower((string) ($item['title'] ?? ''));
        $key = strtolower((string) ($item['meta_key'] ?? $item['option_name'] ?? $item['item_key'] ?? ''));
        $path = strtolower((string) ($item['path'] ?? $item['file'] ?? ''));

        if (strpos($type, 'woocommerce') !== false || strpos($type, 'variation') !== false || strpos($type, 'product') !== false || strpos($key, '_product') !== false || isset($adapter_ids['woocommerce'])) {
            $adapter_ids['woocommerce'] = true;
            $labels['WooCommerce'] = true;
            $effects[] = __('Removing this item may affect WooCommerce product, variation, lookup, coupon or store relations.', 'arn-smart-cleanup-and-recovery');
        }

        if (strpos($key, '_elementor') !== false || strpos($title, 'elementor') !== false || isset($adapter_ids['elementor'])) {
            $adapter_ids['elementor'] = true;
            $labels['Elementor'] = true;
            $effects[] = __('Removing this item may affect Elementor layout data or generated CSS.', 'arn-smart-cleanup-and-recovery');
        }

        if (strpos($key, '_yoast') !== false || strpos($key, 'rank_math') !== false || strpos($type, 'seo') !== false || isset($adapter_ids['yoast']) || isset($adapter_ids['rankmath'])) {
            $labels['SEO metadata'] = true;
            $effects[] = __('Removing this item may affect SEO metadata, canonical fields or schema output.', 'arn-smart-cleanup-and-recovery');
        }

        if (strpos($key, 'field_') === 0 || strpos($key, '_acf') !== false || isset($adapter_ids['acf'])) {
            $adapter_ids['acf'] = true;
            $labels['ACF'] = true;
            $effects[] = __('Removing this item may affect ACF field values, field groups or custom field rendering.', 'arn-smart-cleanup-and-recovery');
        }

        if (strpos($path, '/uploads/arn-nextgen/') !== false || strpos($path, '/uploads/webpix/') !== false || isset($adapter_ids['webpix'])) {
            $adapter_ids['webpix'] = true;
            $labels['WebPix'] = true;
            $effects[] = __('Removing this item may affect WebPix generated media variants or optimized delivery.', 'arn-smart-cleanup-and-recovery');
        }

        if (strpos($path, '/uploads/linkix-qr/') !== false || strpos($key, 'linkix') !== false || isset($adapter_ids['linkix'])) {
            $adapter_ids['linkix'] = true;
            $labels['Linkix'] = true;
            $effects[] = __('Removing this item may affect Linkix QR assets, redirects, analytics or bio page output.', 'arn-smart-cleanup-and-recovery');
        }

        if (strpos($key, 'clonex') !== false || strpos($type, 'clonex') !== false || isset($adapter_ids['clonex'])) {
            $adapter_ids['clonex'] = true;
            $labels['Clonex'] = true;
            $effects[] = __('Removing this item may affect Clonex generated content awareness, templates or production references.', 'arn-smart-cleanup-and-recovery');
        }

        $table = (string) ($item['table'] ?? $item['table_name'] ?? '');
        if ($table !== '') {
            $table_match = ARNSMTCLARC_ARN_Registry::table_match($table);
            if (!empty($table_match['matched'])) {
                $adapter_ids[sanitize_key($table_match['product'] ?? 'arn')] = true;
                $labels['ARN Table Awareness'] = true;
                $effects[] = sanitize_text_field($table_match['message'] ?? __('Removing this table may affect ARN-managed product data.', 'arn-smart-cleanup-and-recovery'));
            }
        }

        $arn_impact = (new ARNSMTCLARC_ARN_Verify_Impact())->analyze($item, $registry, $dependency);

        if (!empty($arn_impact['has_arn_impact'])) {
            $labels['ARN Ecosystem'] = true;

            foreach ((array) ($arn_impact['affected_arn_systems'] ?? array()) as $system) {
                $system = sanitize_key($system);
                if ($system !== '') {
                    $adapter_ids[$system] = true;
                    $labels[$this->arn_system_label($system)] = true;
                }
            }

            foreach ((array) ($arn_impact['impact_messages'] ?? array()) as $message) {
                $effects[] = sanitize_text_field($message);
            }
        }

        $protection_execution = (new ARNSMTCLARC_Protection_Execution_Analyzer())->analyze($item, $registry, $dependency);

        if (!empty($protection_execution['has_protection_signal'])) {
            $labels['Protection Execution'] = true;

            if (!empty($protection_execution['categories']['builder'])) {
                $labels['Builder Protection'] = true;
            }
            if (!empty($protection_execution['categories']['seo'])) {
                $labels['SEO Protection'] = true;
            }
            if (!empty($protection_execution['categories']['custom_fields'])) {
                $labels['Custom Field Protection'] = true;
            }
            if (!empty($protection_execution['categories']['arn_tables'])) {
                $labels['ARN Table Awareness'] = true;
            }

            foreach ((array) ($protection_execution['messages'] ?? array()) as $message) {
                $effects[] = sanitize_text_field($message);
            }
        }

        if (!empty($dependency['warnings']) && is_array($dependency['warnings'])) {
            foreach ($dependency['warnings'] as $warning) {
                $warnings[] = sanitize_text_field($warning);
            }
        }

        $effects = array_values(array_unique(array_filter($effects)));
        $warnings = array_values(array_unique(array_filter($warnings)));
        $labels = array_values(array_keys($labels));
        $adapter_ids = array_values(array_keys($adapter_ids));

        return array(
            'adapters' => $adapter_ids,
            'labels' => $labels,
            'effects' => $effects,
            'warnings' => $warnings,
            'protection_execution' => $protection_execution,
            'arn_impact' => $arn_impact,
            'affected_arn_systems' => isset($arn_impact['affected_arn_systems']) && is_array($arn_impact['affected_arn_systems']) ? $arn_impact['affected_arn_systems'] : array(),
            'arn_impact_messages' => isset($arn_impact['impact_messages']) && is_array($arn_impact['impact_messages']) ? $arn_impact['impact_messages'] : array(),
            'effect_count' => count($effects),
            'summary' => $this->summary($effects, $labels),
        );
    }

    private function effect_for_match($adapter, $label, $map, array $item) {
        if ($map === 'arn_known_table' || $map === 'arn_review_table' || $map === 'arn_protected_table') {
            return sprintf(__('%s recognizes this table as ARN-managed. It is not an unknown residue table and requires protected/review handling.', 'arn-smart-cleanup-and-recovery'), $label);
        }

        if ($map === 'generated_file') {
            return sprintf(__('%s generated this file. Removing it may require regeneration or break optimized output.', 'arn-smart-cleanup-and-recovery'), $label);
        }

        if (strpos($map, 'protected') === 0) {
            return sprintf(__('%s protects this data. Cleanup should not remove it automatically.', 'arn-smart-cleanup-and-recovery'), $label);
        }

        if ($map === 'cache_pattern' || $map === 'safe_option' || $map === 'safe_cleanup') {
            return sprintf(__('%s marks this as cleanup-safe cache/generated residue when no active dependency exists.', 'arn-smart-cleanup-and-recovery'), $label);
        }

        return '';
    }

    private function arn_system_label($system) {
        switch (sanitize_key($system)) {
            case 'webpix': return 'WebPix';
            case 'linkix': return 'Linkix';
            case 'clonex': return 'Clonex';
            case 'vendix': return 'Vendix';
            case 'pagex': return 'Pagex';
            case 'arn': return 'ARN Ecosystem';
        }

        return sanitize_text_field($system);
    }

    private function summary(array $effects, array $labels) {
        if (empty($effects)) {
            return __('No registry-managed impact detected for this item.', 'arn-smart-cleanup-and-recovery');
        }

        if (!empty($labels)) {
            return sprintf(
                __('Removing this item may affect: %s.', 'arn-smart-cleanup-and-recovery'),
                implode(', ', array_slice($labels, 0, 5))
            );
        }

        return __('Registry-aware Verify detected possible impact.', 'arn-smart-cleanup-and-recovery');
    }
}
