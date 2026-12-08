<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Cleanup_Policy_Builder {

    public function build($context = array(), $protected_data = array()) {
        $user_config = isset($context['user_configuration']) && is_array($context['user_configuration'])
            ? $context['user_configuration']
            : array();

        $sensitivity = isset($user_config['cleanup_sensitivity'])
            ? sanitize_key($user_config['cleanup_sensitivity'])
            : 'balanced';

        $auto_clean_allowed = array();
        $cleanup_restrictions = array();

        if ($sensitivity === 'manual_only') {
            $cleanup_restrictions[] = 'manual_only_mode';
        }

        if ($sensitivity === 'conservative' || $sensitivity === 'balanced') {
            $auto_clean_allowed = array(
                'expired_transients',
                'trash_posts',
            );
        }

        if ($sensitivity === 'advanced') {
            $auto_clean_allowed = array(
                'expired_transients',
                'trash_posts',
                'safe_revisions',
                'safe_autosaves',
            );
        }

        if (in_array('seo', $protected_data, true)) {
            $cleanup_restrictions[] = 'seo_meta_protected';
        }

        if (in_array('builder', $protected_data, true)) {
            $cleanup_restrictions[] = 'builder_data_protected';
        }

        if (in_array('orders', $protected_data, true) || in_array('customers', $protected_data, true)) {
            $cleanup_restrictions[] = 'commerce_records_read_only';
        }

        if (in_array('arn_files', $protected_data, true)) {
            $cleanup_restrictions[] = 'arn_ecosystem_paths_protected';
        }

        return array(
            'cleanup_sensitivity' => $sensitivity,
            'auto_clean_allowed' => array_values(array_unique($auto_clean_allowed)),
            'cleanup_restrictions' => array_values(array_unique($cleanup_restrictions)),
        );
    }
}
