<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Assets_Manager {

    public function enqueue_admin_assets($hook_suffix) {
        if (!ARNSMTCLARC_Admin_Router::is_arnsmtclarc_screen($hook_suffix)) {
            return;
        }

        wp_enqueue_style(
            'arnsmtclarc-admin',
            ARNSMTCLARC_URL . 'assets/css/admin.css',
            array(),
            ARNSMTCLARC_VERSION
        );

        wp_enqueue_script(
            'arnsmtclarc-admin',
            ARNSMTCLARC_URL . 'assets/js/admin.js',
            array('jquery'),
            ARNSMTCLARC_VERSION,
            true
        );

        wp_localize_script('arnsmtclarc-admin', 'ARNSMTCLARCAdmin', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('arnsmtclarc_admin_nonce'),
            // Base URL admin.js uses to build icon <img> src's for the JS-side
            // card renderer (same directory arnsmtclarc_icon() reads from).
            'assetsUrl' => ARNSMTCLARC_URL . 'assets/svg/',
            // Setup Wizard's Results step needs these labels client-side too:
            // run_environment_detection doesn't reload the page, so the profile
            // only ever exists in the AJAX response - PHP can't render it there.
            'i18n'    => array(
                'siteType'       => __('Site Type', 'arn-smart-cleanup-and-recovery'),
                'riskLevel'      => __('Risk Level', 'arn-smart-cleanup-and-recovery'),
                'batchProfile'   => __('Batch Profile', 'arn-smart-cleanup-and-recovery'),
                'activeLayers'   => __('Active Layers', 'arn-smart-cleanup-and-recovery'),
                'protectedData'  => __('Protected Data', 'arn-smart-cleanup-and-recovery'),
                'disabledLayers' => __('Disabled layers', 'arn-smart-cleanup-and-recovery'),
                'none'           => __('None', 'arn-smart-cleanup-and-recovery'),
                // Generic Cancel/Continue for admin.js's confirm modal - the
                // triggering button's own label already says what will happen.
                'cancel'         => __('Cancel', 'arn-smart-cleanup-and-recovery'),
                'continue'       => __('Continue', 'arn-smart-cleanup-and-recovery'),
            ),
        ));

        wp_enqueue_script(
            'arnsmtclarc-admin-import',
            ARNSMTCLARC_URL . 'assets/js/admin-import.js',
            array('jquery', 'arnsmtclarc-admin'),
            ARNSMTCLARC_VERSION,
            true
        );
    }
}
