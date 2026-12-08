<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Risk_Profile_Builder {

    public function build($context = array()) {
        $score = 0;
        $signals = array();

        $server = $this->get_section($context, 'server');
        $database = $this->get_section($context, 'database');
        $uploads = $this->get_section($context, 'uploads');
        $ecosystem = $this->get_section($context, 'ecosystem_detection');
        $woocommerce = $this->get_section($context, 'woocommerce');

        $memory_limit = $this->memory_to_mb($server['memory_limit'] ?? '');
        if ($memory_limit > 0 && $memory_limit < 256) {
            $score += 15;
            $signals[] = 'low_memory_limit';
        }

        $max_execution_time = isset($server['max_execution_time']) ? (int) $server['max_execution_time'] : 0;
        if ($max_execution_time > 0 && $max_execution_time < 60) {
            $score += 10;
            $signals[] = 'short_execution_time';
        }

        $db_size_mb = $this->size_to_mb($database['total_bytes'] ?? 0);
        if ($db_size_mb >= 1024) {
            $score += 25;
            $signals[] = 'large_database';
        } elseif ($db_size_mb >= 256) {
            $score += 12;
            $signals[] = 'medium_database';
        }

        // Same fix: total_size/uploads_size never existed on the uploads
        // detector's output, only total_bytes.
        $uploads_size_mb = $this->size_to_mb($uploads['total_bytes'] ?? 0);
        if ($uploads_size_mb >= 10240) {
            $score += 25;
            $signals[] = 'large_uploads_library';
        } elseif ($uploads_size_mb >= 2048) {
            $score += 12;
            $signals[] = 'medium_uploads_library';
        }

        if (!empty($ecosystem['builders']['builder_detected'])) {
            $score += 10;
            $signals[] = 'builder_managed_site';
        }

        if (!empty($ecosystem['custom_fields']['custom_fields_detected'])) {
            $score += 10;
            $signals[] = 'custom_field_managed_site';
        }

        if (!empty($ecosystem['language']['multisite'])) {
            $score += 15;
            $signals[] = 'multisite_environment';
        }

        if (!empty($woocommerce['enabled'])) {
            $score += 12;
            $signals[] = 'woocommerce_enabled';

        }

        $score = min(100, $score);

        return array(
            'risk_score' => $score,
            'risk_level' => $this->level($score),
            'risk_signals' => array_values(array_unique($signals)),
        );
    }

    private function get_section($context, $key) {
        return isset($context[$key]) && is_array($context[$key]) ? $context[$key] : array();
    }

    private function level($score) {
        if ($score >= 80) {
            return 'critical';
        }

        if ($score >= 55) {
            return 'high';
        }

        if ($score >= 25) {
            return 'medium';
        }

        return 'low';
    }

    private function memory_to_mb($value) {
        if (is_numeric($value)) {
            return (int) $value / 1048576;
        }

        $value = trim((string) $value);
        if ($value === '') {
            return 0;
        }

        $unit = strtolower(substr($value, -1));
        $number = (float) $value;

        if ($unit === 'g') {
            return $number * 1024;
        }

        if ($unit === 'm') {
            return $number;
        }

        if ($unit === 'k') {
            return $number / 1024;
        }

        return $number / 1048576;
    }

    private function size_to_mb($value) {
        if (is_numeric($value)) {
            return (float) $value / 1048576;
        }

        $value = trim((string) $value);
        if ($value === '') {
            return 0;
        }

        $normalized = strtolower(str_replace(' ', '', $value));
        $number = (float) $normalized;

        if (strpos($normalized, 'gb') !== false || substr($normalized, -1) === 'g') {
            return $number * 1024;
        }

        if (strpos($normalized, 'mb') !== false || substr($normalized, -1) === 'm') {
            return $number;
        }

        if (strpos($normalized, 'kb') !== false || substr($normalized, -1) === 'k') {
            return $number / 1024;
        }

        return $number / 1048576;
    }
}
