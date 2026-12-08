<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Scope normalization is `ARNSMTCLARC_Scope_Registry`'s job, not
 * State_Manager's (State_Manager has no normalize_scope() method) - every
 * call site here uses `ARNSMTCLARC_Scope_Registry::normalize()` directly.
 *
 * The physical table stays `arnsmtclarc_simulations` (see includes/storage/
 * db/schema.php) - renaming a real DB table for a naming preference would
 * be pure churn with no benefit; only the class/option-key names that
 * represent this stage's identity to other code were renamed.
 */
class ARNSMTCLARC_Verify_Repository {

    const OPTION_PREFIX = 'arnsmtclarc_verify_';

    public static function insert($verify_id, $preview_id, $scan_id, array $summary, array $items) {
        global $wpdb;

        $verify_id = sanitize_text_field($verify_id);
        $preview_id = sanitize_text_field($preview_id);
        $scan_id = sanitize_text_field($scan_id);
        $scope = ARNSMTCLARC_Scope_Registry::normalize($summary['scope'] ?? ARNSMTCLARC_Scope_Registry::ALL);

        $summary['verify_id'] = $verify_id;
        $summary['preview_id'] = $preview_id;
        $summary['scan_id'] = $scan_id;
        $summary['scope'] = $scope;

        $payload = array(
            'verify_id' => $verify_id,
            'preview_id' => $preview_id,
            'scan_id' => $scan_id,
            'scope' => $scope,
            'status' => sanitize_key($summary['status'] ?? 'ready'),
            'summary' => $summary,
            'items' => $items,
            'checksum' => self::checksum($preview_id, $scan_id, $scope, $items),
            'created_at' => current_time('mysql'),
            'expires_at' => gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS * 7),
        );

        $summary_json = wp_json_encode($summary);
        $items_json = wp_json_encode($items);
        if (!is_string($summary_json) || !is_string($items_json)) {
            return new WP_Error('arnsmtclarc_verify_json_failed', __('Verify payload could not be encoded for storage.', 'arn-smart-cleanup-and-recovery'));
        }

        $table = $wpdb->prefix . 'arnsmtclarc_simulations';
        if (self::table_exists($table)) {
            $inserted = $wpdb->insert(
                $table,
                array(
                    'simulation_id' => $verify_id,
                    'preview_id' => $preview_id,
                    'scan_id' => $scan_id,
                    'scope' => $scope,
                    'status' => $payload['status'],
                    'checksum' => $payload['checksum'],
                    'summary_json' => $summary_json,
                    'items_json' => $items_json,
                    'expires_at' => $payload['expires_at'],
                    'created_at' => $payload['created_at'],
                ),
                array('%s','%s','%s','%s','%s','%s','%s','%s','%s','%s')
            );

            if (!$inserted) {
                ARNSMTCLARC_Logger::error('verify_repository', 'Verify record could not be inserted.', array('verify_id' => $verify_id, 'db_error' => $wpdb->last_error));
                return new WP_Error('arnsmtclarc_verify_insert_failed', __('Verify record could not be saved to the database.', 'arn-smart-cleanup-and-recovery'));
            }
        }

        // Keep a small backwards-compatible option cache for emergency fallback only.
        update_option(self::OPTION_PREFIX . sanitize_key($verify_id), $payload, false);
        update_option('arnsmtclarc_latest_verify_id', $verify_id, false);

        return $payload;
    }

    public static function get($verify_id) {
        global $wpdb;

        $verify_id = sanitize_text_field($verify_id);
        if ($verify_id === '') {
            return array();
        }

        $table = $wpdb->prefix . 'arnsmtclarc_simulations';
        if (self::table_exists($table)) {
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE simulation_id = %s LIMIT 1", $verify_id), ARRAY_A);
            if ($row) {
                return self::normalize($row);
            }
        }

        $payload = get_option(self::OPTION_PREFIX . sanitize_key($verify_id), array());
        return is_array($payload) ? $payload : array();
    }

    public static function latest_for_preview($preview_id, $scope = '') {
        global $wpdb;

        $preview_id = sanitize_text_field($preview_id);
        if ($preview_id === '') {
            return array();
        }

        $scope = $scope !== '' ? ARNSMTCLARC_Scope_Registry::normalize($scope) : sanitize_key($scope);
        $table = $wpdb->prefix . 'arnsmtclarc_simulations';

        if (self::table_exists($table)) {
            if ($scope !== '') {
                $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE preview_id = %s AND scope = %s ORDER BY id DESC LIMIT 1", $preview_id, $scope), ARRAY_A);
            } else {
                $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE preview_id = %s ORDER BY id DESC LIMIT 1", $preview_id), ARRAY_A);
            }
            if ($row) {
                return self::normalize($row);
            }
        }

        $latest_id = get_option('arnsmtclarc_latest_verify_id', '');
        $latest = self::get($latest_id);
        if (!empty($latest) && sanitize_text_field($latest['preview_id'] ?? '') === $preview_id) {
            $latest_scope = ARNSMTCLARC_Scope_Registry::normalize($latest['scope'] ?? $latest['summary']['scope'] ?? ARNSMTCLARC_Scope_Registry::ALL);
            if ($scope === '' || $latest_scope === $scope) {
                return $latest;
            }
        }

        return array();
    }

    public static function latest() {
        global $wpdb;
        $table = $wpdb->prefix . 'arnsmtclarc_simulations';
        if (self::table_exists($table)) {
            $row = $wpdb->get_row("SELECT * FROM {$table} ORDER BY id DESC LIMIT 1", ARRAY_A);
            if ($row) {
                return self::normalize($row);
            }
        }
        $verify_id = get_option('arnsmtclarc_latest_verify_id', '');
        return self::get($verify_id);
    }

    private static function normalize(array $row) {
        $summary = !empty($row['summary_json']) ? json_decode($row['summary_json'], true) : array();
        $items = !empty($row['items_json']) ? json_decode($row['items_json'], true) : array();
        $summary = is_array($summary) ? $summary : array();
        $items = is_array($items) ? $items : array();
        $scope = ARNSMTCLARC_Scope_Registry::normalize($row['scope'] ?? $summary['scope'] ?? ARNSMTCLARC_Scope_Registry::ALL);
        $status = sanitize_key($row['status'] ?? $summary['status'] ?? 'ready');
        if (!empty($row['expires_at']) && strtotime($row['expires_at']) && strtotime($row['expires_at']) < time()) {
            $status = 'expired';
        }

        return array(
            'verify_id' => sanitize_text_field($row['simulation_id'] ?? ''),
            'preview_id' => sanitize_text_field($row['preview_id'] ?? ''),
            'scan_id' => sanitize_text_field($row['scan_id'] ?? ''),
            'scope' => $scope,
            'status' => $status,
            'checksum' => sanitize_text_field($row['checksum'] ?? ''),
            'summary' => $summary,
            'items' => $items,
            'expires_at' => sanitize_text_field($row['expires_at'] ?? ''),
            'created_at' => sanitize_text_field($row['created_at'] ?? ''),
        );
    }

    private static function checksum($preview_id, $scan_id, $scope, array $items) {
        return hash('sha256', $preview_id . '|' . $scan_id . '|' . $scope . '|' . wp_json_encode(array_slice($items, 0, 250)) . '|' . count($items));
    }

    private static function table_exists($table) {
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
    }
}
