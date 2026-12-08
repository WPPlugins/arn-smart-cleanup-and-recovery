<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Backup_Manager {
    const CHECKSUM_SCHEME = 'sha256-db-v2';

    /** Backup types that hold only the current site's own data on a non-main network site. */
    const SITE_SCOPED_TYPES = array('database', 'uploads');

    /**
     * Backups taken by "Backup before cleanup" have their own retention: the
     * latest ones are kept, and they never push other backups out of
     * "Retention count" (user decision 2026-11-05, DFX-F-017).
     */
    const BEFORE_CLEANUP_KEEP = 3;

    /**
     * A pending or running backup older than this was abandoned (closed
     * browser tab, request time limit): nothing else finishes it, so
     * retention trims it like a failed one.
     */
    const ABANDONED_AFTER = DAY_IN_SECONDS;

    /**
     * Who may create, download, verify, restore or delete a backup of $type.
     *
     * Single site: an administrator (manage_options). Multisite: plugins,
     * themes and mu-plugins are shared by the whole network, and the main
     * site's database dump and uploads folder hold every site's data (network
     * tables, uploads/sites/*), so those backups belong to a Super Admin
     * (manage_network_options). The administrator of any other site may back
     * up and restore only that site's own tables (database) and its own
     * uploads/sites/<n> folder (uploads).
     */
    public static function current_user_can_manage_type($type) {
        if (!is_multisite()) {
            return current_user_can('manage_options');
        }
        if (current_user_can('manage_network_options')) {
            return true;
        }
        return !is_main_site()
            && in_array(sanitize_key((string) $type), self::SITE_SCOPED_TYPES, true)
            && current_user_can('manage_options');
    }

    /** Same rule for an existing backup, decided by the type stored in its repository row. */
    public static function current_user_can_manage_backup($backup_id) {
        $row = ARNSMTCLARC_Backup_Repository::get($backup_id);
        return is_array($row) && self::current_user_can_manage_type($row['backup_type'] ?? '');
    }

    public static function permission_message() {
        return is_multisite()
            ? __('Permission denied. On a multisite network only a Super Admin can manage network-wide backups (plugins, themes, the main site); a site administrator can back up and restore only the database and uploads of their own site.', 'arn-smart-cleanup-and-recovery')
            : __('Permission denied.', 'arn-smart-cleanup-and-recovery');
    }

    public static function profiles() {
        return array(
            'database' => array('label' => __('Database Backup', 'arn-smart-cleanup-and-recovery'), 'database' => true, 'files' => false, 'file_scope' => 'none'),
            'uploads' => array('label' => __('Uploads Backup', 'arn-smart-cleanup-and-recovery'), 'database' => false, 'files' => true, 'file_scope' => 'uploads'),
            'files' => array('label' => __('Plugins + Themes Backup', 'arn-smart-cleanup-and-recovery'), 'database' => false, 'files' => true, 'file_scope' => 'files'),
            'full' => array('label' => __('Full WordPress Backup', 'arn-smart-cleanup-and-recovery'), 'database' => true, 'files' => true, 'file_scope' => 'full'),
        );
    }

    public static function create($backup_type = 'full') {
        if (!self::current_user_can_manage_type($backup_type)) {
            return new WP_Error('arnsmtclarc_backup_permission', self::permission_message());
        }
        return self::create_system($backup_type, 'manual');
    }

    /**
     * Backup & Restore > Storage & Retention "Backup before cleanup": a database backup taken right
     * before a cleanup run (Confirm Cleanup and Auto Mode). Nothing happens while
     * the setting is off; a WP_Error stops the cleanup.
     *
     * @return true|array|WP_Error
     */
    public static function backup_before_cleanup() {
        $settings = ARNSMTCLARC_Settings_Manager::get_settings();
        if (empty($settings['backup_before_cleanup'])) {
            return true;
        }

        return self::create_system('database', 'before_cleanup');
    }

    public static function create_system($backup_type = 'full', $trigger = 'system') {
        // Single-request backup: Create_Backup_Command and the pre-restore
        // safety backup. Scheduled backups use Backup_Batch_Runner instead.
        $backup_type = sanitize_key($backup_type ?: 'full');
        $profiles = self::profiles();
        if (!isset($profiles[$backup_type])) {
            return new WP_Error('arnsmtclarc_backup_invalid_type', __('Invalid backup type.', 'arn-smart-cleanup-and-recovery'));
        }

        $profile = $profiles[$backup_type];
        $backup_id = 'backup_' . gmdate('Ymd_His') . '_' . wp_generate_password(8, false, false);
        $dir = ARNSMTCLARC_Backup_Storage::backup_dir($backup_id);
        $manifest_path = $dir . 'manifest.json';
        $started = current_time('mysql');

        ARNSMTCLARC_Backup_Repository::insert(array(
            'backup_id' => $backup_id,
            'backup_type' => $backup_type,
            'status' => 'running',
            'file_path' => $dir,
            'file_url' => ARNSMTCLARC_Backup_Storage::backup_url($backup_id),
            'manifest_json' => '{}',
            'created_at' => $started,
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

        try {
            if (!empty($profile['database'])) {
                $db_file = $dir . 'database.sql';
                $db_result = (new ARNSMTCLARC_Backup_DB_Dumper())->dump($db_file, 'all');
                if (is_wp_error($db_result)) {
                    $manifest['warnings'][] = $db_result->get_error_message();
                } else {
                    $manifest['database'] = array(
                        'file' => 'database.sql',
                        'table_count' => (int) $db_result['table_count'],
                        'row_count' => (int) $db_result['row_count'],
                        'size' => (int) $db_result['size'],
                        'tables' => $db_result['tables'],
                    );
                    $manifest['archives'][] = 'database.sql';
                }
            }

            if (!empty($profile['files'])) {
                $zip_file = $dir . 'files.zip';
                $file_result = (new ARNSMTCLARC_Backup_File_Archiver())->archive($zip_file, $profile['file_scope']);
                if (is_wp_error($file_result)) {
                    $manifest['warnings'][] = $file_result->get_error_message();
                } else {
                    $manifest['files'] = array(
                        'file' => 'files.zip',
                        'scope' => $profile['file_scope'],
                        'file_count' => (int) $file_result['file_count'],
                        'source_bytes' => (int) $file_result['bytes'],
                        'archive_size' => (int) $file_result['size'],
                    );
                    $manifest['archives'][] = 'files.zip';
                }
            }

            return self::finalize_manifest($backup_id, $dir, $manifest_path, $manifest, $trigger);
        } catch (Throwable $e) {
            return self::fail_manifest($backup_id, $dir, $manifest_path, $manifest, $e->getMessage());
        }
    }

    /**
     * The tail end of a backup run (manifest write, download archive,
     * checksum, repository update, logging/history/notification, retention)
     * - a public method so Backup_Batch_Runner (admin batch and scheduled
     * backups) can call the SAME finalize logic create_system() uses,
     * instead of a second, easy-to-drift copy.
     */
    public static function finalize_manifest($backup_id, $dir, $manifest_path, array $manifest, $trigger) {
        $manifest['completed_at'] = gmdate('c');
        $manifest['restore_ready'] = (!empty($manifest['database']) || !empty($manifest['files']));

        // A manifest.json must exist on disk BEFORE build_download_archive()
        // runs, since that method zips up whatever manifest.json/database.sql/
        // files.zip already exist in the backup directory - this first
        // write is deliberately checksum-less, it's just so the archive
        // has a manifest snapshot inside it (a manifest referencing its
        // own not-yet-built archive filename would be circular anyway).
        file_put_contents($manifest_path, wp_json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $archive_path = self::build_download_archive($backup_id, $dir);
        if ($archive_path && file_exists($archive_path)) {
            $manifest['download_archive'] = basename($archive_path);
        }

        // Store the archive hashes in both copies of the manifest. Restore checks
        // the disk copy against the database copy and hashes the actual files.
        $manifest['archive_hashes'] = self::archive_hashes($dir, (array) ($manifest['archives'] ?? array()));
        $manifest['checksum_scheme'] = self::CHECKSUM_SCHEME;

        // Compute the checksum after all fields, including download_archive, are set.
        $manifest['checksum'] = self::manifest_checksum($manifest);
        $manifest_json = wp_json_encode($manifest);
        $disk_manifest = wp_json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($manifest['checksum'] === '' || $manifest_json === false || $disk_manifest === false
            || file_put_contents($manifest_path, $disk_manifest) !== strlen($disk_manifest)) {
            return self::fail_manifest($backup_id, $dir, $manifest_path, $manifest, __('Could not save the backup manifest.', 'arn-smart-cleanup-and-recovery'));
        }
        $size = self::directory_size($dir);

        ARNSMTCLARC_Backup_Repository::update_by_backup_id($backup_id, array(
            'status' => $manifest['restore_ready'] ? 'completed' : 'failed',
            'manifest_json' => $manifest_json,
            'size_bytes' => $size,
            'checksum' => $manifest['checksum'],
            'restore_ready' => $manifest['restore_ready'] ? 1 : 0,
            'completed_at' => current_time('mysql'),
        ));

        ARNSMTCLARC_Logger::info('backup', 'Backup completed.', array('backup_id' => $backup_id, 'type' => $manifest['profile'] ?? '', 'size' => $size));
        ARNSMTCLARC_History_Repository::add('backup_completed', $backup_id, array('type' => $manifest['profile'] ?? '', 'size' => $size));
        ARNSMTCLARC_Notification_Hub::dispatch('backup_completed', array(
            'severity' => 'info',
            // The backup ID is not sent: notifications leave the site (email,
            // webhook, Slack, Discord, Telegram); the type label is enough.
            'message' => sprintf(__('Backup (%s) is restore-ready.', 'arn-smart-cleanup-and-recovery'), $manifest['label'] ?? ($manifest['profile'] ?? '')),
            'backup_type' => $manifest['profile'] ?? '',
        ));

        $settings = ARNSMTCLARC_Settings_Manager::get_settings();
        if (!empty($settings['external_backup_enabled'])) {
            ARNSMTCLARC_Async_Queue_Runner::enqueue('external_backup_sync', array('backup_id' => $backup_id), 'backup', $backup_id);
        }

        if (sanitize_key($trigger) !== 'before_restore') {
            self::enforce_retention();
        }
        return ARNSMTCLARC_Backup_Repository::get($backup_id);
    }

    /** Same extraction as finalize_manifest(), for the failure path. */
    public static function fail_manifest($backup_id, $dir, $manifest_path, array $manifest, $error_message) {
        $manifest['warnings'][] = $error_message;
        file_put_contents($manifest_path, wp_json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        ARNSMTCLARC_Backup_Repository::update_by_backup_id($backup_id, array(
            'status' => 'failed',
            'manifest_json' => wp_json_encode($manifest),
            'size_bytes' => self::directory_size($dir),
            'restore_ready' => 0,
            'completed_at' => current_time('mysql'),
        ));
        ARNSMTCLARC_Logger::error('backup', 'Backup failed.', array('backup_id' => $backup_id, 'error' => $error_message));
        return new WP_Error('arnsmtclarc_backup_failed', $error_message);
    }

    public static function verify($backup_id) {
        return ARNSMTCLARC_Restore_Integrity_Verifier::verify($backup_id);
    }

    /** Lightweight availability check for the Backup Health overview. */
    public static function verify_silent($backup_id) {
        $row = ARNSMTCLARC_Backup_Repository::get($backup_id);
        if (!$row) {
            return array('restore_ready' => false, 'missing' => array('record'));
        }
        $dir = trailingslashit($row['file_path']);
        $manifest = $row['manifest'];
        $missing = array();
        foreach (($manifest['archives'] ?? array()) as $file) {
            if (!file_exists($dir . $file)) {
                $missing[] = $file;
            }
        }
        return array('restore_ready' => empty($missing) && file_exists($dir . 'manifest.json'), 'missing' => $missing);
    }

    /**
     * "Retention count" keeps that many completed, restorable backups besides
     * the ones "Backup before cleanup" took (BEFORE_CLEANUP_KEEP). Failed
     * backups never push a good one out: they are trimmed to the same count on
     * their own, together with abandoned pending or running backups
     * (ABANDONED_AFTER). A backup still in progress is left alone.
     */
    public static function enforce_retention() {
        $settings = ARNSMTCLARC_Settings_Manager::get_settings();
        $keep = max(1, min(50, absint($settings['backup_retention_count'] ?? 5)));
        // The scheduled run still working on its backup is never abandoned.
        $run = get_option(ARNSMTCLARC_Backup_Scheduler::RUN_OPTION, false);
        $scheduled_id = is_array($run) ? (string) ($run['cursor']['backup_id'] ?? '') : '';
        $before_cleanup = array();
        $others = array();
        $failed = array();
        foreach (ARNSMTCLARC_Backup_Repository::all() as $row) {
            $status = (string) ($row['status'] ?? '');
            if ($status === 'failed' || self::is_abandoned($row, $scheduled_id)) {
                $failed[] = $row;
            } elseif ($status !== 'completed' || empty($row['restore_ready'])) {
                continue;
            } elseif (($row['manifest']['trigger'] ?? '') === 'before_cleanup') {
                $before_cleanup[] = $row;
            } else {
                $others[] = $row;
            }
        }
        $deleted = 0;
        foreach (array_merge(array_slice($others, $keep), array_slice($before_cleanup, self::BEFORE_CLEANUP_KEEP), array_slice($failed, $keep)) as $row) {
            if (!empty($row['backup_id'])) {
                self::delete($row['backup_id']);
                $deleted++;
            }
        }
        if ($deleted) {
            ARNSMTCLARC_Logger::info('backup_retention', 'Old backups removed by retention policy.', array('deleted' => $deleted, 'keep' => $keep));
        }
        return $deleted;
    }

    /** Whether $row is a pending or running backup that was left unfinished over ABANDONED_AFTER ago. */
    private static function is_abandoned(array $row, $scheduled_id) {
        if (!in_array((string) ($row['status'] ?? ''), array('pending', 'running'), true)) {
            return false;
        }
        if ($scheduled_id !== '' && (string) ($row['backup_id'] ?? '') === $scheduled_id) {
            return false;
        }
        // created_at is the site's local time (current_time('mysql')).
        $created = !empty($row['created_at']) ? (int) get_gmt_from_date($row['created_at'], 'U') : 0;
        return $created > 0 && time() - $created >= self::ABANDONED_AFTER;
    }

    public static function delete($backup_id) {
        $row = ARNSMTCLARC_Backup_Repository::get($backup_id);
        if (!$row) {
            return new WP_Error('arnsmtclarc_backup_missing', __('Backup not found.', 'arn-smart-cleanup-and-recovery'));
        }
        ARNSMTCLARC_Backup_Storage::remove_tree($row['file_path']);
        ARNSMTCLARC_Backup_Repository::delete($backup_id);
        // Its external copy, if still waiting, has nothing left to copy.
        ARNSMTCLARC_Queue_Repository::cancel_pending('external_backup_sync', $backup_id);
        return true;
    }

    /**
     * Streams a backup's download archive (or manifest.json as a fallback)
     * straight to the browser and exits - called from the
     * admin_post_arnsmtclarc_download_backup hook, the one place a raw file
     * download legitimately bypasses the Command Bus (JSON responses can't
     * carry binary downloads).
     */
    public static function stream_download($backup_id) {
        // Not a JSON path, so no wp_send_json_error() here - a locked
        // download ends with a plain HTTP 403 and never reads the archive.
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'));
        }

        $row = ARNSMTCLARC_Backup_Repository::get($backup_id);
        if (!$row) {
            wp_die(esc_html__('Backup not found.', 'arn-smart-cleanup-and-recovery'));
        }

        if (!self::current_user_can_manage_type($row['backup_type'] ?? '')) {
            wp_die(esc_html(self::permission_message()), '', array('response' => 403));
        }

        $manifest = $row['manifest'];
        $dir = trailingslashit($row['file_path']);
        $file = !empty($manifest['download_archive']) ? $dir . basename($manifest['download_archive']) : $dir . 'manifest.json';
        if (!file_exists($file) || !is_readable($file)) {
            wp_die(esc_html__('Backup archive is missing.', 'arn-smart-cleanup-and-recovery'));
        }

        nocache_headers();
        header('Content-Type: application/octet-stream');
        header('Content-Disposition: attachment; filename="' . basename($file) . '"');
        header('Content-Length: ' . filesize($file));
        readfile($file); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile -- streams a large archive to the browser without loading it into memory; WP_Filesystem has no streaming read
        exit;
    }

    private static function build_download_archive($backup_id, $dir) {
        if (!class_exists('ZipArchive')) {
            return '';
        }
        $archive = trailingslashit($dir) . $backup_id . '.zip';
        $zip = new ZipArchive();
        if ($zip->open($archive, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return '';
        }
        foreach (array('manifest.json', 'database.sql', 'files.zip') as $file) {
            if (file_exists(trailingslashit($dir) . $file)) {
                $zip->addFile(trailingslashit($dir) . $file, $file);
            }
        }
        $zip->close();
        return $archive;
    }

    /** SHA-256 checksum of the manifest content stored alongside its database copy. */
    public static function manifest_checksum(array $manifest) {
        unset($manifest['checksum']);
        $json = wp_json_encode($manifest);
        return $json === false ? '' : hash('sha256', $json);
    }

    /** SHA-256 of each archive file of a backup: [file name => hash]. */
    public static function archive_hashes($dir, array $archives) {
        $hashes = array();
        foreach ($archives as $archive) {
            $archive = basename((string) $archive);
            $path = trailingslashit($dir) . $archive;
            if (is_readable($path)) {
                $hashes[$archive] = hash_file('sha256', $path);
            }
        }
        return $hashes;
    }

    private static function directory_size($dir) {
        $size = 0;
        if (!is_dir($dir)) {
            return 0;
        }
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $size += (int) $file->getSize();
            }
        }
        return $size;
    }
}
