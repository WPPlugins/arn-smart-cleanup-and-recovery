<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Turns ARN registry/path/meta/table awareness into Verify-level
 * consequence data. Does not delete or mutate anything - only explains
 * what may break if a preview item is removed.
 */
class ARNSMTCLARC_ARN_Verify_Impact {

    public function analyze(array $item, array $registry = array(), array $dependency = array()) {
        $systems = array();
        $messages = array();
        $signals = array();
        $severity = 'none';

        $pool = $this->value_pool($item);
        $path = $this->first_value($item, array('path', 'file', 'relative_path'));
        $table = $this->first_value($item, array('table', 'table_name'));

        // 1) Registry matches from the generic protection map.
        foreach ((array) ($registry['registry_matches'] ?? array()) as $match) {
            $adapter = sanitize_key($match['adapter'] ?? '');
            $map = sanitize_key($match['map'] ?? '');
            if (in_array($adapter, array('webpix', 'linkix', 'clonex'), true)) {
                $this->mark_system($systems, $adapter);
                $signals[] = 'registry:' . $adapter . ':' . $map;
            }
            if ($adapter === 'arn_ecosystem') {
                $owner = $this->owner_from_match($match, $pool);
                if ($owner !== '') {
                    $this->mark_system($systems, $owner);
                    $signals[] = 'arn_registry:' . $owner . ':' . $map;
                }
            }
        }

        // 2) Protected ARN upload/storage folders.
        if ($path !== '') {
            $match = ARNSMTCLARC_ARN_Registry::protected_path_match($path);
            if (!empty($match)) {
                $owner = sanitize_key($match['owner'] ?? 'arn');
                $this->mark_system($systems, $owner);
                $signals[] = 'protected_path:' . sanitize_key($match['id'] ?? $owner);
            }
        }

        // 3) ARN custom table awareness.
        if ($table !== '') {
            $table_match = ARNSMTCLARC_ARN_Registry::table_match($table);
            if (!empty($table_match['matched'])) {
                $owner = sanitize_key($table_match['product'] ?? 'arn');
                $this->mark_system($systems, $owner);
                $signals[] = 'table:' . $owner . ':' . sanitize_key($table_match['risk'] ?? 'review');
            }
        }

        // 4) Meta/option/generated marker detection.
        $this->match_map($pool, ARNSMTCLARC_ARN_Registry::protected_meta_keys(), 'protected_meta', $systems, $signals);
        $this->match_map($pool, ARNSMTCLARC_ARN_Registry::protected_option_keys(), 'protected_option', $systems, $signals);
        $this->match_map($pool, ARNSMTCLARC_ARN_Registry::generated_markers(), 'generated_marker', $systems, $signals);
        $this->match_map($pool, ARNSMTCLARC_ARN_Registry::safe_cache_patterns(), 'runtime_cache', $systems, $signals);

        // 5) Strong heuristic fallback for real-world item payloads.
        foreach ($pool as $value) {
            if (preg_match('/(arn[-_]?nextgen|webpix|arn[-_]?webpix|arnwebpix)/i', $value)) {
                $this->mark_system($systems, 'webpix');
                $signals[] = 'heuristic:webpix';
            }
            if (preg_match('/(linkix|arn[-_]?linkix|arnlinkix|shortlink|linkix[-_]?qr|qr[-_]?mapping)/i', $value)) {
                $this->mark_system($systems, 'linkix');
                $signals[] = 'heuristic:linkix';
            }
            if (preg_match('/(clonex|arn[-_]?clonex|arnclonex|arnsmart[-_]?content[-_]?toolkit|template[-_]?id|dataset[-_]?id|batch[-_]?id)/i', $value)) {
                $this->mark_system($systems, 'clonex');
                $signals[] = 'heuristic:clonex';
            }
        }

        $systems = array_values(array_unique(array_filter(array_map('sanitize_key', $systems))));

        foreach ($systems as $system) {
            $message = $this->message_for_system($system, $item, $registry);
            if ($message !== '') {
                $messages[] = $message;
            }
        }

        $messages = array_values(array_unique(array_filter($messages)));
        $signals = array_values(array_unique(array_filter($signals)));

        if (!empty($systems)) {
            $severity = !empty($registry['registry_protected']) ? 'protected' : 'needs_review';
        }

        if ($this->contains_safe_runtime_cache_signal($signals) && count($systems) === 1 && empty($registry['registry_protected'])) {
            $severity = 'safe_cache_review';
        }

        return array(
            'has_arn_impact' => !empty($systems),
            'affected_arn_systems' => $systems,
            'impact_messages' => $messages,
            'signals' => $signals,
            'impact_count' => count($messages),
            'severity' => $severity,
            'summary' => !empty($systems)
                ? sprintf(__('Removing this item may affect ARN systems: %s.', 'arn-smart-cleanup-and-recovery'), implode(', ', array_map(array($this, 'label_for_system'), $systems)))
                : __('No ARN ecosystem impact detected for this item.', 'arn-smart-cleanup-and-recovery'),
        );
    }

    private function mark_system(array &$systems, $system) {
        $system = sanitize_key($system);
        if ($system === 'arn_ecosystem' || $system === 'shared') {
            $system = 'arn';
        }
        if ($system !== '') {
            $systems[$system] = $system;
        }
    }

    private function match_map(array $pool, array $map, $signal_type, array &$systems, array &$signals) {
        foreach ($map as $product => $patterns) {
            $product = sanitize_key($product);
            foreach ((array) $patterns as $pattern) {
                foreach ($pool as $value) {
                    if ($this->pattern_matches((string) $pattern, $value)) {
                        $this->mark_system($systems, $product);
                        $signals[] = sanitize_key($signal_type) . ':' . $product . ':' . sanitize_key((string) $pattern);
                    }
                }
            }
        }
    }

    private function owner_from_match(array $match, array $pool) {
        $pattern = strtolower((string) ($match['pattern'] ?? ''));
        $label = strtolower((string) ($match['label'] ?? ''));
        $haystack = strtolower(implode(' ', array_merge($pool, array($pattern, $label))));

        if (strpos($haystack, 'webpix') !== false || strpos($haystack, 'arn-nextgen') !== false) { return 'webpix'; }
        if (strpos($haystack, 'linkix') !== false || strpos($haystack, 'qr') !== false) { return 'linkix'; }
        if (strpos($haystack, 'clonex') !== false || strpos($haystack, 'content-toolkit') !== false) { return 'clonex'; }
        return 'arn';
    }

    private function value_pool(array $item) {
        $keys = array('item_type', 'item_key', 'title', 'description', 'meta_key', 'option_name', 'table', 'table_name', 'path', 'file', 'relative_path', 'cleanup_mode', 'classification', 'plugin_slug');
        $pool = array();

        foreach ($keys as $key) {
            if (isset($item[$key]) && !is_array($item[$key])) {
                $pool[] = strtolower(str_replace('\\', '/', (string) $item[$key]));
            }
        }

        if (!empty($item['meta']) && is_array($item['meta'])) {
            foreach ($item['meta'] as $value) {
                if (!is_array($value)) {
                    $pool[] = strtolower((string) $value);
                }
            }
        }

        return array_values(array_unique(array_filter($pool, 'strlen')));
    }

    private function first_value(array $item, array $keys) {
        foreach ($keys as $key) {
            if (!empty($item[$key]) && !is_array($item[$key])) {
                return str_replace('\\', '/', (string) $item[$key]);
            }
        }
        return '';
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
            $regex = '#^' . str_replace('\*', '.*', preg_quote($pattern, '#')) . '$#i';
            return (bool) preg_match($regex, $value) || (bool) preg_match($regex, basename($value));
        }

        return $value === $pattern || strpos($value, $pattern) !== false || strpos($pattern, $value) !== false;
    }

    private function contains_safe_runtime_cache_signal(array $signals) {
        foreach ($signals as $signal) {
            if (strpos($signal, 'runtime_cache:') === 0) {
                return true;
            }
        }
        return false;
    }

    public function label_for_system($system) {
        switch (sanitize_key($system)) {
            case 'webpix': return 'WebPix';
            case 'linkix': return 'Linkix';
            case 'clonex': return 'Clonex';
            case 'vendix': return 'Vendix';
            case 'pagex': return 'Pagex';
            case 'arn': return 'ARN Ecosystem';
        }
        return sanitize_text_field($system);
    }

    private function message_for_system($system, array $item, array $registry) {
        switch (sanitize_key($system)) {
            case 'webpix':
                return __('Removing this item may affect WebPix generated images, WebP/AVIF variant mapping, optimized delivery, or force-display output.', 'arn-smart-cleanup-and-recovery');
            case 'linkix':
                return __('Removing this item may affect Linkix QR mappings, shortlink redirects, click analytics, campaign tracking, or bio page output.', 'arn-smart-cleanup-and-recovery');
            case 'clonex':
                return __('Removing this item may affect Clonex generated content relations, templates, datasets, batch jobs, or source/clone mapping.', 'arn-smart-cleanup-and-recovery');
            case 'vendix':
                return __('Removing this item may affect future Vendix product experience data and should remain review-only.', 'arn-smart-cleanup-and-recovery');
            case 'pagex':
                return __('Removing this item may affect future Pagex product experience data and should remain review-only.', 'arn-smart-cleanup-and-recovery');
            case 'arn':
                return __('Removing this item may affect ARN ecosystem shared storage, licensing metadata, logs, or runtime records.', 'arn-smart-cleanup-and-recovery');
        }

        return '';
    }
}
