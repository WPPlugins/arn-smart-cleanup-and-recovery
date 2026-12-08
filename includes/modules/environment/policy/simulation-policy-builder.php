<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Simulation_Policy_Builder {

    public function build($context = array()) {
        $required = array(
            'orphan_meta',
        );

        $ecosystem = isset($context['ecosystem_detection']) && is_array($context['ecosystem_detection'])
            ? $context['ecosystem_detection']
            : array();

        if (!empty($ecosystem['builders']['builder_detected'])) {
            $required[] = 'builder_related_meta';
        }

        if (!empty($ecosystem['custom_fields']['custom_fields_detected'])) {
            $required[] = 'custom_field_meta';
        }

        if (!empty($context['woocommerce']['enabled'])) {
            $required[] = 'woocommerce_meta';
            $required[] = 'variation_relationships';
        }

        return array_values(array_unique($required));
    }
}
