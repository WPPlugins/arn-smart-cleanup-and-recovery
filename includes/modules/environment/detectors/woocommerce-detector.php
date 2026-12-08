<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_WooCommerce_Detector {
    public function detect() {
        if (!class_exists('WooCommerce')) {
            return array(
                'enabled' => false,
            );
        }

        return array(
            'enabled' => true,
            'version' => defined('WC_VERSION') ? sanitize_text_field(WC_VERSION) : '',
            'products' => $this->count_posts('product'),
            'variations' => $this->count_posts('product_variation'),
            'orders' => $this->count_order_posts(),
            'coupons' => $this->count_posts('shop_coupon'),
            'downloadable_products' => $this->count_products_by_meta('_downloadable', 'yes'),
            'virtual_products' => $this->count_products_by_meta('_virtual', 'yes'),
        );
    }

    private function count_posts($post_type) {
        $counts = wp_count_posts($post_type);
        if (!$counts) {
            return 0;
        }

        $total = 0;
        foreach ((array) $counts as $count) {
            $total += (int) $count;
        }

        return $total;
    }

    private function count_order_posts() {
        $total = 0;
        foreach (array('shop_order', 'shop_order_refund') as $type) {
            $total += $this->count_posts($type);
        }
        return $total;
    }

    private function count_products_by_meta($key, $value) {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s",
            $key,
            $value
        ));
    }
}
