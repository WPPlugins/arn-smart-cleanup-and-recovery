<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Runtime_Recommendation_Builder {

    public function build($risk_profile = array(), $batch_profile = array(), $context = array()) {
        $recommendations = array();

        $risk_level = $risk_profile['risk_level'] ?? 'low';

        if (in_array($risk_level, array('high', 'critical'), true)) {
            $recommendations[] = 'use_preview_first';
            $recommendations[] = 'avoid_aggressive_cleanup';
        }

        if (!empty($batch_profile['queue_required'])) {
            $recommendations[] = 'use_queue_processing';
        }

        if (!empty($batch_profile['incremental_scan_required'])) {
            $recommendations[] = 'use_incremental_scan';
        }

        if (!empty($context['woocommerce']['enabled'])) {
            $recommendations[] = 'keep_order_customer_data_read_only';
        }

        if (!empty($context['ecosystem_detection']['builders']['builder_detected'])) {
            $recommendations[] = 'preserve_builder_data';
        }

        if (!empty($context['ecosystem_detection']['custom_fields']['custom_fields_detected'])) {
            $recommendations[] = 'preserve_custom_field_data';
        }

        return array_values(array_unique($recommendations));
    }
}
