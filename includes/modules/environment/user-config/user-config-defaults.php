<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_User_Config_Defaults {

    public function get() {
        return array(
            'site_type' => 'mixed',
            'cleanup_sensitivity' => 'balanced',
            'protection_preferences' => array(
                'seo',
                'builder',
                'custom_fields',
                'orders',
                'customers',
                'analytics',
                'arn_files',
            ),
            'automation_preference' => 'preview_required',
        );
    }

    public function allowed_site_types() {
        return array(
            'blog',
            'corporate',
            'woocommerce',
            'membership',
            'lms',
            'marketplace',
            'portfolio',
            'mixed',
        );
    }

    public function allowed_cleanup_sensitivities() {
        return array(
            'conservative',
            'balanced',
            'advanced',
            'manual_only',
        );
    }

    public function allowed_protection_preferences() {
        return array(
            'seo',
            'builder',
            'custom_fields',
            'orders',
            'customers',
            'analytics',
            'arn_files',
        );
    }

    public function allowed_automation_preferences() {
        return array(
            'manual_only',
            'preview_required',
            'safe_items_only',
            'approval_required',
        );
    }

    /**
     * The label shown for an option value of the Setup Wizard form (site type,
     * cleanup policy, automation preference, protected data).
     */
    public function option_label($value) {
        $labels = array(
            'woocommerce' => __('WooCommerce', 'arn-smart-cleanup-and-recovery'),
            'lms' => __('LMS', 'arn-smart-cleanup-and-recovery'),
            'seo' => __('SEO', 'arn-smart-cleanup-and-recovery'),
            'arn_files' => __('ARN files', 'arn-smart-cleanup-and-recovery'),
            'manual_only' => __('Manual only', 'arn-smart-cleanup-and-recovery'),
            'preview_required' => __('Preview required', 'arn-smart-cleanup-and-recovery'),
            'safe_items_only' => __('Safe items only', 'arn-smart-cleanup-and-recovery'),
            'approval_required' => __('Approval required', 'arn-smart-cleanup-and-recovery'),
            'custom_fields' => __('Custom fields', 'arn-smart-cleanup-and-recovery'),
        );

        return $labels[$value] ?? ucfirst(str_replace('_', ' ', (string) $value));
    }
}
