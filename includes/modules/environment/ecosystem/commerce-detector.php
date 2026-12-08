<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Commerce_Detector {

    public function detect() {
        return array(
            'woocommerce'    => $this->is_plugin_active('woocommerce/woocommerce.php'),
            'subscriptions'  => $this->is_plugin_active('woocommerce-subscriptions/woocommerce-subscriptions.php'),
            'dokan'          => $this->is_plugin_active('dokan-lite/dokan.php') || $this->is_plugin_active('dokan-pro/dokan-pro.php'),
            'wcfm'           => $this->is_plugin_active('wc-multivendor-marketplace/wc-multivendor-marketplace.php'),
            'marketplace'    => $this->is_marketplace_detected(),
        );
    }

    private function is_plugin_active($plugin_file) {
        if (!function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        return is_plugin_active($plugin_file);
    }

    private function is_marketplace_detected() {
        return $this->is_plugin_active('dokan-lite/dokan.php')
            || $this->is_plugin_active('dokan-pro/dokan-pro.php')
            || $this->is_plugin_active('wc-multivendor-marketplace/wc-multivendor-marketplace.php');
    }
}
