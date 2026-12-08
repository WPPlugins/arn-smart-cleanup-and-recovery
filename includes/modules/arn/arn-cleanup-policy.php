<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_ARN_Cleanup_Policy {

    public function evaluate(array $item, array $registry = array()) {
        $signals = $this->collect_signals($item);
        $systems = array();
        $rules = array();
        $messages = array();

        $path_match = $this->match_protected_path($item);
        if (!empty($path_match)) {
            $system = sanitize_key($path_match['owner'] ?? 'arn');
            $systems[$system] = true;
            $rules[] = 'generated_asset_protected';
            $messages[] = sanitize_text_field($path_match['reason'] ?? __('ARN generated assets are protected.', 'arn-smart-cleanup-and-recovery'));
        }

        $table_match = $this->match_table($item);
        if (!empty($table_match['matched'])) {
            $system = sanitize_key($table_match['product'] ?? $table_match['owner'] ?? 'arn');
            $systems[$system] = true;
            $policy = sanitize_key($table_match['cleanup_policy'] ?? 'protected');
            $rules[] = 'table_' . $policy;
            $messages[] = sanitize_text_field($table_match['message'] ?? __('ARN-managed table detected.', 'arn-smart-cleanup-and-recovery'));
        }

        $cache_match = $this->match_safe_cache($signals);
        if (!empty($cache_match)) {
            $system = sanitize_key($cache_match['system'] ?? 'arn');
            $systems[$system] = true;
            $rules[] = 'safe_runtime_cache';
            $messages[] = sprintf(
                __('%s marks this item as cleanup-safe runtime cache when preview and simulation approve it.', 'arn-smart-cleanup-and-recovery'),
                $this->label_for_system($system)
            );
        }

        $generated_match = $this->match_generated_marker($signals);
        if (!empty($generated_match)) {
            $system = sanitize_key($generated_match['system'] ?? 'arn');
            $systems[$system] = true;
            $rules[] = 'generated_marker_review';
            $messages[] = sprintf(
                __('%s generated marker detected. Relation-critical generated data is review-only.', 'arn-smart-cleanup-and-recovery'),
                $this->label_for_system($system)
            );
        }

        $registry_matches = isset($registry['matches']) && is_array($registry['matches']) ? $registry['matches'] : array();
        if (empty($registry_matches) && isset($registry['registry_matches']) && is_array($registry['registry_matches'])) {
            $registry_matches = $registry['registry_matches'];
        }

        foreach ($registry_matches as $match) {
            $adapter = sanitize_key($match['adapter'] ?? '');
            $map = sanitize_key($match['map'] ?? '');

            if (!in_array($adapter, array('webpix', 'linkix', 'clonex'), true)) {
                continue;
            }

            $systems[$adapter] = true;

            if ($map === 'safe_option' || $map === 'safe_cleanup' || $map === 'cache_pattern') {
                $rules[] = 'registry_safe_cache';
            } elseif ($map === 'generated_file') {
                $rules[] = 'generated_asset_protected';
            } elseif (strpos($map, 'protected') === 0) {
                $rules[] = 'registry_protected';
            }
        }

        $rules = array_values(array_unique(array_filter($rules)));
        $systems = array_values(array_keys($systems));
        $messages = array_values(array_unique(array_filter($messages)));
        $decision = $this->decision_from_rules($rules, $item, $table_match);

        if (empty($messages)) {
            if ($decision['matched']) {
                $messages[] = $decision['reason'];
            } else {
                $messages[] = __('No ARN cleanup policy matched this item.', 'arn-smart-cleanup-and-recovery');
            }
        }

        return array(
            'matched' => (bool) $decision['matched'],
            'allowed' => (bool) $decision['allowed'],
            'status' => sanitize_key($decision['status']),
            'risk' => sanitize_key($decision['risk']),
            'reason' => sanitize_text_field($decision['reason']),
            'systems' => $systems,
            'rules' => $rules,
            'messages' => $messages,
            'safe_cache' => in_array('safe_runtime_cache', $rules, true) || in_array('registry_safe_cache', $rules, true),
            'generated_asset' => in_array('generated_asset_protected', $rules, true),
            'review_only' => in_array('generated_marker_review', $rules, true) || in_array('table_review_only', $rules, true),
            'table_match' => $table_match,
            'signals' => array_slice($signals, 0, 20),
        );
    }

    public function can_cleanup(array $item, array $registry = array()) {
        $decision = $this->evaluate($item, $registry);
        return !empty($decision['allowed']);
    }

    public function snapshot() {
        return array(
            'engine' => 'arn_cleanup_policy',
            'rules' => array(
                'generated_assets' => 'protected',
                'runtime_cache' => 'safe_when_matched_and_simulated',
                'generated_markers' => 'needs_review',
                'protected_tables' => 'protected',
                'review_tables' => 'needs_review',
                'unknown_arn_data' => 'needs_review',
            ),
            'systems' => array('webpix', 'linkix', 'clonex'),
            'safe_cache_patterns' => ARNSMTCLARC_ARN_Registry::safe_cache_patterns(),
            'generated_markers' => ARNSMTCLARC_ARN_Registry::generated_markers(),
            'protected_paths' => ARNSMTCLARC_ARN_Registry::protected_paths(),
        );
    }

    private function decision_from_rules(array $rules, array $item, array $table_match = array()) {
        if (empty($rules)) {
            return array(
                'matched' => false,
                'allowed' => false,
                'status' => 'not_arn_managed',
                'risk' => 'unknown',
                'reason' => __('No ARN cleanup policy matched this item.', 'arn-smart-cleanup-and-recovery'),
            );
        }

        if (in_array('generated_asset_protected', $rules, true) || in_array('registry_protected', $rules, true) || in_array('table_protected', $rules, true)) {
            return array(
                'matched' => true,
                'allowed' => false,
                'status' => 'protected',
                'risk' => 'protected',
                'reason' => __('ARN generated assets, protected maps, and relation-critical records are blocked from cleanup.', 'arn-smart-cleanup-and-recovery'),
            );
        }

        if (in_array('generated_marker_review', $rules, true) || in_array('table_review_only', $rules, true)) {
            return array(
                'matched' => true,
                'allowed' => false,
                'status' => 'needs_review',
                'risk' => 'needs_review',
                'reason' => __('ARN relation-critical data requires manual review before cleanup.', 'arn-smart-cleanup-and-recovery'),
            );
        }

        if (in_array('safe_runtime_cache', $rules, true) || in_array('registry_safe_cache', $rules, true) || in_array('table_safe_cache', $rules, true)) {
            return array(
                'matched' => true,
                'allowed' => $this->preview_allows_cache_cleanup($item),
                'status' => $this->preview_allows_cache_cleanup($item) ? 'safe_cache' : 'preview_required',
                'risk' => $this->preview_allows_cache_cleanup($item) ? 'safe' : 'needs_review',
                'reason' => $this->preview_allows_cache_cleanup($item)
                    ? __('ARN runtime cache matched a cleanup-safe policy.', 'arn-smart-cleanup-and-recovery')
                    : __('ARN runtime cache is only cleanup-safe after preview/simulation approval.', 'arn-smart-cleanup-and-recovery'),
            );
        }

        return array(
            'matched' => true,
            'allowed' => false,
            'status' => 'needs_review',
            'risk' => 'needs_review',
            'reason' => __('ARN-managed data matched a policy but has no automatic cleanup rule.', 'arn-smart-cleanup-and-recovery'),
        );
    }

    private function preview_allows_cache_cleanup(array $item) {
        $classification = sanitize_key($item['safety_classification'] ?? '');
        $mode = sanitize_key($item['cleanup_mode'] ?? '');
        $type = sanitize_key($item['item_type'] ?? '');

        if (!empty($item['can_cleanup_later']) || $classification === 'safe_to_clean') {
            return true;
        }

        return in_array($type, array('expired_transient', 'wc_expired_transient'), true)
            || in_array($mode, array('arn_safe_cache_purge', 'transient_cleanup', 'wc_expired_transient_cleanup'), true);
    }

    private function match_protected_path(array $item) {
        foreach (array('path', 'file', 'filepath', 'relative_path', 'item_key') as $key) {
            if (empty($item[$key]) || is_array($item[$key])) {
                continue;
            }

            $match = ARNSMTCLARC_ARN_Registry::match_protected_path((string) $item[$key]);
            if (!empty($match)) {
                return $match;
            }
        }

        return array();
    }

    private function match_table(array $item) {
        $table = '';
        foreach (array('table', 'table_name', 'item_key') as $key) {
            if (!empty($item[$key]) && !is_array($item[$key])) {
                $table = (string) $item[$key];
                break;
            }
        }

        return $table !== '' ? ARNSMTCLARC_ARN_Registry::table_match($table) : array('matched' => false);
    }

    private function match_safe_cache(array $signals) {
        foreach (ARNSMTCLARC_ARN_Registry::safe_cache_patterns() as $system => $patterns) {
            foreach ((array) $patterns as $pattern) {
                foreach ($signals as $signal) {
                    if ($this->pattern_matches($pattern, $signal)) {
                        return array('system' => sanitize_key($system), 'pattern' => (string) $pattern, 'signal' => (string) $signal);
                    }
                }
            }
        }

        return array();
    }

    private function match_generated_marker(array $signals) {
        foreach (ARNSMTCLARC_ARN_Registry::generated_markers() as $system => $markers) {
            foreach ((array) $markers as $marker) {
                foreach ($signals as $signal) {
                    if ($this->pattern_matches($marker, $signal)) {
                        return array('system' => sanitize_key($system), 'marker' => (string) $marker, 'signal' => (string) $signal);
                    }
                }
            }
        }

        return array();
    }

    private function collect_signals(array $item) {
        $keys = array('item_key', 'option_name', 'meta_key', 'table', 'table_name', 'path', 'file', 'filepath', 'relative_path', 'title', 'item_type', 'cleanup_mode', 'classification', 'module');
        $signals = array();

        foreach ($keys as $key) {
            if (isset($item[$key]) && !is_array($item[$key])) {
                $signals[] = strtolower(str_replace('\\', '/', (string) $item[$key]));
            }
        }

        if (!empty($item['meta']) && is_array($item['meta'])) {
            foreach ($item['meta'] as $value) {
                if (!is_array($value)) {
                    $signals[] = strtolower(str_replace('\\', '/', (string) $value));
                }
            }
        }

        return array_values(array_unique(array_filter($signals, 'strlen')));
    }

    private function pattern_matches($pattern, $value) {
        $pattern = strtolower(trim(str_replace('\\', '/', (string) $pattern)));
        $value = strtolower(trim(str_replace('\\', '/', (string) $value)));

        if ($pattern === '' || $value === '') {
            return false;
        }

        $pattern = str_replace('/uploads/', '', $pattern);
        $value = str_replace('/uploads/', '', $value);

        if (strpos($pattern, '*') !== false) {
            $regex = '#^' . str_replace('\\*', '.*', preg_quote($pattern, '#')) . '$#i';
            return (bool) preg_match($regex, $value) || (bool) preg_match($regex, basename($value));
        }

        return $value === $pattern || strpos($value, $pattern) !== false || strpos($pattern, $value) !== false;
    }

    private function label_for_system($system) {
        switch (sanitize_key($system)) {
            case 'webpix': return 'WebPix';
            case 'linkix': return 'Linkix';
            case 'clonex': return 'Clonex';
            case 'shared':
            case 'arn': return 'ARN Ecosystem';
        }

        return sanitize_text_field($system);
    }
}
