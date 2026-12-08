<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Database_Detector {
    public function detect() {
        global $wpdb;

        $tables = $wpdb->get_results('SHOW TABLE STATUS', ARRAY_A); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $total_size = 0;
        $largest = array();

        if (is_array($tables)) {
            foreach ($tables as $table) {
                $data_length = isset($table['Data_length']) ? (int) $table['Data_length'] : 0;
                $index_length = isset($table['Index_length']) ? (int) $table['Index_length'] : 0;
                $size = $data_length + $index_length;
                $total_size += $size;
                $largest[] = array(
                    'name' => sanitize_text_field($table['Name'] ?? ''),
                    'rows' => isset($table['Rows']) ? (int) $table['Rows'] : 0,
                    'bytes' => $size,
                    'engine' => sanitize_text_field($table['Engine'] ?? ''),
                );
            }
        }

        usort($largest, static function ($a, $b) {
            return $b['bytes'] <=> $a['bytes'];
        });

        $autoload_size = (int) $wpdb->get_var("SELECT SUM(LENGTH(option_value)) FROM {$wpdb->options} WHERE autoload IN ('yes', 'on', 'auto-on', 'auto')"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wc_tables = array_filter($largest, static function ($table) use ($wpdb) {
            return strpos($table['name'], $wpdb->prefix . 'woocommerce_') === 0 || strpos($table['name'], $wpdb->prefix . 'wc_') === 0;
        });

        return array(
            'db_version' => sanitize_text_field($wpdb->db_version()),
            'db_charset' => sanitize_text_field($wpdb->charset),
            'table_count' => is_array($tables) ? count($tables) : 0,
            'total_bytes' => $total_size,
            'autoload_bytes' => $autoload_size,
            'largest_tables' => array_slice($largest, 0, 10),
            'woocommerce_table_count' => count($wc_tables),
            'revision_count' => $this->revision_count(),
            'transient_count' => $this->transient_count(),
        );
    }

    /**
     * Feeds intelligence/wordpress-intelligence.php's revision_density and
     * transient_density tiers.
     */
    private function revision_count() {
        global $wpdb;
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'revision'"); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
    }

    private function transient_count() {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name NOT LIKE %s",
            $wpdb->esc_like('_transient_') . '%',
            $wpdb->esc_like('_transient_timeout_') . '%'
        ));
    }
}
