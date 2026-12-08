<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Layer_Activation_Builder {

    public function build($context = array()) {
        $active = array(
            'wordpress_core',
        );

        $disabled = array();

        $ecosystem = $this->section($context, 'ecosystem_detection');
        $policy = $this->section($context, 'environment_policy');

        if (!empty($ecosystem['seo']['seo_detected']) || in_array('seo', $policy['protected_data'] ?? array(), true)) {
            $active[] = 'seo_protection';
        } else {
            $disabled[] = 'seo_protection';
        }

        if (!empty($ecosystem['builders']['builder_detected']) || in_array('builder', $policy['protected_data'] ?? array(), true)) {
            $active[] = 'builder_protection';
        } else {
            $disabled[] = 'builder_protection';
        }

        if (!empty($ecosystem['custom_fields']['custom_fields_detected']) || in_array('custom_fields', $policy['protected_data'] ?? array(), true)) {
            $active[] = 'custom_field_protection';
        } else {
            $disabled[] = 'custom_field_protection';
        }

        if (!empty($ecosystem['arn_ecosystem']['arn_detected']) || in_array('arn_files', $policy['protected_data'] ?? array(), true)) {
            $active[] = 'arn_ecosystem_protection';
        } else {
            $disabled[] = 'arn_ecosystem_protection';
        }

        $active[] = 'environment_policy';
        $active[] = 'runtime_profile';

        return array(
            'active_layers' => array_values(array_unique($active)),
            'disabled_layers' => array_values(array_unique($disabled)),
        );
    }

    private function section($context, $key) {
        return isset($context[$key]) && is_array($context[$key]) ? $context[$key] : array();
    }
}
