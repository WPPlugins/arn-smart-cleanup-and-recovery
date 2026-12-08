<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.WP.AlternativeFunctions.file_system_operations_fclose, WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.WP.I18n.MissingTranslatorsComment, WordPress.WP.I18n.UnorderedPlaceholdersText
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Backup_Restore_Engine {
    /**
     * Seconds the restore lock and the maintenance window last without progress.
     * A running restore renews both (keep_alive()); when a request is killed
     * without reaching shutdown(), both end on their own after this time.
     */
    const ALIVE_TTL = 900;

    /**
     * The restore this request is running, or null. shutdown() finishes it when
     * the request dies on a time or memory limit and never reaches finally.
     *
     * @var array|null
     */
    private static $running = null;

    /** @var int When keep_alive() last renewed the lock and the maintenance window. */
    private static $last_keep_alive = 0;

    public static function restore($backup_id, $restore_database = true, $restore_files = false) {
        $mode = $restore_database && $restore_files ? 'safe_full' : ($restore_database ? 'database' : 'files');
        return self::safe_restore($backup_id, $mode, false);
    }

    public static function safe_restore($backup_id, $mode = 'safe_full', $maintenance_mode = true) {
        // Full database/file restore - gate before the pre-restore backup,
        // the lock, or any write happens.
        // backup_id is mixed-case - sanitize_text_field(), not sanitize_key()
        // (which would lowercase it and break the lookup).
        $backup_id = sanitize_text_field($backup_id);
        if (!ARNSMTCLARC_Backup_Manager::current_user_can_manage_backup($backup_id)) {
            return new WP_Error('arnsmtclarc_restore_permission', ARNSMTCLARC_Backup_Manager::permission_message());
        }
        $mode = ARNSMTCLARC_Disaster_Recovery_Center::sanitize_mode($mode);
        $plan = ARNSMTCLARC_Disaster_Recovery_Center::prepare_restore($backup_id, $mode);
        if (is_wp_error($plan)) {
            return $plan;
        }
        if (empty($plan['can_restore'])) {
            return new WP_Error('arnsmtclarc_restore_integrity_failed', __('Restore blocked because integrity verification failed.', 'arn-smart-cleanup-and-recovery'), $plan);
        }

        $lock = ARNSMTCLARC_Queue_Lock_Manager::acquire('restore', 'backup:' . $backup_id, self::ALIVE_TTL);
        if (is_wp_error($lock)) {
            return $lock;
        }

        $prefixes = self::restored_prefixes();
        self::$running = array(
            'backup_id' => $backup_id,
            'mode' => $mode,
            'lock_id' => $lock['lock_id'] ?? '',
            'maintenance' => '',
            // A database restore on the main site of a network rewrites the tables
            // of every site, so every site is put into maintenance.
            'maintenance_sites' => in_array($mode, array('safe_full', 'database'), true) ? array_keys(array_diff_key($prefixes, array(0 => ''))) : array(),
            'prefixes' => $prefixes,
            'staging' => '',
        );
        self::$last_keep_alive = time();
        register_shutdown_function(array(__CLASS__, 'shutdown'));

        $pre_restore_backup = null;
        $file_plan = null;
        $maintenance_enabled = false;
        $result = array(
            'backup_id' => $backup_id,
            'mode' => $mode,
            'database_restored' => false,
            'files_restored' => false,
            'options_restored' => false,
            'warnings' => array(),
            'pre_restore_backup_id' => '',
            'verify' => array(),
        );

        try {
            if ($maintenance_mode) {
                $reason = sprintf(__('Restoring backup %s', 'arn-smart-cleanup-and-recovery'), $backup_id);
                self::maintenance('enable', self::$running['maintenance_sites'], $reason);
                $maintenance_enabled = true;
                self::$running['maintenance'] = $reason;
            }

            $pre_restore_backup = ARNSMTCLARC_Backup_Manager::create_system('database', 'before_restore');
            if (is_wp_error($pre_restore_backup)) {
                throw new Exception(sprintf(esc_html__('Pre-restore safety backup failed: %s', 'arn-smart-cleanup-and-recovery'), esc_html( $pre_restore_backup->get_error_message() )));
            }
            $result['pre_restore_backup_id'] = $pre_restore_backup['backup_id'] ?? '';
            self::keep_alive(true);

            $row = ARNSMTCLARC_Backup_Repository::get($backup_id);
            if (!$row || empty($row['restore_ready'])) {
                throw new Exception(esc_html__('Backup is not restore-ready.', 'arn-smart-cleanup-and-recovery'));
            }

            $dir = trailingslashit($row['file_path']);
            $manifest = $row['manifest'];

            // Prepare file access before a full restore can replace any database data.
            if (in_array($mode, array('safe_full', 'uploads', 'files'), true) && !empty($manifest['files']['file'])) {
                $scope = $mode === 'uploads' ? 'uploads' : ($mode === 'files' ? 'files' : 'full');
                if (!ARNSMTCLARC_Backup_Manager::current_user_can_manage_type('files')) {
                    // A network site administrator never writes shared plugin/theme code.
                    $scope = 'uploads';
                }
                $prepared = self::prepare_file_restore($dir . basename($manifest['files']['file']), $scope);
                if (is_wp_error($prepared)) {
                    throw new Exception(esc_html( $prepared->get_error_message() ));
                }
                $file_plan = $prepared;
                self::$running['staging'] = $prepared['staging'];
            }

            if (($mode === 'safe_full' || $mode === 'database') && !empty($manifest['database']['file'])) {
                $db_result = self::restore_database($dir . basename($manifest['database']['file']), 'all');
                if (is_wp_error($db_result)) {
                    throw new Exception(esc_html( $db_result->get_error_message() ));
                }
                $result['database_restored'] = true;
                $result['database_statements'] = $db_result['statements'];
                $result['database_statement_failures'] = $db_result['failed'];
                if ($db_result['failed'] > 0) {
                    $result['warnings'][] = sprintf(
                        /* translators: 1: failed statement count, 2: total statement count */
                        __('%1$d of %2$d database statements failed during restore - see database_statement_errors for details.', 'arn-smart-cleanup-and-recovery'),
                        $db_result['failed'],
                        $db_result['statements']
                    );
                    $result['database_statement_errors'] = $db_result['errors'];
                }
            }

            if ($mode === 'options' && !empty($manifest['database']['file'])) {
                $option_result = self::restore_database($dir . basename($manifest['database']['file']), 'options');
                if (is_wp_error($option_result)) {
                    throw new Exception(esc_html( $option_result->get_error_message() ));
                }
                $result['options_restored'] = true;
                $result['database_statements'] = $option_result['statements'];
                $result['database_statement_failures'] = $option_result['failed'];
                if ($option_result['failed'] > 0) {
                    $result['warnings'][] = sprintf(
                        /* translators: 1: failed statement count, 2: total statement count */
                        __('%1$d of %2$d database statements failed during restore - see database_statement_errors for details.', 'arn-smart-cleanup-and-recovery'),
                        $option_result['failed'],
                        $option_result['statements']
                    );
                    $result['database_statement_errors'] = $option_result['errors'];
                }
            }

            if ($file_plan !== null) {
                $file_result = self::restore_files($file_plan);
                if (is_wp_error($file_result)) {
                    throw new Exception(esc_html( $file_result->get_error_message() ));
                }
                $result['files_restored'] = true;
                $result['files_extracted'] = $file_result['extracted'];
                $result['files_failed'] = $file_result['failed'];
                if ($file_result['failed'] > 0) {
                    $result['warnings'][] = sprintf(
                        /* translators: %d: number of files */
                        _n('%d file from the backup could not be written and was skipped.', '%d files from the backup could not be written and were skipped.', $file_result['failed'], 'arn-smart-cleanup-and-recovery'),
                        $file_result['failed']
                    );
                }
            }

            $result['verify'] = self::verify_after_restore($backup_id, $mode);

            ARNSMTCLARC_Logger::warning('backup_restore', 'Safe restore executed.', $result);
            ARNSMTCLARC_History_Repository::add('restore_completed', $backup_id, $result);
            ARNSMTCLARC_Notification_Hub::dispatch('restore_completed', array(
                'severity' => 'warning',
                // No backup ID in notifications: they leave the site.
                'message' => sprintf(__('Restore completed (mode: %s).', 'arn-smart-cleanup-and-recovery'), $mode),
                'mode' => $mode,
            ));

            return $result;
        } catch (Throwable $e) {
            $result['warnings'][] = $e->getMessage();
            ARNSMTCLARC_Logger::error('backup_restore', 'Safe restore failed.', array('backup_id' => $backup_id, 'mode' => $mode, 'error' => $e->getMessage()));
            ARNSMTCLARC_History_Repository::add('restore_failed', $backup_id, $result);
            ARNSMTCLARC_Notification_Hub::dispatch('restore_failed', array(
                'severity' => 'critical',
                'message' => sprintf(__('Restore failed (mode: %s): %s', 'arn-smart-cleanup-and-recovery'), $mode, $e->getMessage()),
                'mode' => $mode,
            ));
            return new WP_Error('arnsmtclarc_restore_failed', $e->getMessage(), $result);
        } finally {
            if ($file_plan !== null) {
                $file_plan['zip']->close();
                $file_plan['filesystem']->delete($file_plan['staging'], true);
            }
            ARNSMTCLARC_Queue_Lock_Manager::release($lock['lock_id'] ?? '');
            if ($maintenance_enabled) {
                self::maintenance('disable', self::$running['maintenance_sites']);
            }
            self::$running = null;
        }
    }

    /**
     * Renews the restore lock and the maintenance window while the restore makes
     * progress: at most once a minute, or now when $now is true.
     */
    private static function keep_alive($now = false) {
        if (self::$running === null || (!$now && time() - self::$last_keep_alive < MINUTE_IN_SECONDS)) {
            return;
        }

        self::$last_keep_alive = time();
        ARNSMTCLARC_Queue_Lock_Manager::extend(self::$running['lock_id'], self::ALIVE_TTL);
        if (self::$running['maintenance'] !== '') {
            self::maintenance('refresh', self::$running['maintenance_sites'] ?? array(), self::$running['maintenance']);
        }
    }

    /**
     * Switches maintenance on ('enable'), renews it ('refresh') or ends it
     * ('disable') on this site and on the other sites in $sites, the sites a
     * database restore on the main site of a network rewrites as well.
     *
     * @param int[] $sites
     */
    private static function maintenance($action, array $sites, $reason = '') {
        foreach (array_merge(array(0), $sites) as $site_id) {
            if ($site_id) {
                switch_to_blog($site_id);
            }
            if ($action === 'enable') {
                ARNSMTCLARC_Emergency_Maintenance_Mode::enable($reason);
            } elseif ($action === 'refresh') {
                ARNSMTCLARC_Emergency_Maintenance_Mode::refresh($reason);
            } else {
                ARNSMTCLARC_Emergency_Maintenance_Mode::disable();
            }
            if ($site_id) {
                restore_current_blog();
            }
        }
    }

    /**
     * Shutdown handler of a restore request. A restore that ended normally has
     * already cleared self::$running in finally. When the request died on a time
     * or memory limit, the lock is released, maintenance ends, the temporary
     * options table and restore folder are removed and the failure is recorded,
     * so the site does not stay in maintenance and a new restore can start.
     */
    public static function shutdown() {
        global $wpdb, $wp_filesystem;

        if (self::$running === null) {
            return;
        }
        $running = self::$running;
        self::$running = null;

        try {
            $error = error_get_last();
            $message = sprintf(
                /* translators: %s: PHP error message, or "unknown" */
                __('The restore request stopped before the restore finished (%s). Check the site and restore the pre-restore safety backup if needed.', 'arn-smart-cleanup-and-recovery'),
                is_array($error) ? sanitize_text_field((string) $error['message']) : __('unknown', 'arn-smart-cleanup-and-recovery')
            );

            foreach (self::options_copy_tables($running['prefixes'] ?? self::restored_prefixes()) as $table) {
                $wpdb->query('DROP TABLE IF EXISTS `' . esc_sql($table) . '`'); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- temporary table of this restore.
            }
            if ($running['staging'] !== '' && $wp_filesystem) {
                $wp_filesystem->delete($running['staging'], true);
            }
            ARNSMTCLARC_Queue_Lock_Manager::release($running['lock_id']);
            if ($running['maintenance'] !== '') {
                self::maintenance('disable', $running['maintenance_sites'] ?? array());
            }

            ARNSMTCLARC_Logger::error('backup_restore', 'Safe restore stopped.', array('backup_id' => $running['backup_id'], 'mode' => $running['mode'], 'error' => $message));
            ARNSMTCLARC_History_Repository::add('restore_failed', $running['backup_id'], array(
                'backup_id' => $running['backup_id'],
                'mode' => $running['mode'],
                'warnings' => array($message),
            ));
        } catch (Throwable $e) {
            // Nothing else can be done at shutdown; the lock and maintenance end on their own.
            unset($e);
        }
    }

    private static function restore_database($file, $scope = 'all') {
        global $wpdb;
        if (!file_exists($file) || !is_readable($file)) {
            return new WP_Error('arnsmtclarc_restore_db_missing', __('Database backup file is missing.', 'arn-smart-cleanup-and-recovery'));
        }

        $handle = fopen($file, 'rb');
        if (!$handle) {
            return new WP_Error('arnsmtclarc_restore_db_open_failed', __('Could not open database backup file.', 'arn-smart-cleanup-and-recovery'));
        }

        $buffer = '';
        $statements = 0;
        $failed = 0;
        $errors = array();
        $option_table = $wpdb->options;
        $prefixes = self::prefixes();
        $kept_tables = array_merge(self::kept_tables(), self::options_copy_tables($prefixes));
        // A full restore writes each options table into a copy that replaces the live
        // table in one step at the end (swap_options_table()): WordPress cannot load
        // any page of a site while its options table is missing, and the maintenance
        // flag lives in it. On the main site of a network the dump holds the options
        // table of every site (restored_prefixes()).
        $options_copies = array();
        if ($scope === 'all') {
            foreach ($prefixes as $prefix) {
                $options_copies[$prefix . 'options'] = $prefix . 'arnsmtclarc_restore_options';
            }
        }
        $options_copied = array();
        while (($line = fgets($handle)) !== false) {
            $trimmed = trim($line);
            if ($trimmed === '' || strpos($trimmed, '--') === 0) {
                continue;
            }
            $buffer .= $line;
            if (substr(rtrim($line), -1) === ';') {
                $sql = trim($buffer);
                $buffer = '';
                if ($sql === '') {
                    continue;
                }
                if (preg_match('/^(?:DROP\s+TABLE\s+IF\s+EXISTS|CREATE\s+TABLE|INSERT\s+INTO)\s+`([^`]+)`/i', $sql, $target)) {
                    if (in_array($target[1], $kept_tables, true)) {
                        continue;
                    }
                    $live = $target[1];
                    if ($live === $option_table || isset($options_copies[$live])) {
                        // The maintenance flag belongs to the restore running now, never to
                        // the backup (a pre-restore safety backup holds it switched on).
                        if (strpos($sql, ",'" . ARNSMTCLARC_Emergency_Maintenance_Mode::OPTION_KEY . "',") !== false) {
                            continue;
                        }
                        // Only a dump that recreates an options table (DROP or CREATE first)
                        // writes into its copy; rows alone go to the live table as before.
                        if (isset($options_copies[$live]) && (isset($options_copied[$live]) || !preg_match('/^INSERT/i', $sql))) {
                            $sql = preg_replace('/`' . preg_quote($live, '/') . '`/', '`' . $options_copies[$live] . '`', $sql, 1);
                            $options_copied[$live] = $options_copies[$live];
                        }
                    }
                }
                if ($scope === 'options') {
                    if (stripos($sql, 'INSERT INTO `' . $option_table . '`') !== 0) {
                        continue;
                    }
                    $sql = preg_replace('/^INSERT\s+INTO/i', 'REPLACE INTO', $sql, 1);
                }
                $query_result = $wpdb->query($sql); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is restored from trusted local backup selected by administrator.
                $statements++;
                if ($query_result === false) {
                    $failed++;
                    if (count($errors) < 50) {
                        $errors[] = sanitize_text_field($wpdb->last_error ?: __('Unknown database error.', 'arn-smart-cleanup-and-recovery'));
                    }
                }
                self::keep_alive();
            }
        }
        fclose($handle);

        foreach ($options_copied as $live => $copy) {
            $swapped = self::swap_options_table($copy, $live);
            if (is_wp_error($swapped)) {
                $failed++;
                $errors[] = $swapped->get_error_message();
            }
        }
        // Cached options, transients and queries describe the database before the restore.
        wp_cache_flush();

        return array('statements' => $statements, 'failed' => $failed, 'errors' => $errors);
    }

    /**
     * Names of the temporary tables a full restore uses for the options table of
     * each site in $prefixes: the restored copy and, during the swap, the replaced
     * live table. They are never restored from a backup themselves.
     *
     * @param array<int,string> $prefixes
     * @return string[]
     */
    private static function options_copy_tables(array $prefixes) {
        $tables = array();
        foreach ($prefixes as $prefix) {
            $tables[] = $prefix . 'arnsmtclarc_restore_options';
            $tables[] = $prefix . 'arnsmtclarc_restore_options_old';
        }
        return $tables;
    }

    /**
     * Puts the restored options table $copy in place of the live table $live with
     * a single RENAME TABLE, so no request ever finds the options table missing.
     * The maintenance flag of the running restore is carried over first. A copy
     * without the site address is not used: the live options stay as they are.
     *
     * @return true|WP_Error
     */
    private static function swap_options_table($copy, $live) {
        global $wpdb;
        $old = $copy . '_old';

        $ready = (int) $wpdb->get_var("SELECT COUNT(*) FROM `{$copy}` WHERE option_name = 'siteurl'"); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- fixed table name of this plugin.
        if ($ready < 1) {
            $wpdb->query("DROP TABLE IF EXISTS `{$copy}`"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- temporary table of this restore.
            return new WP_Error('arnsmtclarc_restore_options_incomplete', __('The options table in the backup could not be restored, so the current options were kept.', 'arn-smart-cleanup-and-recovery'));
        }

        if (self::$running !== null && self::$running['maintenance'] !== '') {
            $wpdb->query($wpdb->prepare(
                "INSERT INTO `{$copy}` (option_name, option_value, autoload) SELECT option_name, option_value, autoload FROM `{$live}` WHERE option_name = %s", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- core options table and the restore's own copy.
                ARNSMTCLARC_Emergency_Maintenance_Mode::OPTION_KEY
            ));
        }

        $wpdb->query("DROP TABLE IF EXISTS `{$old}`"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- temporary table of this restore.
        if ($wpdb->query("RENAME TABLE `{$live}` TO `{$old}`, `{$copy}` TO `{$live}`") === false) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- core options table and the restore's own copy.
            $error = sanitize_text_field($wpdb->last_error);
            $wpdb->query("DROP TABLE IF EXISTS `{$copy}`"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- temporary table of this restore.
            return new WP_Error('arnsmtclarc_restore_options_swap_failed', sprintf(
                /* translators: %s: database error */
                __('The restored options table could not replace the current one (%s), so the current options were kept.', 'arn-smart-cleanup-and-recovery'),
                $error
            ));
        }
        $wpdb->query("DROP TABLE IF EXISTS `{$old}`"); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- temporary table of this restore.

        return true;
    }

    /**
     * The plugin's own tables a database restore leaves as they are: the list
     * of backups (it must match the backup files on disk, including the safety
     * backup taken right before this restore), the background jobs and the
     * locks (this restore holds one). Restoring them from an older dump would
     * bring back deleted backups without files and their copy jobs, and hide
     * newer backups. The same tables of ARN DualFix Pro (arndualfix_) are kept
     * too, and on the main site of a network those of every site, whose tables
     * the main site's dump holds: a restore never changes the backup list of
     * another installation.
     *
     * @return string[]
     */
    private static function kept_tables() {
        $tables = array();
        foreach (self::prefixes() as $prefix) {
            foreach (array('arnsmtclarc_', 'arndualfix_') as $plugin) {
                foreach (array('backups', 'queue_jobs', 'locks') as $name) {
                    $tables[] = $prefix . $plugin . $name;
                }
            }
        }
        return $tables;
    }

    /**
     * Table prefixes of the sites whose tables a database restore of this site
     * rewrites, keyed by site ID (0 for this site): this site's, and on the main
     * site of a network every other site's too, because the main site's dump
     * holds every table that starts with the network's base prefix
     * (Backup_DB_Dumper::tables()).
     *
     * @return array<int,string>
     */
    private static function restored_prefixes() {
        global $wpdb;
        $prefixes = array(0 => $wpdb->prefix);
        if (is_multisite() && $wpdb->prefix === $wpdb->base_prefix) {
            $current = get_current_blog_id();
            foreach (get_sites(array('fields' => 'ids', 'number' => 0)) as $site_id) {
                if ((int) $site_id !== $current) {
                    $prefixes[(int) $site_id] = $wpdb->get_blog_prefix($site_id);
                }
            }
        }
        return $prefixes;
    }

    /**
     * restored_prefixes() of the running restore, read once when it started: the
     * site list itself (wp_blogs) is among the tables a network restore rewrites.
     *
     * @return array<int,string>
     */
    private static function prefixes() {
        return self::$running['prefixes'] ?? self::restored_prefixes();
    }

    private static function prepare_file_restore($zip_file, $scope) {
        if (!class_exists('ZipArchive')) {
            return new WP_Error('arnsmtclarc_restore_zip_missing', __('PHP ZipArchive extension is required for file restore.', 'arn-smart-cleanup-and-recovery'));
        }
        if (!file_exists($zip_file)) {
            return new WP_Error('arnsmtclarc_restore_files_missing', __('Files backup archive is missing.', 'arn-smart-cleanup-and-recovery'));
        }

        $zip = new ZipArchive();
        if ($zip->open($zip_file) !== true) {
            return new WP_Error('arnsmtclarc_restore_zip_open_failed', __('Could not open files backup archive.', 'arn-smart-cleanup-and-recovery'));
        }

        $targets = self::restore_targets($scope);
        if (empty($targets)) {
            $zip->close();
            return new WP_Error('arnsmtclarc_restore_no_target', __('WordPress gives no folder to restore the selected files into.', 'arn-smart-cleanup-and-recovery'));
        }

        $parents = array();
        $context = '';
        foreach ($targets as $root => $target) {
            if (is_dir($target)) {
                // The folder WordPress gives may itself be a link (shared uploads on
                // many hosts); only what lies below it is checked.
                $parent = $target;
            } else {
                $parent = self::existing_directory(dirname($target));
                if ($parent === '' || !self::destination_is_safe($target, $parent)) {
                    continue;
                }
            }
            $parents[$root] = $parent;
            if ($context === '') {
                // WordPress tests direct access by creating a file in an existing directory.
                $context = $parent;
            }
        }
        if ($context === '') {
            $zip->close();
            return new WP_Error('arnsmtclarc_restore_no_target', __('WordPress gives no safe folder to restore the selected files into.', 'arn-smart-cleanup-and-recovery'));
        }

        $filesystem = self::filesystem($context);
        if (is_wp_error($filesystem)) {
            $zip->close();
            return $filesystem;
        }

        $writable = array();
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            $destination = self::entry_destination($name, $targets);
            $root = explode('/', $name, 2)[0];
            $parent = $parents[$root] ?? '';
            if ($destination === '' || $parent === '' || !self::destination_is_safe($destination, $parent)) {
                continue;
            }

            $is_directory = substr($name, -1) === '/';
            $directory = self::existing_directory($is_directory ? $destination : dirname($destination));
            if (!isset($writable[$directory])) {
                $writable[$directory] = $directory !== '' && $filesystem->is_writable($directory);
            }
            if (
                !$writable[$directory]
                || ($filesystem->exists($destination) && $is_directory !== $filesystem->is_dir($destination))
            ) {
                $zip->close();
                return new WP_Error('arnsmtclarc_restore_target_unwritable', __('A backup file destination cannot be written. Check the file permissions or restore the files manually.', 'arn-smart-cleanup-and-recovery'));
            }
        }
        if (!$writable) {
            $zip->close();
            return new WP_Error('arnsmtclarc_restore_no_target', __('WordPress gives no safe folder to restore the selected files into.', 'arn-smart-cleanup-and-recovery'));
        }

        // Each file is first unpacked into a private folder inside this plugin's
        // backup folder, then moved by WP_Filesystem to the folder WordPress gives
        // for its archive root. Nothing is ever unpacked into wp-content itself.
        $staging = ARNSMTCLARC_Backup_Storage::base_dir() . 'restore-' . wp_generate_password(12, false) . '/';
        if (!wp_mkdir_p($staging)) {
            $zip->close();
            return new WP_Error('arnsmtclarc_restore_staging_failed', __('The temporary restore folder could not be created inside the backup folder.', 'arn-smart-cleanup-and-recovery'));
        }

        return array(
            'zip' => $zip,
            'targets' => $targets,
            'parents' => $parents,
            'filesystem' => $filesystem,
            'staging' => $staging,
        );
    }

    private static function restore_files(array $plan) {
        $zip = $plan['zip'];
        $targets = $plan['targets'];
        $parents = $plan['parents'];
        $filesystem = $plan['filesystem'];
        $staging = $plan['staging'];

        $extracted = 0;
        $failed = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            self::keep_alive();
            $name = (string) $zip->getNameIndex($i);
            $destination = self::entry_destination($name, $targets);
            if ($destination === '') {
                continue;
            }
            $root = explode('/', $name, 2)[0];
            $parent = $parents[$root] ?? '';
            if ($parent === '' || !self::destination_is_safe($destination, $parent)) {
                $failed++;
                continue;
            }

            if (substr($name, -1) === '/') {
                if (wp_mkdir_p($destination)) {
                    $extracted++;
                } else {
                    $failed++;
                }
                continue;
            }

            if (!$zip->extractTo($staging, $name)) {
                $failed++;
                continue;
            }
            $staged = $staging . $name;
            // Recheck after unpacking. WP_Filesystem::move() with overwrite must
            // never follow a link or replace an existing folder with a file.
            if (!self::destination_is_safe($destination, $parent) || $filesystem->is_dir($destination)) {
                $filesystem->delete($staged);
                $failed++;
                continue;
            }
            if (wp_mkdir_p(dirname($destination)) && $filesystem->move($staged, $destination, true)) {
                $extracted++;
            } else {
                if ($filesystem->exists($staged)) {
                    $filesystem->delete($staged);
                }
                $failed++;
            }
        }

        if ($extracted === 0) {
            return new WP_Error('arnsmtclarc_restore_extract_failed', __('No files were extracted for the selected restore mode.', 'arn-smart-cleanup-and-recovery'));
        }

        return array('extracted' => $extracted, 'failed' => $failed);
    }

    /**
     * Folders a restore may write, keyed by archive root name, all taken from
     * WordPress at run time (Backup_File_Archiver::root_folders()). Uploads are
     * this site's own uploads folder (uploads/sites/<n> on a network site), so a
     * site's restore never overwrites another site's media.
     *
     * @return array<string,string>
     */
    private static function restore_targets($scope) {
        $folders = ARNSMTCLARC_Backup_File_Archiver::root_folders();
        $targets = array();

        foreach (ARNSMTCLARC_Backup_File_Archiver::scope_roots($scope) as $name) {
            $target = rtrim(wp_normalize_path($folders[$name]), '/');
            if ($target !== '' && !preg_match('/^[A-Za-z]:$/D', $target)) {
                $targets[$name] = $target;
            }
        }

        return $targets;
    }

    /**
     * Where one archive entry is written: its first folder picks the target
     * folder, the rest is the path inside it. '' for an entry outside the
     * allowed roots, an unsafe name, an absolute path, or a path with '.' or
     * '..' segments. The filesystem path is checked separately before writing.
     */
    private static function entry_destination($name, array $targets) {
        if ($name === '' || $name[0] === '/' || strpos($name, '\\') !== false || strpos($name, "\0") !== false || self::entry_unsafe($name)) {
            return '';
        }

        $segments = explode('/', rtrim($name, '/'));
        $root = array_shift($segments);
        if (!isset($targets[$root]) || empty($segments)) {
            return '';
        }

        foreach ($segments as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return '';
            }
            if (DIRECTORY_SEPARATOR === '\\' && rtrim($segment, ' .') !== $segment) {
                return '';
            }
        }

        $destination = $targets[$root] . '/' . implode('/', $segments);
        if (strpos(wp_normalize_path($destination), $targets[$root] . '/') !== 0) {
            return '';
        }

        return $destination;
    }

    private static function existing_directory($path) {
        $path = wp_normalize_path($path);
        while (!is_dir($path)) {
            $parent = wp_normalize_path(dirname($path));
            if ($parent === $path || $parent === '.') {
                return '';
            }
            $path = $parent;
        }
        return $path;
    }

    /**
     * Walk back to the existing parent of the WordPress target. Each existing
     * component must resolve to its expected location, including on systems
     * where a directory junction is not reported by is_link().
     */
    private static function destination_is_safe($path, $parent) {
        $parent = rtrim($parent, '/');
        if (strpos($path, $parent . '/') !== 0) {
            return false;
        }
        $physical_parent = realpath($parent . '/');
        if ($physical_parent === false) {
            return false;
        }
        $physical_parent = rtrim(wp_normalize_path($physical_parent), '/');

        while (rtrim($path, '/') !== $parent) {
            clearstatcache(true, $path);
            if (is_link($path)) {
                return false;
            }
            if (file_exists($path)) {
                $resolved = realpath($path);
                if ($resolved === false) {
                    return false;
                }
                $resolved = wp_normalize_path($resolved);
                $expected = $physical_parent . substr($path, strlen($parent));
                $matches = DIRECTORY_SEPARATOR === '\\' ? strcasecmp($resolved, $expected) === 0 : $resolved === $expected;
                if (!$matches) {
                    return false;
                }
            }
            $path = wp_normalize_path(dirname($path));
        }
        return true;
    }

    /**
     * WP_Filesystem for writing restored files. Only the direct method is used:
     * a restore runs in an AJAX request where no FTP credentials can be asked
     * for, and the archive is unpacked on this server.
     *
     * @return WP_Filesystem_Base|WP_Error
     */
    private static function filesystem($context) {
        global $wp_filesystem;

        if (!function_exists('WP_Filesystem')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }

        if (get_filesystem_method(array(), $context) !== 'direct' || !WP_Filesystem(false, $context) || !$wp_filesystem) {
            return new WP_Error('arnsmtclarc_restore_filesystem', __('WordPress cannot write files directly on this server, so files cannot be restored automatically. Download the backup and restore the files manually.', 'arn-smart-cleanup-and-recovery'));
        }

        return $wp_filesystem;
    }

    private static function entry_unsafe($name) {
        $name = wp_normalize_path((string) $name);
        if ($name === '' || strpos($name, '../') !== false || strpos($name, '..\\') !== false || strpos($name, ':') !== false) {
            return true;
        }
        // The same folders Backup_File_Archiver never archives: a backup folder of this
        // plugin or of DualFix (the private backups-<suffix> folders) anywhere, and the
        // temporary folders at the top of uploads. Folders named "cache" or "logs"
        // inside plugin and theme code are restored (Elementor keeps core files there).
        if (preg_match('#(^|/)(dualfix|arnsmtclarc)/backups(-[a-z0-9]+)?(/|$)#i', $name)) {
            return true;
        }
        return (bool) preg_match('#^uploads/(cache|upgrade|debug|logs|tmp|temp)(/|$)#', $name);
    }

    private static function verify_after_restore($backup_id, $mode) {
        $integrity = ARNSMTCLARC_Restore_Integrity_Verifier::verify($backup_id);
        $locks = ARNSMTCLARC_Queue_Lock_Manager::active();
        return array(
            'integrity_ready' => !is_wp_error($integrity) && !empty($integrity['restore_ready']),
            'mode' => $mode,
            'active_locks_after_restore' => count($locks),
            'checked_at' => current_time('mysql'),
        );
    }
}
