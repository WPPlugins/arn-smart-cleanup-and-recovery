<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

/**
 * A consequence is a normalized explanation of what may happen when a
 * preview item is removed. This model is intentionally data-only so the
 * rest of Verify can add deeper relation/scoring intelligence without
 * changing the UI/storage contract.
 */
class ARNSMTCLARC_Verify_Consequence {

    public static function make($system, $message, $severity = 'medium', $relation_type = '', array $context = array()) {
        $severity = sanitize_key($severity);
        if (!in_array($severity, array('low', 'medium', 'high', 'critical'), true)) {
            $severity = 'medium';
        }

        return array(
            'system' => sanitize_text_field($system),
            'message' => sanitize_text_field($message),
            'severity' => $severity,
            'relation_type' => sanitize_key($relation_type),
            'context' => self::sanitize_context($context),
        );
    }

    public static function from_dependency(array $dependency) {
        $items = array();
        foreach ((array) ($dependency['dependencies'] ?? array()) as $dep) {
            if (!is_array($dep)) {
                continue;
            }
            $type = sanitize_key($dep['type'] ?? 'dependency');
            $label = sanitize_text_field($dep['label'] ?? $type);
            $items[] = self::make(
                $label,
                sprintf(__('Removing this item may affect %s.', 'arn-smart-cleanup-and-recovery'), $label),
                in_array($type, array('builder', 'commerce', 'relation_graph'), true) ? 'high' : 'medium',
                $type,
                $dep
            );
        }

        foreach ((array) ($dependency['warnings'] ?? array()) as $warning) {
            $items[] = self::make(__('Dependency warning', 'arn-smart-cleanup-and-recovery'), $warning, 'medium', 'dependency_warning');
        }

        return $items;
    }

    public static function from_registry_impact(array $registry_impact) {
        $items = array();

        foreach ((array) ($registry_impact['effects'] ?? array()) as $effect) {
            $items[] = self::make(__('Registry impact', 'arn-smart-cleanup-and-recovery'), $effect, 'high', 'registry');
        }

        $protection = isset($registry_impact['protection_execution']) && is_array($registry_impact['protection_execution'])
            ? $registry_impact['protection_execution']
            : array();

        if (!empty($protection['summary'])) {
            $items[] = self::make(__('Protection execution', 'arn-smart-cleanup-and-recovery'), $protection['summary'], 'high', 'protection_execution');
        }

        foreach ((array) ($registry_impact['arn_impact_messages'] ?? array()) as $message) {
            $items[] = self::make(__('ARN ecosystem', 'arn-smart-cleanup-and-recovery'), $message, 'high', 'arn');
        }

        return $items;
    }

    private static function sanitize_context(array $context) {
        $clean = array();
        foreach ($context as $key => $value) {
            $key = sanitize_key((string) $key);
            if ($key === '') {
                continue;
            }
            if (is_scalar($value) || $value === null) {
                $clean[$key] = sanitize_text_field((string) $value);
            }
        }
        return $clean;
    }
}
