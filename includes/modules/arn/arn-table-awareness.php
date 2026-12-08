<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_ARN_Table_Awareness {

    public static function definitions() {
        global $wpdb;

        $definitions = array(
            'webpix' => array(
                'owner' => 'webpix',
                'label' => __('ARN WebPix', 'arn-smart-cleanup-and-recovery'),
                'tables' => array(
                    $wpdb->prefix . 'arnwebpix_logs' => array('type' => 'logs', 'cleanup_policy' => 'review_only'),
                    $wpdb->prefix . 'arnwebpix_queue' => array('type' => 'queue', 'cleanup_policy' => 'review_only'),
                    $wpdb->prefix . 'arnwebpix_variants' => array('type' => 'generated_map', 'cleanup_policy' => 'protected'),
                    $wpdb->prefix . 'arn_webpix_logs' => array('type' => 'logs', 'cleanup_policy' => 'review_only'),
                    $wpdb->prefix . 'arn_webpix_queue' => array('type' => 'queue', 'cleanup_policy' => 'review_only'),
                    $wpdb->prefix . 'arn_webpix_variants' => array('type' => 'generated_map', 'cleanup_policy' => 'protected'),
                ),
            ),
            'linkix' => array(
                'owner' => 'linkix',
                'label' => __('ARN Linkix', 'arn-smart-cleanup-and-recovery'),
                'tables' => array(
                    $wpdb->prefix . 'arnlinkix_links' => array('type' => 'core_data', 'cleanup_policy' => 'protected'),
                    $wpdb->prefix . 'arnlinkix_clicks' => array('type' => 'analytics', 'cleanup_policy' => 'review_only'),
                    $wpdb->prefix . 'arnlinkix_qr' => array('type' => 'generated_map', 'cleanup_policy' => 'protected'),
                    $wpdb->prefix . 'arn_linkix_links' => array('type' => 'core_data', 'cleanup_policy' => 'protected'),
                    $wpdb->prefix . 'arn_linkix_clicks' => array('type' => 'analytics', 'cleanup_policy' => 'review_only'),
                    $wpdb->prefix . 'arn_linkix_qr' => array('type' => 'generated_map', 'cleanup_policy' => 'protected'),
                ),
            ),
            'clonex' => array(
                'owner' => 'clonex',
                'label' => __('ARN Clonex', 'arn-smart-cleanup-and-recovery'),
                'tables' => array(
                    $wpdb->prefix . 'arnclonex_jobs' => array('type' => 'queue', 'cleanup_policy' => 'review_only'),
                    $wpdb->prefix . 'arnclonex_templates' => array('type' => 'core_data', 'cleanup_policy' => 'protected'),
                    $wpdb->prefix . 'arnclonex_datasets' => array('type' => 'core_data', 'cleanup_policy' => 'protected'),
                    $wpdb->prefix . 'arnclonex_queue' => array('type' => 'queue', 'cleanup_policy' => 'review_only'),
                    $wpdb->prefix . 'arn_clonex_jobs' => array('type' => 'queue', 'cleanup_policy' => 'review_only'),
                    $wpdb->prefix . 'arn_clonex_templates' => array('type' => 'core_data', 'cleanup_policy' => 'protected'),
                    $wpdb->prefix . 'arn_clonex_datasets' => array('type' => 'core_data', 'cleanup_policy' => 'protected'),
                    $wpdb->prefix . 'arn_clonex_queue' => array('type' => 'queue', 'cleanup_policy' => 'review_only'),
                ),
            ),
            'shared' => array(
                'owner' => 'arn',
                'label' => __('ARN Shared', 'arn-smart-cleanup-and-recovery'),
                'tables' => array(
                    $wpdb->prefix . 'arn_license_logs' => array('type' => 'license_logs', 'cleanup_policy' => 'review_only'),
                    $wpdb->prefix . 'arnsmart_logs' => array('type' => 'logs', 'cleanup_policy' => 'review_only'),
                ),
            ),
        );

        return apply_filters('arnsmtclarc_arn_table_awareness_definitions', $definitions);
    }

    public static function match($table_name) {
        $table_name = strtolower((string) $table_name);

        if ($table_name === '') {
            return array();
        }

        foreach (self::definitions() as $product_id => $definition) {
            foreach ((array) ($definition['tables'] ?? array()) as $table => $meta) {
                if (strtolower((string) $table) !== $table_name) {
                    continue;
                }

                return array(
                    'matched' => true,
                    'product' => sanitize_key($product_id),
                    'owner' => sanitize_key($definition['owner'] ?? $product_id),
                    'label' => sanitize_text_field($definition['label'] ?? $product_id),
                    'table' => (string) $table,
                    'type' => sanitize_key($meta['type'] ?? 'managed'),
                    'cleanup_policy' => sanitize_key($meta['cleanup_policy'] ?? 'protected'),
                    'risk' => self::risk_for_policy($meta['cleanup_policy'] ?? 'protected'),
                    'message' => sprintf(__('%s owns this ARN-managed table. It must not be treated as an unknown plugin residue table.', 'arn-smart-cleanup-and-recovery'), sanitize_text_field($definition['label'] ?? $product_id)),
                );
            }
        }

        return array('matched' => false);
    }

    public static function snapshot($active_only = false) {
        $snapshot = array(
            'known_tables' => array(),
            'by_product' => array(),
            'protected_tables' => array(),
            'review_only_tables' => array(),
        );

        foreach (self::definitions() as $product_id => $definition) {
            if ($active_only && $product_id !== 'shared' && !ARNSMTCLARC_ARN_Registry::is_active($product_id)) {
                continue;
            }

            $product = array(
                'product' => sanitize_key($product_id),
                'owner' => sanitize_key($definition['owner'] ?? $product_id),
                'label' => sanitize_text_field($definition['label'] ?? $product_id),
                'tables' => array(),
            );

            foreach ((array) ($definition['tables'] ?? array()) as $table => $meta) {
                $entry = array(
                    'table' => (string) $table,
                    'type' => sanitize_key($meta['type'] ?? 'managed'),
                    'cleanup_policy' => sanitize_key($meta['cleanup_policy'] ?? 'protected'),
                    'risk' => self::risk_for_policy($meta['cleanup_policy'] ?? 'protected'),
                );

                $product['tables'][] = $entry;
                $snapshot['known_tables'][] = (string) $table;

                if ($entry['cleanup_policy'] === 'protected') {
                    $snapshot['protected_tables'][] = (string) $table;
                } else {
                    $snapshot['review_only_tables'][] = (string) $table;
                }
            }

            $snapshot['by_product'][$product_id] = $product;
        }

        foreach (array('known_tables', 'protected_tables', 'review_only_tables') as $key) {
            $snapshot[$key] = array_values(array_unique(array_filter($snapshot[$key])));
        }

        return $snapshot;
    }

    private static function risk_for_policy($policy) {
        $policy = sanitize_key($policy);

        if ($policy === 'protected') {
            return 'protected';
        }

        if ($policy === 'safe_cache') {
            return 'safe';
        }

        return 'needs_review';
    }
}
