<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Deliberately protects subscription/payment lifecycle data. Cleanup and Recovery can
 * report stale or inconsistent references, but it must not auto-delete
 * subscription, renewal, token, or scheduled payment data.
 */
class ARNSMTCLARC_Registry_Adapter_WooCommerce_Subscriptions extends ARNSMTCLARC_Abstract_Registry_Adapter {

    public function get_id() {
        return 'woocommerce_subscriptions';
    }

    public function get_label() {
        return __('WooCommerce Subscriptions', 'arn-smart-cleanup-and-recovery');
    }

    public function is_active() {
        global $wpdb;
        $table = isset($wpdb) ? $wpdb->prefix . 'actionscheduler_actions' : '';
        $has_table = $table ? ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) : false;
        return class_exists('WC_Subscriptions') || function_exists('wcs_get_subscriptions') || $has_table;
    }

    public function get_protected_meta_keys() {
        return array(
            '_subscription_*', '_schedule_*', '_trial_*', '_billing_period', '_billing_interval',
            '_requires_manual_renewal', '_suspension_count', '_cancelled_email_sent',
            '_payment_method', '_payment_method_title', '_payment_tokens', '_renewal_*',
            '_subscription_renewal', '_subscription_resubscribe', '_subscription_switch',
            '_wcs_*', '_stripe_*', '_paypal_*', '_square_*'
        );
    }

    public function get_protected_option_keys() {
        return array('woocommerce_subscriptions*', 'wcs_*', 'woocommerce_subscriptions_%');
    }

    public function get_protected_tables() {
        global $wpdb;
        return array(
            $wpdb->prefix . 'actionscheduler_actions',
            $wpdb->prefix . 'actionscheduler_claims',
            $wpdb->prefix . 'actionscheduler_groups',
            $wpdb->prefix . 'actionscheduler_logs',
            $wpdb->prefix . 'wc_orders',
            $wpdb->prefix . 'wc_order_operational_data',
        );
    }

    public function get_relation_keys() {
        return array('subscription_id', 'renewal_order_id', 'parent_order_id', 'payment_token_id', 'scheduled_action_id', 'customer_id');
    }
}
