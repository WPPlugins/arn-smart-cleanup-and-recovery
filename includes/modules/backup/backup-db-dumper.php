<?php
// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Database identifiers are quoted for MySQL; WordPress 6.0 lacks %i. Query values use $wpdb->prepare().
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared, WordPress.WP.AlternativeFunctions.file_system_operations_fclose, WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Backup_DB_Dumper {
    private $handle;

    public function dump($file_path, $scope = 'all') {
        global $wpdb;

        $this->handle = fopen($file_path, 'wb');
        if (!$this->handle) {
            return new WP_Error('arnsmtclarc_backup_db_open_failed', __('Could not create database backup file.', 'arn-smart-cleanup-and-recovery'));
        }

        $this->write('-- ARN Smart Cleanup and Recovery Database Backup' . "\n");
        $this->write('-- Created: ' . gmdate('c') . "\n\n");
        $this->write('SET FOREIGN_KEY_CHECKS=0;' . "\n\n");

        $tables = $this->tables($scope);
        $table_count = 0;
        $row_count = 0;

        foreach ($tables as $table) {
            $table_count++;
            $row_count += $this->dump_table($table);
        }

        $this->write("\nSET FOREIGN_KEY_CHECKS=1;\n");
        fclose($this->handle);

        return array(
            'tables' => $tables,
            'table_count' => $table_count,
            'row_count' => $row_count,
            'file' => $file_path,
            'size' => file_exists($file_path) ? filesize($file_path) : 0,
        );
    }

    /**
     * dump() runs the entire dump inside one PHP request/response, so there
     * is no moment where a live progress percentage exists. write_header()/
     * dump_table_batch()/write_footer() let a batch command drive the same
     * per-table, per-500-row pagination across multiple HTTP requests
     * instead (reopening the file in append mode each call, since a file
     * handle can't survive across requests); ARNSMTCLARC_Backup_Batch_Runner
     * drives them for the admin batch backup and the scheduled backup.
     * dump() itself stays unchanged and is still used by the synchronous
     * create_system() callers (system/pre-restore backups).
     */
    public function table_list($scope = 'all') {
        return $this->tables($scope);
    }

    public function count_rows($table) {
        global $wpdb;
        $table_sql = self::quote_identifier($table);
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- The table name comes from SHOW TABLES and is quoted by quote_identifier().
        return (int) $wpdb->get_var('SELECT COUNT(*) FROM ' . $table_sql);
    }

    /**
     * The primary key columns in key order, which keyset pagination needs. A
     * composite key uses all of its columns: WordPress core has one
     * (wp_term_relationships: object_id, term_taxonomy_id), and paging it by its
     * first column alone skipped the rows of the post at each page boundary.
     *
     * @return string[] empty when the table has no primary key
     */
    public function primary_key_columns($table) {
        global $wpdb;
        $table_sql = self::quote_identifier($table);
        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- The table name comes from SHOW TABLES and is quoted by quote_identifier().
        $keys = $wpdb->get_results("SHOW KEYS FROM {$table_sql} WHERE Key_name = 'PRIMARY'", ARRAY_A);

        $columns = array();
        foreach ((array) $keys as $key) {
            $column = (string) ($key['Column_name'] ?? '');
            if ($column !== '') {
                $columns[(int) ($key['Seq_in_index'] ?? 0)] = $column;
            }
        }
        ksort($columns);

        return array_values($columns);
    }

    /**
     * Reads one page in primary key order. $after holds the key values of
     * the last row already written (one per key column, or only the first
     * column for a position stored by an earlier build), or null for the
     * first page. Later rows are found column by column:
     * (a > x) OR (a = x AND b > y) ...
     */
    private function keyset_rows($table, array $pk_columns, $after, $limit) {
        global $wpdb;
        $table_sql = self::quote_identifier($table, true);
        $quoted_columns = array_map(static function ($column) {
            return self::quote_identifier($column, true);
        }, $pk_columns);
        $order = implode(' ASC, ', $quoted_columns) . ' ASC';

        if (empty($after)) {
            // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- SHOW TABLES and SHOW KEYS names are quoted by quote_identifier(); the limit is prepared.
            return $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . $table_sql . ' ORDER BY ' . $order . ' LIMIT %d', $limit), ARRAY_A);
        }

        $alternatives = array();
        $args = array();
        foreach (array_slice($quoted_columns, 0, count($after)) as $index => $column) {
            $parts = array();
            for ($earlier = 0; $earlier < $index; $earlier++) {
                $parts[] = $quoted_columns[$earlier] . ' = %s';
                $args[] = $after[$earlier];
            }
            $parts[] = $column . ' > %s';
            $args[] = $after[$index];
            $alternatives[] = '(' . implode(' AND ', $parts) . ')';
        }
        $args[] = (int) $limit;

        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- The table and predicate columns are quoted identifiers; cursor values and the limit are prepared.
        return $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . $table_sql . ' WHERE ' . implode(' OR ', $alternatives) . ' ORDER BY ' . $order . ' LIMIT %d', $args), ARRAY_A);
    }

    /**
     * The stored position after $row: every key value as hex, so a binary key
     * (Wordfence's BINARY(16) file hashes, for example) survives the JSON and
     * option storage between batch requests unchanged.
     */
    private function encode_cursor(array $row, array $pk_columns) {
        $values = array();
        foreach ($pk_columns as $column) {
            $values[] = bin2hex((string) ($row[$column] ?? ''));
        }
        return array('pk' => $values);
    }

    /**
     * Key values of a stored position (see encode_cursor()). A batch backup
     * started by an earlier build stored the raw value of the first key column.
     *
     * @return string[]
     */
    private function cursor_values($cursor) {
        if (!is_array($cursor)) {
            return array((string) $cursor);
        }

        $values = array();
        foreach ((array) ($cursor['pk'] ?? array()) as $hex) {
            $hex = (string) $hex;
            $values[] = ($hex !== '' && strlen($hex) % 2 === 0 && ctype_xdigit($hex)) ? (string) hex2bin($hex) : '';
        }
        return $values;
    }

    public function write_header($file_path) {
        $handle = fopen($file_path, 'wb');
        if (!$handle) {
            return new WP_Error('arnsmtclarc_backup_db_open_failed', __('Could not create database backup file.', 'arn-smart-cleanup-and-recovery'));
        }
        fwrite($handle, '-- ARN Smart Cleanup and Recovery Database Backup' . "\n");
        fwrite($handle, '-- Created: ' . gmdate('c') . "\n\n");
        fwrite($handle, 'SET FOREIGN_KEY_CHECKS=0;' . "\n\n");
        fclose($handle);
        return true;
    }

    public function write_footer($file_path) {
        $handle = fopen($file_path, 'ab');
        if (!$handle) {
            return new WP_Error('arnsmtclarc_backup_db_open_failed', __('Could not finalize database backup file.', 'arn-smart-cleanup-and-recovery'));
        }
        fwrite($handle, "\nSET FOREIGN_KEY_CHECKS=1;\n");
        fclose($handle);
        return true;
    }

    /**
     * Dumps ONE page (up to $limit rows) of ONE table, appending to an
     * already-header-written file. $cursor === null (first call for this
     * table) also writes that table's DROP/CREATE preamble (same shape
     * dump_table() writes once per table). Returns 'has_more' so the
     * caller knows whether to call again (passing 'next_cursor') for this
     * same table, or move on to the next one. 'next_cursor' is the position
     * in the table: array('pk' => key values as hex) for a table with a
     * primary key (encode_cursor()), the row offset for a table without one.
     *
     * Uses keyset pagination (`WHERE pk > $last_seen_pk ORDER BY pk LIMIT
     * $limit`, over every column of a composite key) rather than
     * `LIMIT/OFFSET` - in MySQL, OFFSET scans and
     * discards every skipped row on every call, so paging a large table in
     * fixed-size chunks via OFFSET is O(n²) (each later page gets slower).
     * Keyset pagination scans only $limit rows per call regardless of how
     * far in the table it already is. Tables with no primary key (none in
     * WP core, a theoretical plugin-table edge case) fall back to OFFSET
     * pagination via an explicit branch, not silently.
     */
    public function dump_table_batch($file_path, $table, $cursor, $limit = 500) {
        global $wpdb;
        $table_sql = self::quote_identifier($table);

        $handle = fopen($file_path, 'ab');
        if (!$handle) {
            return new WP_Error('arnsmtclarc_backup_db_append_failed', __('Could not append to database backup file.', 'arn-smart-cleanup-and-recovery'));
        }

        $is_first = ($cursor === null);

        if ($is_first) {
            fwrite($handle, "\n-- Table: " . str_replace(array("\r", "\n"), ' ', $table_sql) . "\n");
            fwrite($handle, "DROP TABLE IF EXISTS {$table_sql};\n");
            // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- The table name comes from SHOW TABLES and is quoted by quote_identifier().
            $create = $wpdb->get_row('SHOW CREATE TABLE ' . $table_sql, ARRAY_N);
            if (isset($create[1])) {
                fwrite($handle, $create[1] . ";\n\n");
            }
        }

        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- The table name comes from SHOW TABLES and is quoted by quote_identifier().
        $columns = $wpdb->get_col('DESCRIBE ' . $table_sql, 0);
        if (empty($columns)) {
            fclose($handle);
            return array('written' => 0, 'has_more' => false, 'next_cursor' => null);
        }

        $columns_sql = implode(',', array_map(array(__CLASS__, 'quote_identifier'), $columns));
        $pk_columns = $this->primary_key_columns($table);
        $offset = $is_first ? 0 : (int) $cursor;

        if (!empty($pk_columns)) {
            $rows = $this->keyset_rows($table, $pk_columns, $is_first ? null : $this->cursor_values($cursor), $limit);
        } else {
            $prepared_table_sql = self::quote_identifier($table, true);
            // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- The table identifier is quoted and its literal percent signs are escaped. The limit and offset are prepared.
            $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . $prepared_table_sql . ' LIMIT %d OFFSET %d', $limit, $offset), ARRAY_A);
        }

        $written = 0;
        $last_row = null;

        foreach ((array) $rows as $row) {
            $values = array();
            foreach ($columns as $column) {
                if (!array_key_exists($column, $row) || $row[$column] === null) {
                    $values[] = 'NULL';
                } else {
                    $values[] = $this->sql_value($row[$column]);
                }
            }
            fwrite($handle, 'INSERT INTO ' . $table_sql . ' (' . $columns_sql . ') VALUES (' . implode(',', $values) . ");\n");
            $written++;
            $last_row = $row;
        }

        fclose($handle);

        if (!empty($pk_columns)) {
            $next_cursor = $last_row !== null ? $this->encode_cursor($last_row, $pk_columns) : $cursor;
        } else {
            $next_cursor = $offset + $written;
        }

        return array('written' => $written, 'has_more' => $written === (int) $limit, 'next_cursor' => $next_cursor);
    }

    private function tables($scope) {
        global $wpdb;
        $like = $wpdb->esc_like($wpdb->prefix) . '%';
        $tables = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s', $like));

        if (!is_array($tables)) {
            return array();
        }

        if ($scope === 'arnsmtclarc') {
            return array_values(array_filter($tables, static function ($table) use ($wpdb) {
                return strpos($table, $wpdb->prefix . 'arnsmtclarc_') === 0;
            }));
        }

        return $tables;
    }

    private function dump_table($table) {
        global $wpdb;
        $row_count = 0;
        $table_sql = self::quote_identifier($table);

        $this->write("\n-- Table: " . str_replace(array("\r", "\n"), ' ', $table_sql) . "\n");
        $this->write("DROP TABLE IF EXISTS {$table_sql};\n");

        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- The table name comes from SHOW TABLES and is quoted by quote_identifier().
        $create = $wpdb->get_row('SHOW CREATE TABLE ' . $table_sql, ARRAY_N);
        if (isset($create[1])) {
            $this->write($create[1] . ";\n\n");
        }

        // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- The table name comes from SHOW TABLES and is quoted by quote_identifier().
        $columns = $wpdb->get_col('DESCRIBE ' . $table_sql, 0);
        if (empty($columns)) {
            return 0;
        }

        $columns_sql = implode(',', array_map(array(__CLASS__, 'quote_identifier'), $columns));
        $limit = 500;
        // Keyset pagination by primary key when available - see
        // dump_table_batch()'s docblock for why OFFSET pagination is
        // avoided. OFFSET fallback only for the rare no-PK case.
        $pk_columns = $this->primary_key_columns($table);
        $offset = 0;
        $last_pk_values = null;

        do {
            if (!empty($pk_columns)) {
                $rows = $this->keyset_rows($table, $pk_columns, $last_pk_values, $limit);
            } else {
                $prepared_table_sql = self::quote_identifier($table, true);
                // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- The table identifier is quoted and its literal percent signs are escaped. The limit and offset are prepared.
                $rows = $wpdb->get_results($wpdb->prepare('SELECT * FROM ' . $prepared_table_sql . ' LIMIT %d OFFSET %d', $limit, $offset), ARRAY_A);
            }

            if (empty($rows)) {
                break;
            }

            foreach ($rows as $row) {
                $values = array();
                foreach ($columns as $column) {
                    if (!array_key_exists($column, $row) || $row[$column] === null) {
                        $values[] = 'NULL';
                    } else {
                        $values[] = $this->sql_value($row[$column]);
                    }
                }
                $this->write('INSERT INTO ' . $table_sql . ' (' . $columns_sql . ') VALUES (' . implode(',', $values) . ");\n");
                $row_count++;
                if (!empty($pk_columns)) {
                    $last_pk_values = array();
                    foreach ($pk_columns as $column) {
                        $last_pk_values[] = (string) ($row[$column] ?? '');
                    }
                }
            }

            $offset += $limit;
        } while (count($rows) === $limit);

        return $row_count;
    }

    /** Quotes a MySQL identifier, also escaping literal percent signs in prepare() format strings. */
    private static function quote_identifier($identifier, $for_prepare = false) {
        $quoted = '`' . str_replace('`', '``', $identifier) . '`';
        return $for_prepare ? str_replace('%', '%%', $quoted) : $quoted;
    }

    /**
     * A column value as an SQL string literal. esc_sql() turns every % into
     * this request's placeholder hash (wpdb::add_placeholder_escape()) and only
     * this request's query filter turns it back; a dump is run by a later
     * request, so the % is written back here.
     */
    private function sql_value($value) {
        global $wpdb;

        return "'" . $wpdb->remove_placeholder_escape(esc_sql((string) $value)) . "'";
    }

    private function write($text) {        fwrite($this->handle, $text);
    }
}
