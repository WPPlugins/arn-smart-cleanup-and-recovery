<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Registry_Manager {

    private $adapters = array();

    public function __construct() {
        $this->register_default_adapters();
    }

    public function register_adapter(ARNSMTCLARC_Registry_Adapter_Interface $adapter) {
        $this->adapters[$adapter->get_id()] = $adapter;
    }

    public function get_adapters($active_only = false) {
        if (!$active_only) {
            return $this->adapters;
        }

        return array_filter($this->adapters, function ($adapter) {
            return $adapter instanceof ARNSMTCLARC_Registry_Adapter_Interface && $adapter->is_active();
        });
    }

    public function build_snapshot() {
        $snapshot = array(
            'version' => defined('ARNSMTCLARC_VERSION') ? ARNSMTCLARC_VERSION : 'dev',
            'active_adapters' => array(),
            'adapters' => array(),
            'protected_meta_keys' => array(),
            'protected_option_keys' => array(),
            'protected_tables' => array(),
            'safe_cleanup_patterns' => array(),
            'safe_option_keys' => array(),
            'cache_patterns' => array(),
            'generated_file_patterns' => array(),
            'relation_keys' => array(),
            'protection_maps' => array(),
            'arn_registry' => ARNSMTCLARC_ARN_Registry::detect(),
            'arn_adapter_discovery' => array(),
            'arn_awareness' => ARNSMTCLARC_ARN_Registry::awareness_snapshot(),
            'arn_table_awareness' => ARNSMTCLARC_ARN_Registry::table_awareness_snapshot(false),
        );

        foreach ($this->get_adapters(false) as $adapter) {
            $active = (bool) $adapter->is_active();
            $id = $adapter->get_id();

            $snapshot['adapters'][$id] = array(
                'id' => $id,
                'label' => $adapter->get_label(),
                'active' => $active,
                'protected_meta_keys' => array_values($adapter->get_protected_meta_keys()),
                'protected_option_keys' => array_values($adapter->get_protected_option_keys()),
                'protected_tables' => array_values($adapter->get_protected_tables()),
                'safe_cleanup_patterns' => array_values($adapter->get_safe_cleanup_patterns()),
                'safe_option_keys' => array_values($adapter->get_safe_option_keys()),
                'cache_patterns' => array_values($adapter->get_cache_patterns()),
                'generated_file_patterns' => array_values($adapter->get_generated_file_patterns()),
                'relation_keys' => array_values($adapter->get_relation_keys()),
                'ecosystem_family' => in_array($id, array('webpix', 'linkix', 'clonex'), true) ? 'arn' : 'external',
            );

            if (in_array($id, array('webpix', 'linkix', 'clonex'), true)) {
                $snapshot['arn_adapter_discovery'][$id] = array(
                    'adapter_id' => $id,
                    'label' => $adapter->get_label(),
                    'registered' => true,
                    'active' => $active,
                    'product_state' => $snapshot['arn_registry']['products'][$id] ?? array(),
                );
            }

            if (!$active) {
                continue;
            }

            $snapshot['active_adapters'][] = $id;
            $snapshot['protected_meta_keys'] = array_merge($snapshot['protected_meta_keys'], $adapter->get_protected_meta_keys());
            $snapshot['protected_option_keys'] = array_merge($snapshot['protected_option_keys'], $adapter->get_protected_option_keys());
            $snapshot['protected_tables'] = array_merge($snapshot['protected_tables'], $adapter->get_protected_tables());
            $snapshot['safe_cleanup_patterns'] = array_merge($snapshot['safe_cleanup_patterns'], $adapter->get_safe_cleanup_patterns());
            $snapshot['safe_option_keys'] = array_merge($snapshot['safe_option_keys'], $adapter->get_safe_option_keys());
            $snapshot['cache_patterns'] = array_merge($snapshot['cache_patterns'], $adapter->get_cache_patterns());
            $snapshot['generated_file_patterns'] = array_merge($snapshot['generated_file_patterns'], $adapter->get_generated_file_patterns());
            $snapshot['relation_keys'] = array_merge($snapshot['relation_keys'], $adapter->get_relation_keys());
        }

        if (!empty($snapshot['arn_table_awareness']['known_tables']) && is_array($snapshot['arn_table_awareness']['known_tables'])) {
            $snapshot['protected_tables'] = array_merge($snapshot['protected_tables'], $snapshot['arn_table_awareness']['known_tables']);
        }

        foreach (array('protected_meta_keys', 'protected_option_keys', 'protected_tables', 'safe_cleanup_patterns', 'safe_option_keys', 'cache_patterns', 'generated_file_patterns', 'relation_keys') as $key) {
            $snapshot[$key] = array_values(array_unique(array_filter($snapshot[$key])));
        }

        $snapshot['protection_maps'] = ARNSMTCLARC_Protection_Map::from_snapshot($snapshot)->all();

        ARNSMTCLARC_Registry_Store::save($snapshot);
        ARNSMTCLARC_Registry_Cache::set('snapshot', $snapshot);

        return $snapshot;
    }

    public function get_snapshot() {
        $cached = ARNSMTCLARC_Registry_Cache::get('snapshot');

        if (is_array($cached)) {
            return $cached;
        }

        $snapshot = ARNSMTCLARC_Registry_Store::get();

        if (empty($snapshot)) {
            $snapshot = $this->build_snapshot();
        }

        ARNSMTCLARC_Registry_Cache::set('snapshot', $snapshot);

        return $snapshot;
    }

    public function explain_item(array $item) {
        $matches = array();

        foreach ($this->get_adapters(true) as $adapter) {
            $match = $adapter->explain_match($item);

            if (!empty($match['matched'])) {
                $matches[] = $match;
            }
        }

        return array(
            'matched' => !empty($matches),
            'matches' => $matches,
            'risk' => $this->resolve_risk($matches),
        );
    }

    public function evaluate_item(array $item) {
        $snapshot = $this->get_snapshot();
        $map = ARNSMTCLARC_Protection_Map::from_snapshot($snapshot);

        $evaluation = $map->evaluate($item);
        if (!empty($evaluation['matched'])) {
            return $evaluation;
        }

        $explain = $this->explain_item($item);
        return array(
            'matched' => !empty($explain['matched']),
            'risk' => $explain['risk'],
            'can_delete' => $explain['risk'] === 'safe',
            'is_protected' => $explain['risk'] === 'protected',
            'matches' => $explain['matches'],
        );
    }

    public function can_delete(array $item) {
        $evaluation = $this->evaluate_item($item);
        return !empty($evaluation['can_delete']);
    }

    public function risk_level(array $item) {
        $evaluation = $this->evaluate_item($item);
        return sanitize_key($evaluation['risk'] ?? 'unknown');
    }

    public function is_protected(array $item) {
        $evaluation = $this->evaluate_item($item);
        return !empty($evaluation['is_protected']);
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

    private function register_default_adapters() {
        $classes = array(
            'ARNSMTCLARC_Registry_Adapter_WordPress_Core',
            'ARNSMTCLARC_Registry_Adapter_WooCommerce',
            'ARNSMTCLARC_Registry_Adapter_Elementor',
            'ARNSMTCLARC_Registry_Adapter_Divi',
            'ARNSMTCLARC_Registry_Adapter_WPBakery',
            'ARNSMTCLARC_Registry_Adapter_Yoast',
            'ARNSMTCLARC_Registry_Adapter_RankMath',
            'ARNSMTCLARC_Registry_Adapter_ACF',
            'ARNSMTCLARC_Registry_Adapter_Pods',
            'ARNSMTCLARC_Registry_Adapter_MetaBox',
            'ARNSMTCLARC_Registry_Adapter_WebPix',
            'ARNSMTCLARC_Registry_Adapter_Linkix',
            'ARNSMTCLARC_Registry_Adapter_Clonex',
            'ARNSMTCLARC_Registry_Adapter_WPML',
            'ARNSMTCLARC_Registry_Adapter_Polylang',
            'ARNSMTCLARC_Registry_Adapter_Block_Editor',
            'ARNSMTCLARC_Registry_Adapter_WooCommerce_Subscriptions',
            'ARNSMTCLARC_Registry_Adapter_WooCommerce_Marketplace',
        );

        foreach ($classes as $class) {
            $this->register_adapter(new $class());
        }
    }
}
