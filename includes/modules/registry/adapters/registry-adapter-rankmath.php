<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Registry_Adapter_RankMath extends ARNSMTCLARC_Abstract_Registry_Adapter {
    public function get_id() { return 'rankmath'; }
    public function get_label() { return __('Rank Math', 'arn-smart-cleanup-and-recovery'); }
    public function is_active() { return defined('RANK_MATH_VERSION') || class_exists('RankMath') || class_exists('RankMath\Runner'); }
    public function get_protected_meta_keys() { return array('rank_math_*', 'rank_math_schema_*', 'rank_math_robots', 'rank_math_internal_links_processed'); }
    public function get_protected_option_keys() { return array('rank_math_*'); }
    public function get_protected_tables() { global $wpdb; return array($wpdb->prefix . 'rank_math_analytics_gsc', $wpdb->prefix . 'rank_math_analytics_inspections', $wpdb->prefix . 'rank_math_analytics_keyword_manager', $wpdb->prefix . 'rank_math_internal_links', $wpdb->prefix . 'rank_math_internal_meta'); }
    public function get_safe_option_keys() { return array('_transient_rank_math_*', '_site_transient_rank_math_*'); }
    public function get_cache_patterns() { return array('_transient_rank_math_*', '_site_transient_rank_math_*', 'rank_math/cache/*'); }
    public function get_safe_cleanup_patterns() { return array('_transient_rank_math_*', '_site_transient_rank_math_*'); }
    public function get_relation_keys() { return array('rank_math_schema_*', 'rank_math_focus_keyword', 'rank_math_description', 'rank_math_title', 'rank_math_canonical_url', 'rank_math_primary_*', 'rank_math_pillar_content', 'rank_math_internal_links_processed'); }
}
