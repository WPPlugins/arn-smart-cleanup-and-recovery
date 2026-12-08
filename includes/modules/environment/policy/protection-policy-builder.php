<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Protection_Policy_Builder {

    public function build($context = array()) {
        $protected = array();

        $user_config = isset($context['user_configuration']) && is_array($context['user_configuration'])
            ? $context['user_configuration']
            : array();

        if (!empty($user_config['protection_preferences'])) {
            $protected = array_merge($protected, (array) $user_config['protection_preferences']);
        }

        $ecosystem = isset($context['ecosystem_detection']) && is_array($context['ecosystem_detection'])
            ? $context['ecosystem_detection']
            : array();

        if (!empty($ecosystem['seo']['seo_detected'])) {
            $protected[] = 'seo';
        }

        if (!empty($ecosystem['builders']['builder_detected'])) {
            $protected[] = 'builder';
        }

        if (!empty($ecosystem['custom_fields']['custom_fields_detected'])) {
            $protected[] = 'custom_fields';
        }

        if (!empty($ecosystem['arn_ecosystem']['arn_detected'])) {
            $protected[] = 'arn_files';
        }

        $woo = isset($context['woocommerce']) && is_array($context['woocommerce'])
            ? $context['woocommerce']
            : array();

        if (!empty($woo['enabled'])) {
            $protected[] = 'orders';
            $protected[] = 'customers';
            $protected[] = 'payments';
            $protected[] = 'refunds';
        }

        return array_values(array_unique(array_filter($protected)));
    }
}
