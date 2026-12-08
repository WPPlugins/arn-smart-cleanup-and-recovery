<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Registry adapter for marketplace/vendor WooCommerce extensions.
 */
class ARNSMTCLARC_Registry_Adapter_WooCommerce_Marketplace extends ARNSMTCLARC_Abstract_Registry_Adapter {

    public function get_id() {
        return 'woocommerce_marketplace';
    }

    public function get_label() {
        return __('WooCommerce Marketplace / Vendor Data', 'arn-smart-cleanup-and-recovery');
    }

    public function is_active() {
        return class_exists('WeDevs_Dokan') || defined('DOKAN_PLUGIN_VERSION') || class_exists('WCFM') || defined('WCFM_VERSION') || class_exists('WCMp') || defined('WCMp_PLUGIN_VERSION');
    }

    public function get_protected_meta_keys() {
        return array(
            'dokan_*', '_dokan_*', 'wcfm_*', '_wcfm_*', 'wcmp_*', '_wcmp_*',
            '_vendor_*', 'vendor_*', '_commission_*', 'commission_*', '_store_*', 'store_*',
            '_withdraw_*', 'withdraw_*', '_seller_*', 'seller_*'
        );
    }

    public function get_protected_option_keys() {
        return array('dokan_*', 'wcfm_*', 'wcmp_*', 'woocommerce_dokan_*', 'woocommerce_wcfm_*');
    }

    public function get_protected_tables() {
        global $wpdb;
        return array(
            $wpdb->prefix . 'dokan_orders',
            $wpdb->prefix . 'dokan_withdraw',
            $wpdb->prefix . 'dokan_vendor_balance',
            $wpdb->prefix . 'wcfm_marketplace_orders',
            $wpdb->prefix . 'wcfm_marketplace_vendor_ledger',
            $wpdb->prefix . 'wcmp_vendor_orders',
        );
    }

    public function get_relation_keys() {
        return array('vendor_id', 'seller_id', 'commission_id', 'withdraw_id', 'store_id', 'vendor_order_id');
    }
}
