<?php
// phpcs:disable WordPress.WP.I18n.MissingTranslatorsComment
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Checks the disk manifest against the trusted database record and verifies
 * the SHA-256 of every archive named by that record before a restore.
 */
class ARNSMTCLARC_Restore_Integrity_Verifier {
    public static function verify($backup_id) {
        $row = ARNSMTCLARC_Backup_Repository::get($backup_id);
        if (!$row) {
            return new WP_Error('arnsmtclarc_restore_backup_missing', __('Backup record was not found.', 'arn-smart-cleanup-and-recovery'));
        }

        $dir = trailingslashit($row['file_path']);
        $manifest_file = $dir . 'manifest.json';
        $trusted_manifest = isset($row['manifest']) && is_array($row['manifest']) ? $row['manifest'] : array();
        $manifest = $trusted_manifest;
        $errors = array();
        $warnings = array();
        $checks = array();
        $missing = array();

        if (!is_dir($dir)) {
            $errors[] = __('Backup directory is missing.', 'arn-smart-cleanup-and-recovery');
        }

        if (!file_exists($manifest_file) || !is_readable($manifest_file)) {
            $errors[] = __('Manifest file is missing or unreadable.', 'arn-smart-cleanup-and-recovery');
        } else {
            $manifest_from_file = json_decode((string) file_get_contents($manifest_file), true);
            if (!is_array($manifest_from_file)) {
                $errors[] = __('Manifest JSON is corrupted.', 'arn-smart-cleanup-and-recovery');
            } else {
                $manifest = $manifest_from_file;
            }
        }

        if (empty($manifest['backup_id']) || $manifest['backup_id'] !== $row['backup_id']) {
            $errors[] = __('Manifest backup ID does not match the selected backup.', 'arn-smart-cleanup-and-recovery');
        }

        if (!self::matches_record($manifest, $trusted_manifest, $row['checksum'] ?? '')) {
            $errors[] = __('Manifest checksum mismatch.', 'arn-smart-cleanup-and-recovery');
        }

        if (empty($errors)) {
            $archives = $trusted_manifest['archives'] ?? array();
            $hashes = $trusted_manifest['archive_hashes'] ?? array();
            if (!is_array($archives) || !is_array($hashes) || empty($archives) || !self::tracks_restore_files($trusted_manifest, $archives)) {
                $errors[] = __('Backup archive references are incomplete or invalid.', 'arn-smart-cleanup-and-recovery');
            } else {
                foreach ($archives as $archive) {
                    $error = self::check_archive($dir, $archive, $hashes, $checks, $missing);
                    if ($error !== '') {
                        $errors[] = $error;
                    }
                }
            }

            if (empty($errors) && !empty($trusted_manifest['database']['file'])
                && filesize($dir . $trusted_manifest['database']['file']) < 16) {
                $errors[] = __('Database SQL file is missing, unreadable or empty.', 'arn-smart-cleanup-and-recovery');
            }
        }

        $restore_ready = empty($errors);
        ARNSMTCLARC_Backup_Repository::update_by_backup_id($row['backup_id'], array(
            'restore_ready' => $restore_ready ? 1 : 0,
            'status' => $restore_ready ? 'completed' : 'failed',
        ));

        return array(
            'backup_id' => $row['backup_id'],
            'restore_ready' => $restore_ready,
            'errors' => $errors,
            'warnings' => $warnings,
            'checks' => $checks,
            'missing' => $missing,
            'manifest' => $trusted_manifest,
        );
    }

    private static function matches_record(array $manifest, array $trusted_manifest, $expected) {
        // A legacy HMAC is still an opaque identifier in the database record.
        // Compare the complete manifest to that record so a salt rotation does
        // not invalidate it and a change confined to the backup folder fails.
        if (!self::is_sha256($expected) || $manifest !== $trusted_manifest
            || $expected !== ($manifest['checksum'] ?? '')) {
            return false;
        }

        $scheme = $manifest['checksum_scheme'] ?? '';
        return $scheme === 'hmac-sha256-v1'
            || ($scheme === ARNSMTCLARC_Backup_Manager::CHECKSUM_SCHEME
                && hash_equals($expected, ARNSMTCLARC_Backup_Manager::manifest_checksum($manifest)));
    }

    private static function tracks_restore_files(array $manifest, array $archives) {
        $has_restore_file = false;
        foreach (array('database', 'files') as $kind) {
            if (empty($manifest[$kind])) {
                continue;
            }
            $file = $manifest[$kind]['file'] ?? '';
            if (!self::is_archive_name($file) || !in_array($file, $archives, true)) {
                return false;
            }
            $has_restore_file = true;
        }
        return $has_restore_file;
    }

    private static function check_archive($dir, $archive, array $hashes, array &$checks, array &$missing) {
        if (!self::is_archive_name($archive)) {
            return __('Backup archive references are incomplete or invalid.', 'arn-smart-cleanup-and-recovery');
        }

        $path = $dir . $archive;
        $size = is_file($path) && is_readable($path) ? filesize($path) : false;
        $checks[] = array(
            'name' => $archive,
            'status' => $size > 0 ? 'ok' : 'missing',
            'size' => $size > 0 ? $size : 0,
        );
        if (!$size) {
            $missing[] = $archive;
            return sprintf(__('Archive missing or empty: %s', 'arn-smart-cleanup-and-recovery'), $archive);
        }

        $recorded = $hashes[$archive] ?? '';
        if (!self::is_sha256($recorded) || !hash_equals($recorded, (string) hash_file('sha256', $path))) {
            return sprintf(__('Archive content does not match the backup record: %s', 'arn-smart-cleanup-and-recovery'), $archive);
        }
        if (substr($archive, -4) === '.zip' && class_exists('ZipArchive')) {
            $zip = new ZipArchive();
            if ($zip->open($path) !== true) {
                return sprintf(__('Zip archive cannot be opened: %s', 'arn-smart-cleanup-and-recovery'), $archive);
            }
            $checks[] = array('name' => $archive . ':entries', 'status' => 'ok', 'size' => (int) $zip->numFiles);
            $zip->close();
        }

        return '';
    }

    private static function is_archive_name($name) {
        return is_string($name) && $name !== '' && $name !== '.' && $name !== '..'
            && strpbrk($name, "/\\:\0") === false;
    }

    private static function is_sha256($value) {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/D', $value) === 1;
    }
}
