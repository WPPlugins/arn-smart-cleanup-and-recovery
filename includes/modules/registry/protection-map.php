<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Protection_Map {

    private $snapshot;
    private $maps;

    public function __construct(array $snapshot = array()) {
        $this->snapshot = $snapshot;
        $this->maps = $this->build_maps($snapshot);
    }

    public static function from_snapshot(array $snapshot) {
        return new self($snapshot);
    }

    public function all() {
        return $this->maps;
    }

    public function evaluate(array $item) {
        $matches = array();
        $value_pool = $this->item_value_pool($item);

        foreach ($this->maps['entries'] as $entry) {
            if (!$this->entry_matches($entry, $value_pool)) {
                continue;
            }

            $matches[] = array(
                'adapter' => $entry['adapter'],
                'label' => $entry['label'],
                'map' => $entry['map'],
                'pattern' => $entry['pattern'],
                'risk' => $entry['risk'],
                'cleanup_allowed' => !empty($entry['cleanup_allowed']),
                'message' => $this->message_for_entry($entry),
            );
        }

        $risk = $this->resolve_risk($matches);

        return array(
            'matched' => !empty($matches),
            'risk' => $risk,
            'can_delete' => $risk === 'safe',
            'is_protected' => $risk === 'protected',
            'matches' => $matches,
        );
    }

    public function can_delete(array $item) {
        $evaluation = $this->evaluate($item);
        return !empty($evaluation['can_delete']);
    }

    public function is_protected(array $item) {
        $evaluation = $this->evaluate($item);
        return !empty($evaluation['is_protected']);
    }

    public function risk_level(array $item) {
        $evaluation = $this->evaluate($item);
        return sanitize_key($evaluation['risk'] ?? 'unknown');
    }

    public function decision(array $item) {
        $evaluation = $this->evaluate($item);
        return array(
            'can_delete' => !empty($evaluation['can_delete']),
            'is_protected' => !empty($evaluation['is_protected']),
            'risk_level' => sanitize_key($evaluation['risk'] ?? 'unknown'),
            'matched' => !empty($evaluation['matched']),
            'matches' => isset($evaluation['matches']) && is_array($evaluation['matches']) ? $evaluation['matches'] : array(),
        );
    }

    private function build_maps(array $snapshot) {
        $maps = array(
            'version' => sanitize_text_field($snapshot['version'] ?? 'dev'),
            'generated_at' => current_time('mysql'),
            'active_adapters' => isset($snapshot['active_adapters']) && is_array($snapshot['active_adapters']) ? array_values($snapshot['active_adapters']) : array(),
            'by_adapter' => array(),
            'entries' => array(),
            'protected_meta' => array(),
            'protected_tables' => array(),
            'safe_options' => array(),
            'cache_patterns' => array(),
            'generated_files' => array(),
        );

        $adapters = isset($snapshot['adapters']) && is_array($snapshot['adapters']) ? $snapshot['adapters'] : array();

        foreach ($adapters as $adapter_id => $adapter) {
            $active = !empty($adapter['active']);
            $label = sanitize_text_field($adapter['label'] ?? $adapter_id);

            $adapter_map = array(
                'id' => sanitize_key($adapter_id),
                'label' => $label,
                'active' => $active,
                'protected_meta' => $this->values($adapter, 'protected_meta_keys'),
                'protected_options' => $this->values($adapter, 'protected_option_keys'),
                'protected_tables' => $this->values($adapter, 'protected_tables'),
                'safe_options' => $this->values($adapter, 'safe_option_keys'),
                'cache_patterns' => $this->values($adapter, 'cache_patterns'),
                'generated_files' => $this->values($adapter, 'generated_file_patterns'),
                'safe_cleanup_patterns' => $this->values($adapter, 'safe_cleanup_patterns'),
                'relation_keys' => $this->values($adapter, 'relation_keys'),
            );

            $maps['by_adapter'][$adapter_id] = $adapter_map;

            if (!$active) {
                continue;
            }

            $this->add_entries($maps, $adapter_id, $label, 'protected_meta', $adapter_map['protected_meta'], 'protected', false, array('meta_key', 'item_key', 'title'));
            $this->add_entries($maps, $adapter_id, $label, 'protected_option', $adapter_map['protected_options'], 'protected', false, array('option_name', 'item_key', 'title'));
            $this->add_entries($maps, $adapter_id, $label, 'protected_table', $adapter_map['protected_tables'], 'protected', false, array('table', 'table_name', 'item_key', 'title'));
            $this->add_entries($maps, $adapter_id, $label, 'safe_option', $adapter_map['safe_options'], 'safe', true, array('option_name', 'item_key', 'title'));
            $this->add_entries($maps, $adapter_id, $label, 'cache_pattern', $adapter_map['cache_patterns'], 'safe', true, array('option_name', 'path', 'item_key', 'title'));
            $this->add_entries($maps, $adapter_id, $label, 'generated_file', $adapter_map['generated_files'], 'needs_review', false, array('path', 'file', 'item_key', 'title'));
            $this->add_entries($maps, $adapter_id, $label, 'safe_cleanup', $adapter_map['safe_cleanup_patterns'], 'safe', true, array('option_name', 'path', 'item_key', 'title', 'cleanup_mode', 'item_type'));

            $maps['protected_meta'] = array_merge($maps['protected_meta'], $adapter_map['protected_meta']);
            $maps['protected_tables'] = array_merge($maps['protected_tables'], $adapter_map['protected_tables']);
            $maps['safe_options'] = array_merge($maps['safe_options'], $adapter_map['safe_options']);
            $maps['cache_patterns'] = array_merge($maps['cache_patterns'], $adapter_map['cache_patterns']);
            $maps['generated_files'] = array_merge($maps['generated_files'], $adapter_map['generated_files']);
        }

        $this->add_global_false_positive_guards($maps);

        $arn_meta = ARNSMTCLARC_ARN_Registry::flatten_map(ARNSMTCLARC_ARN_Registry::protected_meta_keys(), true);
        $arn_options = ARNSMTCLARC_ARN_Registry::flatten_map(ARNSMTCLARC_ARN_Registry::protected_option_keys(), true);
        $arn_cache = ARNSMTCLARC_ARN_Registry::flatten_map(ARNSMTCLARC_ARN_Registry::safe_cache_patterns(), true);
        $arn_tables = ARNSMTCLARC_ARN_Registry::flatten_map(ARNSMTCLARC_ARN_Registry::custom_tables(), true);
        $arn_table_awareness = ARNSMTCLARC_ARN_Registry::table_awareness_snapshot(false);
        $arn_known_tables = isset($arn_table_awareness['known_tables']) && is_array($arn_table_awareness['known_tables']) ? $arn_table_awareness['known_tables'] : array();
        $arn_review_tables = isset($arn_table_awareness['review_only_tables']) && is_array($arn_table_awareness['review_only_tables']) ? $arn_table_awareness['review_only_tables'] : array();
        $arn_protected_tables = isset($arn_table_awareness['protected_tables']) && is_array($arn_table_awareness['protected_tables']) ? $arn_table_awareness['protected_tables'] : array();
        $arn_markers = ARNSMTCLARC_ARN_Registry::flatten_map(ARNSMTCLARC_ARN_Registry::generated_markers(), true);

        $this->add_entries($maps, 'arn_ecosystem', __('ARN Ecosystem', 'arn-smart-cleanup-and-recovery'), 'arn_protected_meta', $arn_meta, 'protected', false, array('meta_key', 'item_key', 'title'));
        $this->add_entries($maps, 'arn_ecosystem', __('ARN Ecosystem', 'arn-smart-cleanup-and-recovery'), 'arn_protected_option', $arn_options, 'protected', false, array('option_name', 'item_key', 'title'));
        $this->add_entries($maps, 'arn_ecosystem', __('ARN Ecosystem', 'arn-smart-cleanup-and-recovery'), 'arn_protected_table', array_merge($arn_tables, $arn_protected_tables), 'protected', false, array('table', 'table_name', 'item_key', 'title'));
        $this->add_entries($maps, 'arn_ecosystem', __('ARN Ecosystem', 'arn-smart-cleanup-and-recovery'), 'arn_review_table', $arn_review_tables, 'needs_review', false, array('table', 'table_name', 'item_key', 'title'));
        $this->add_entries($maps, 'arn_ecosystem', __('ARN Ecosystem', 'arn-smart-cleanup-and-recovery'), 'arn_known_table', $arn_known_tables, 'needs_review', false, array('table', 'table_name', 'item_key', 'title'));
        $this->add_entries($maps, 'arn_ecosystem', __('ARN Ecosystem', 'arn-smart-cleanup-and-recovery'), 'arn_runtime_cache', $arn_cache, 'safe', true, array('option_name', 'item_key', 'title', 'cleanup_mode', 'item_type'));
        $this->add_entries($maps, 'arn_ecosystem', __('ARN Ecosystem', 'arn-smart-cleanup-and-recovery'), 'arn_generated_marker', $arn_markers, 'needs_review', false, array('meta_key', 'option_name', 'item_key', 'title', 'cleanup_mode', 'item_type'));

        $maps['protected_meta'] = array_merge($maps['protected_meta'], $arn_meta);
        $maps['protected_tables'] = array_merge($maps['protected_tables'], $arn_tables, $arn_known_tables);
        $maps['safe_options'] = array_merge($maps['safe_options'], $arn_cache);
        $maps['cache_patterns'] = array_merge($maps['cache_patterns'], $arn_cache);

        foreach (ARNSMTCLARC_ARN_Registry::protected_paths() as $path_definition) {
            $path = isset($path_definition['path']) ? rtrim(ltrim(str_replace('\\', '/', (string) $path_definition['path']), '/'), '/') . '/*' : '';

            if ($path === '') {
                continue;
            }

            $label = isset($path_definition['label']) ? sanitize_text_field($path_definition['label']) : __('ARN ecosystem', 'arn-smart-cleanup-and-recovery');
            $maps['entries'][] = array(
                'adapter' => 'arn_ecosystem',
                'label' => $label,
                'map' => 'protected_path',
                'pattern' => $path,
                'risk' => 'protected',
                'cleanup_allowed' => false,
                'fields' => array('path', 'file', 'item_key', 'title'),
                'reason' => isset($path_definition['reason']) ? sanitize_text_field($path_definition['reason']) : '',
            );
            $maps['generated_files'][] = $path;
        }

        foreach (array('protected_meta', 'protected_tables', 'safe_options', 'cache_patterns', 'generated_files') as $key) {
            $maps[$key] = array_values(array_unique(array_filter($maps[$key])));
        }

        return $maps;
    }

    private function add_global_false_positive_guards(array &$maps) {
        global $wpdb;

        $prefix = isset($wpdb->prefix) ? $wpdb->prefix : '';
        $protected_tables = array(
            $prefix . 'actionscheduler_*',
            $prefix . 'wc_*',
            $prefix . 'woocommerce_*',
            $prefix . 'arnsmtclarc_*',
            $prefix . 'arn_webpix_*',
            $prefix . 'arnwebpix_*',
            $prefix . 'arn_linkix_*',
            $prefix . 'arnlinkix_*',
            $prefix . 'arn_clonex_*',
            $prefix . 'arnclonex_*',
            $prefix . 'rank_math_*',
            $prefix . 'yoast_*',
            $prefix . 'icl_*',
            $prefix . 'wpml_*'
        );

        $protected_options = array(
            'action_scheduler_%', 'schema-ActionSchedulerStore',
            'woocommerce_*', 'wc_*', '_wc_*',
            'rank_math_*', 'wpseo_*', 'yoast_*',
            'elementor_*', '_elementor_*',
            'arnsmtclarc_*', 'arn_webpix_*', 'arnwebpix_*', 'arn_linkix_*', 'arnlinkix_*', 'arn_clonex_*', 'arnclonex_*'
        );

        $protected_meta = array(
            '_elementor_*', '_wpb_*', '_yoast_*', '_wpseo_*', 'rank_math_*',
            '_acf_*', '_pods_*', '_wc_*', '_woocommerce_*',
            '_arnsmtclarc_*', '_arn_webpix_*', '_arnwebpix_*', '_arn_linkix_*', '_arnlinkix_*', '_arn_clonex_*', '_arnclonex_*'
        );

        $this->add_entries($maps, 'false_positive_guard', __('False Positive Guard', 'arn-smart-cleanup-and-recovery'), 'protected_table', $protected_tables, 'protected', false, array('table', 'table_name', 'item_key', 'title'));
        $this->add_entries($maps, 'false_positive_guard', __('False Positive Guard', 'arn-smart-cleanup-and-recovery'), 'protected_option', $protected_options, 'protected', false, array('option_name', 'item_key', 'title'));
        $this->add_entries($maps, 'false_positive_guard', __('False Positive Guard', 'arn-smart-cleanup-and-recovery'), 'protected_meta', $protected_meta, 'protected', false, array('meta_key', 'item_key', 'title'));

        $maps['protected_tables'] = array_merge($maps['protected_tables'], $protected_tables);
        $maps['protected_meta'] = array_merge($maps['protected_meta'], $protected_meta);
    }

    private function values(array $adapter, $key) {
        return isset($adapter[$key]) && is_array($adapter[$key]) ? array_values(array_filter($adapter[$key])) : array();
    }

    private function add_entries(array &$maps, $adapter_id, $label, $map, array $patterns, $risk, $cleanup_allowed, array $fields) {
        foreach ($patterns as $pattern) {
            $maps['entries'][] = array(
                'adapter' => sanitize_key($adapter_id),
                'label' => $label,
                'map' => sanitize_key($map),
                'pattern' => (string) $pattern,
                'risk' => sanitize_key($risk),
                'cleanup_allowed' => (bool) $cleanup_allowed,
                'fields' => $fields,
            );
        }
    }

    private function item_value_pool(array $item) {
        $pool = array();
        foreach (array('meta_key', 'option_name', 'item_key', 'title', 'path', 'file', 'table', 'table_name', 'cleanup_mode', 'item_type') as $field) {
            if (isset($item[$field]) && $item[$field] !== '') {
                $pool[$field] = strtolower((string) $item[$field]);
            }
        }
        return $pool;
    }

    private function entry_matches(array $entry, array $pool) {
        $fields = isset($entry['fields']) && is_array($entry['fields']) ? $entry['fields'] : array_keys($pool);
        $pattern = strtolower((string) ($entry['pattern'] ?? ''));

        if ($pattern === '') {
            return false;
        }

        foreach ($fields as $field) {
            if (!isset($pool[$field])) {
                continue;
            }

            if ($this->matches_pattern($pool[$field], $pattern)) {
                return true;
            }
        }

        return false;
    }

    private function matches_pattern($value, $pattern) {
        $value = strtolower((string) $value);
        $pattern = strtolower((string) $pattern);

        if ($value === '' || $pattern === '') {
            return false;
        }

        if (strpos($pattern, '*') !== false) {
            $regex = '/^' . str_replace('\\*', '.*', preg_quote($pattern, '/')) . '$/';
            return (bool) preg_match($regex, $value);
        }

        return $value === $pattern || strpos($value, $pattern) !== false;
    }

    private function resolve_risk(array $matches) {
        foreach ($matches as $match) {
            if (($match['risk'] ?? '') === 'protected') {
                return 'protected';
            }
        }

        foreach ($matches as $match) {
            if (($match['risk'] ?? '') === 'needs_review') {
                return 'needs_review';
            }
        }

        foreach ($matches as $match) {
            if (($match['risk'] ?? '') === 'safe') {
                return 'safe';
            }
        }

        return 'unknown';
    }

    private function message_for_entry(array $entry) {
        $label = sanitize_text_field($entry['label'] ?? __('Registry adapter', 'arn-smart-cleanup-and-recovery'));
        $map = sanitize_key($entry['map'] ?? '');

        if ($map === 'protected_path' && !empty($entry['reason'])) {
            return sanitize_text_field($entry['reason']);
        }

        if ($map === 'arn_known_table' || $map === 'arn_review_table') {
            return sprintf(__('%s recognizes this as an ARN-managed table. It is not an unknown residue table and requires manual review.', 'arn-smart-cleanup-and-recovery'), $label);
        }

        if (strpos($map, 'protected') === 0) {
            return sprintf(__('%s protects this data through the registry protection map.', 'arn-smart-cleanup-and-recovery'), $label);
        }

        if ($map === 'generated_file') {
            return sprintf(__('%s generated file pattern matched. Manual review is required before removal.', 'arn-smart-cleanup-and-recovery'), $label);
        }

        return sprintf(__('%s marks this data as a safe cleanup candidate.', 'arn-smart-cleanup-and-recovery'), $label);
    }
}
