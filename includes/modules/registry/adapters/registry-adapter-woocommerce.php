<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Registry_Adapter_WooCommerce extends ARNSMTCLARC_Abstract_Registry_Adapter {

    public function get_id() {
        return 'woocommerce';
    }

    public function get_label() {
        return __('WooCommerce', 'arn-smart-cleanup-and-recovery');
    }

    public function is_active() {
        return class_exists('WooCommerce') || function_exists('WC') || defined('WC_VERSION');
    }

    public function get_protected_meta_keys() {
        return array(
            '_sku', '_price', '_regular_price', '_sale_price', '_sale_price_dates_from', '_sale_price_dates_to',
            '_stock', '_stock_status', '_manage_stock', '_backorders', '_low_stock_amount', '_sold_individually',
            '_product_version', '_product_type', '_product_attributes', '_default_attributes', '_variation_description',
            '_virtual', '_downloadable', '_download_limit', '_download_expiry', '_downloadable_files',
            '_weight', '_length', '_width', '_height', '_tax_status', '_tax_class',
            '_product_image_gallery', '_thumbnail_id', '_children', '_upsell_ids', '_crosssell_ids', '_purchase_note', '_product_url', '_button_text', '_variation_id', '_parent_id',
            '_billing_*', '_shipping_*', '_order_*', '_payment_*', '_transaction_id', '_customer_user', '_customer_ip_address', '_download_permissions_granted', '_recorded_sales',
            '_customer_user_agent', '_cart_discount', '_cart_discount_tax', '_order_currency', '_order_total', '_refund_amount'
        );
    }

    public function get_protected_option_keys() {
        return array('woocommerce_*', 'wc_*', '_wc_*');
    }

    public function get_protected_tables() {
        global $wpdb;
        return array(
            $wpdb->prefix . 'woocommerce_order_items',
            $wpdb->prefix . 'woocommerce_order_itemmeta',
            $wpdb->prefix . 'wc_orders',
            $wpdb->prefix . 'wc_order_addresses',
            $wpdb->prefix . 'wc_order_operational_data',
            $wpdb->prefix . 'wc_customer_lookup',
            $wpdb->prefix . 'wc_order_stats',
            $wpdb->prefix . 'wc_order_product_lookup',
            $wpdb->prefix . 'wc_product_meta_lookup',
            $wpdb->prefix . 'wc_product_attributes_lookup',
            $wpdb->prefix . 'wc_reserved_stock',
            $wpdb->prefix . 'wc_download_log',
            $wpdb->prefix . 'woocommerce_downloadable_product_permissions',
            $wpdb->prefix . 'woocommerce_sessions',
        );
    }

    public function get_safe_option_keys() {
        return array('_transient_wc_*', '_site_transient_wc_*', '_transient_timeout_wc_*', '_site_transient_timeout_wc_*');
    }

    public function get_cache_patterns() {
        return array('wc_cache_*', 'wc_session_*', '_transient_wc_*', '_site_transient_wc_*');
    }

    public function get_safe_cleanup_patterns() {
        return array('_transient_wc_*', '_site_transient_wc_*', '_transient_timeout_wc_*', '_site_transient_timeout_wc_*', 'wc_session_*');
    }

    public function get_relation_keys() {
        return array('_children', '_upsell_ids', '_crosssell_ids', '_product_image_gallery', '_downloadable_files', '_default_attributes', '_product_attributes', 'post_parent', 'order_id', 'customer_id', 'product_id', 'variation_id', 'permission_id', 'download_id', 'coupon_id', 'shipping_class_id', 'attribute_taxonomy_id');
    }
}
