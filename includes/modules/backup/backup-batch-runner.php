<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Resumable backup run: the same work Backup_Manager::create_system() does
 * in one call, split into steps whose whole state lives in a plain array
 * (the "cursor") that can be stored between requests.
 *
 * - start(): the cheap setup (validate type, backup_id, directory, the
 *   'running' repository row, SQL header, row counts for progress).
 * - step(): one unit of work - one page (DB_BATCH_SIZE rows) of one table
 *   in the 'database' phase, or the whole file archive in the 'files'
 *   phase (ZipArchive cannot continue an archive walk across requests).
 * - ready_to_finish() / finish(): the 'manifest' phase, which calls the
 *   same Backup_Manager::finalize_manifest() create_system() uses, so the
 *   checksum, download archive, history, notification and retention are
 *   identical either way.
 *
 * Two drivers use it: the admin batch commands (one step per browser call,
 * Start/Process_Backup_Batch_Command) and Backup_Scheduler (as many steps
 * as fit in its time budget per cron request).
 */
class ARNSMTCLARC_Backup_Batch_Runner {
    const DB_BATCH_SIZE = 500;

    /**
     * @return array|WP_Error The cursor of the new run.
     */
    public static function start($backup_type, $trigger) {
        $backup_type = sanitize_key($backup_type ?: 'full');
        $profiles = ARNSMTCLARC_Backup_Manager::profiles();
        if (!isset($profiles[$backup_type])) {
            return new WP_Error('arnsmtclarc_backup_invalid_type', __('Invalid backup type.', 'arn-smart-cleanup-and-recovery'));
        }
        $profile = $profiles[$backup_type];

        $backup_id = 'backup_' . gmdate('Ymd_His') . '_' . wp_generate_password(8, false, false);
        $dir = ARNSMTCLARC_Backup_Storage::backup_dir($backup_id);
        $manifest_path = $dir . 'manifest.json';

        ARNSMTCLARC_Backup_Repository::insert(array(
            'backup_id' => $backup_id,
            'backup_type' => $backup_type,
            'status' => 'running',
            'file_path' => $dir,
            'file_url' => ARNSMTCLARC_Backup_Storage::backup_url($backup_id),
            'manifest_json' => '{}',
            'created_at' => current_time('mysql'),
        ));

        $manifest = array(
            'backup_id' => $backup_id,
            'version' => ARNSMTCLARC_VERSION,
            'created_at' => gmdate('c'),
            'profile' => $backup_type,
            'label' => $profile['label'],
            'storage' => 'local',
            'site_url' => home_url('/'),
            'wp_version' => get_bloginfo('version'),
            'php_version' => PHP_VERSION,
            'database' => null,
            'files' => null,
            'restore_ready' => false,
            'trigger' => sanitize_key($trigger),
            'warnings' => array(),
            'archives' => array(),
        );

        $phases = array();
        $tables = array();
        $total_units = 0;

        if (!empty($profile['database'])) {
            $dumper = new ARNSMTCLARC_Backup_DB_Dumper();
            $tables = $dumper->table_list('all');
            $init = $dumper->write_header($dir . 'database.sql');
            if (is_wp_error($init)) {
                return ARNSMTCLARC_Backup_Manager::fail_manifest($backup_id, $dir, $manifest_path, $manifest, $init->get_error_message());
            }
            foreach ($tables as $table) {
                $total_units += $dumper->count_rows($table);
            }
            $phases[] = 'database';
        }

        if (!empty($profile['files'])) {
            $phases[] = 'files';
            $total_units += 1;
        }

        $phases[] = 'manifest';
        $total_units += 1;

        return array(
            'backup_id' => $backup_id,
            'backup_type' => $backup_type,
            'dir' => $dir,
            'manifest_path' => $manifest_path,
            'manifest' => $manifest,
            'phases' => $phases,
            'phase_index' => 0,
            'tables' => $tables,
            'table_index' => 0,
            'pk_cursor' => null,
            'rows_written' => 0,
            'processed_units' => 0,
            'total_units' => $total_units,
        );
    }

    public static function phase(array $cursor) {
        $phases = isset($cursor['phases']) && is_array($cursor['phases']) ? $cursor['phases'] : array('manifest');
        $phase_index = absint($cursor['phase_index'] ?? 0);
        return $phases[$phase_index] ?? 'manifest';
    }

    /** Every phase other than 'database' and 'files' is the final 'manifest' phase. */
    public static function ready_to_finish(array $cursor) {
        return !in_array(self::phase($cursor), array('database', 'files'), true);
    }

    /**
     * Advances the run by one 'database' or 'files' step and returns the new
     * cursor; call it only while ready_to_finish() is false. Throws on a
     * database dump error; the caller turns that into fail().
     */
    public static function step(array $cursor) {
        if (self::phase($cursor) === 'database') {
            return self::step_database($cursor);
        }
        return self::step_files($cursor);
    }

    /**
     * @return array|WP_Error The repository row, as create_system() returns it.
     */
    public static function finish(array $cursor) {
        $manifest = isset($cursor['manifest']) && is_array($cursor['manifest']) ? $cursor['manifest'] : array();
        return ARNSMTCLARC_Backup_Manager::finalize_manifest(
            sanitize_text_field($cursor['backup_id'] ?? ''),
            self::dir($cursor),
            self::manifest_path($cursor),
            $manifest,
            $manifest['trigger'] ?? 'manual'
        );
    }

    /**
     * @return WP_Error
     */
    public static function fail(array $cursor, $error_message) {
        $manifest = isset($cursor['manifest']) && is_array($cursor['manifest']) ? $cursor['manifest'] : array();
        return ARNSMTCLARC_Backup_Manager::fail_manifest(
            sanitize_text_field($cursor['backup_id'] ?? ''),
            self::dir($cursor),
            self::manifest_path($cursor),
            $manifest,
            $error_message
        );
    }

    public static function progress(array $cursor) {
        $total_units = absint($cursor['total_units'] ?? 0);
        $processed_units = absint($cursor['processed_units'] ?? 0);
        return $total_units > 0 ? (int) min(99, round(($processed_units / $total_units) * 100)) : 99;
    }

    private static function dir(array $cursor) {
        return sanitize_text_field($cursor['dir'] ?? '');
    }

    private static function manifest_path(array $cursor) {
        return sanitize_text_field($cursor['manifest_path'] ?? (self::dir($cursor) . 'manifest.json'));
    }

    private static function step_database(array $cursor) {
        $dumper = new ARNSMTCLARC_Backup_DB_Dumper();
        $dir = self::dir($cursor);
        $tables = isset($cursor['tables']) && is_array($cursor['tables']) ? $cursor['tables'] : array();
        $table_index = absint($cursor['table_index'] ?? 0);
        // 'pk_cursor' is the dumper's position in the current table
        // (Backup_DB_Dumper::dump_table_batch(): key values as hex, or a row
        // offset), or null when starting a fresh table - an int 0 would be
        // ambiguous with "first call", null is not.
        $pk_cursor = array_key_exists('pk_cursor', $cursor) ? $cursor['pk_cursor'] : null;

        if (!isset($tables[$table_index])) {
            // Nothing left to dump (e.g. zero tables) - advance straight past this phase.
            return self::finish_database_phase($cursor, $dumper, $dir, $tables);
        }

        $result = $dumper->dump_table_batch($dir . 'database.sql', $tables[$table_index], $pk_cursor, self::DB_BATCH_SIZE);
        if (is_wp_error($result)) {
            throw new Exception(esc_html( $result->get_error_message() ));
        }

        $written = absint($result['written']);
        $cursor['rows_written'] = absint($cursor['rows_written'] ?? 0) + $written;
        $cursor['processed_units'] = absint($cursor['processed_units'] ?? 0) + $written;
        $cursor['pk_cursor'] = $result['next_cursor'];

        if (empty($result['has_more'])) {
            $cursor['table_index'] = $table_index + 1;
            $cursor['pk_cursor'] = null;

            if (!isset($tables[$cursor['table_index']])) {
                return self::finish_database_phase($cursor, $dumper, $dir, $tables);
            }
        }

        return $cursor;
    }

    /**
     * Same manifest 'database' block Backup_DB_Dumper::dump() reports: the
     * table list and the rows actually written.
     */
    private static function finish_database_phase(array $cursor, ARNSMTCLARC_Backup_DB_Dumper $dumper, $dir, array $tables) {
        $footer = $dumper->write_footer($dir . 'database.sql');
        $manifest = isset($cursor['manifest']) && is_array($cursor['manifest']) ? $cursor['manifest'] : array();

        if (is_wp_error($footer)) {
            $manifest['warnings'][] = $footer->get_error_message();
        } else {
            $manifest['database'] = array(
                'file' => 'database.sql',
                'table_count' => count($tables),
                'row_count' => absint($cursor['rows_written'] ?? 0),
                'size' => file_exists($dir . 'database.sql') ? filesize($dir . 'database.sql') : 0,
                'tables' => $tables,
            );
            $manifest['archives'][] = 'database.sql';
        }

        $cursor['manifest'] = $manifest;
        $cursor['phase_index'] = absint($cursor['phase_index'] ?? 0) + 1;
        return $cursor;
    }

    private static function step_files(array $cursor) {
        $dir = self::dir($cursor);
        $backup_type = sanitize_key($cursor['backup_type'] ?? 'full');
        $profiles = ARNSMTCLARC_Backup_Manager::profiles();
        $file_scope = $profiles[$backup_type]['file_scope'] ?? 'full';

        $file_result = (new ARNSMTCLARC_Backup_File_Archiver())->archive($dir . 'files.zip', $file_scope);
        $manifest = isset($cursor['manifest']) && is_array($cursor['manifest']) ? $cursor['manifest'] : array();

        if (is_wp_error($file_result)) {
            $manifest['warnings'][] = $file_result->get_error_message();
        } else {
            $manifest['files'] = array(
                'file' => 'files.zip',
                'scope' => $file_scope,
                'file_count' => (int) $file_result['file_count'],
                'source_bytes' => (int) $file_result['bytes'],
                'archive_size' => (int) $file_result['size'],
            );
            $manifest['archives'][] = 'files.zip';
        }

        $cursor['manifest'] = $manifest;
        $cursor['processed_units'] = absint($cursor['processed_units'] ?? 0) + 1;
        $cursor['phase_index'] = absint($cursor['phase_index'] ?? 0) + 1;

        return $cursor;
    }
}
