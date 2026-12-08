<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Snapshot_Policy_Builder {

    public function build($context = array()) {
        $required = array();

        $user_config = isset($context['user_configuration']) && is_array($context['user_configuration'])
            ? $context['user_configuration']
            : array();

        if (!empty($context['woocommerce']['enabled'])) {
            $required[] = 'woocommerce';
        }

        if (!empty($context['ecosystem_detection']['builders']['builder_detected'])) {
            $required[] = 'builder_meta';
        }

        if (!empty($context['ecosystem_detection']['custom_fields']['custom_fields_detected'])) {
            $required[] = 'custom_field_meta';
        }

        return array_values(array_unique($required));
    }
}
