<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

abstract class ARNSMTCLARC_Abstract_Registry_Adapter implements ARNSMTCLARC_Registry_Adapter_Interface {

    public function is_active() {
        return false;
    }

    public function get_protected_meta_keys() {
        return array();
    }

    public function get_protected_option_keys() {
        return array();
    }

    public function get_protected_tables() {
        return array();
    }

    public function get_safe_cleanup_patterns() {
        return array();
    }

    public function get_safe_option_keys() {
        return array();
    }

    public function get_cache_patterns() {
        return array();
    }

    public function get_generated_file_patterns() {
        return array();
    }

    public function get_relation_keys() {
        return array();
    }

    public function explain_match(array $item) {
        $key = strtolower((string) ($item['meta_key'] ?? $item['option_name'] ?? $item['item_key'] ?? $item['title'] ?? ''));
        $path = strtolower((string) ($item['path'] ?? ''));

        foreach ($this->get_protected_meta_keys() as $pattern) {
            if ($this->matches_pattern($key, $pattern)) {
                return array(
                    'matched' => true,
                    'adapter' => $this->get_id(),
                    'label' => $this->get_label(),
                    'type' => 'protected_meta',
                    'pattern' => $pattern,
                    'risk' => 'protected',
                    'message' => sprintf(__('%s protects this metadata.', 'arn-smart-cleanup-and-recovery'), $this->get_label()),
                );
            }
        }

        foreach ($this->get_protected_option_keys() as $pattern) {
            if ($this->matches_pattern($key, $pattern)) {
                return array(
                    'matched' => true,
                    'adapter' => $this->get_id(),
                    'label' => $this->get_label(),
                    'type' => 'protected_option',
                    'pattern' => $pattern,
                    'risk' => 'protected',
                    'message' => sprintf(__('%s protects this option.', 'arn-smart-cleanup-and-recovery'), $this->get_label()),
                );
            }
        }

        foreach ($this->get_cache_patterns() as $pattern) {
            if ($this->matches_pattern($key, $pattern) || $this->matches_pattern($path, $pattern)) {
                return array(
                    'matched' => true,
                    'adapter' => $this->get_id(),
                    'label' => $this->get_label(),
                    'type' => 'cache_pattern',
                    'pattern' => $pattern,
                    'risk' => 'safe',
                    'message' => sprintf(__('%s identifies this as cache/generated cleanup data.', 'arn-smart-cleanup-and-recovery'), $this->get_label()),
                );
            }
        }

        foreach ($this->get_safe_option_keys() as $pattern) {
            if ($this->matches_pattern($key, $pattern)) {
                return array(
                    'matched' => true,
                    'adapter' => $this->get_id(),
                    'label' => $this->get_label(),
                    'type' => 'safe_option',
                    'pattern' => $pattern,
                    'risk' => 'safe',
                    'message' => sprintf(__('%s marks this option as a safe cleanup candidate.', 'arn-smart-cleanup-and-recovery'), $this->get_label()),
                );
            }
        }

        foreach ($this->get_generated_file_patterns() as $pattern) {
            if ($this->matches_pattern($path, $pattern)) {
                return array(
                    'matched' => true,
                    'adapter' => $this->get_id(),
                    'label' => $this->get_label(),
                    'type' => 'generated_file',
                    'pattern' => $pattern,
                    'risk' => 'needs_review',
                    'message' => sprintf(__('%s generated file pattern matched.', 'arn-smart-cleanup-and-recovery'), $this->get_label()),
                );
            }
        }

        foreach ($this->get_safe_cleanup_patterns() as $pattern) {
            if ($this->matches_pattern($key, $pattern) || $this->matches_pattern($path, $pattern)) {
                return array(
                    'matched' => true,
                    'adapter' => $this->get_id(),
                    'label' => $this->get_label(),
                    'type' => 'safe_cleanup',
                    'pattern' => $pattern,
                    'risk' => 'safe',
                    'message' => sprintf(__('%s marks this as safe cleanup candidate.', 'arn-smart-cleanup-and-recovery'), $this->get_label()),
                );
            }
        }

        return array(
            'matched' => false,
            'adapter' => $this->get_id(),
            'label' => $this->get_label(),
        );
    }

    protected function matches_pattern($value, $pattern) {
        $value = strtolower((string) $value);
        $pattern = strtolower((string) $pattern);

        if ($value === '' || $pattern === '') {
            return false;
        }

        if (strpos($pattern, '*') !== false) {
            $regex = '/^' . str_replace('\*', '.*', preg_quote($pattern, '/')) . '$/';
            return (bool) preg_match($regex, $value);
        }

        return $value === $pattern || strpos($value, $pattern) !== false;
    }
}
