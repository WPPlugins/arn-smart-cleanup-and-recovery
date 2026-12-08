<?php
// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Backup storage, by default under uploads/arnsmtclarc/. The folder name carries a
 * random per-site suffix (backups-<32 hex>): .htaccess protects it on Apache, and on
 * servers that ignore .htaccess (Nginx, IIS) the path cannot be guessed, so a
 * database dump is never reachable at a predictable URL. Backup_Access_Check tells
 * the administrator when the folder can still be opened from the web; a folder
 * outside the web roots can then be set in Settings > Backup (backup_storage_path).
 */
class ARNSMTCLARC_Backup_Storage {
    const SUFFIX_OPTION = 'arnsmtclarc_private_dir_suffix';

    /** Random per-site folder suffix, created once and reused by the backup and log folders. */
    public static function private_dir_suffix() {
        $suffix = (string) get_option(self::SUFFIX_OPTION, '');
        if (!preg_match('/^[a-f0-9]{32}$/D', $suffix)) {
            $suffix = bin2hex(random_bytes(16));
            update_option(self::SUFFIX_OPTION, $suffix, false);
        }
        return $suffix;
    }

    public static function base_dir() {
        $custom = self::custom_base_dir();
        if ($custom !== '') {
            return $custom;
        }

        $uploads = wp_upload_dir(null, false);
        $base = self::uploads_base_path();
        self::ensure_dir($base);
        self::protect_dir($base);

        // The parent also holds the reports, which are linked by URL, so it is not
        // denied - an empty index file only keeps servers with directory listing
        // from showing the private backups-<suffix> name.
        $parent_index = trailingslashit($uploads['basedir']) . 'arnsmtclarc/index.html';
        if (!file_exists($parent_index)) {
            file_put_contents($parent_index, '');
        }
        return $base;
    }

    /** The default backup folder, uploads/arnsmtclarc/backups-<suffix>/ (the path only, nothing is created). */
    public static function uploads_base_path() {
        $uploads = wp_upload_dir(null, false);
        return trailingslashit($uploads['basedir']) . 'arnsmtclarc/backups-' . self::private_dir_suffix() . '/';
    }

    /**
     * backups-<suffix> inside the folder set in Settings > Backup, created and
     * protected, or '' when no folder is set or it cannot be used (it lies inside a
     * web root, or it cannot be created): new backups then go to uploads.
     */
    private static function custom_base_dir() {
        $path = (string) (ARNSMTCLARC_Settings_Manager::get_settings()['backup_storage_path'] ?? '');
        if ($path === '') {
            return '';
        }

        $target = ARNSMTCLARC_External_Backup_Provider_Local_Mirror::safe_target($path);
        if ($target === '') {
            return '';
        }

        $base = $target . 'backups-' . self::private_dir_suffix() . '/';
        self::ensure_dir($base);
        if (!is_dir($base)) {
            return '';
        }
        self::protect_dir($base);
        return $base;
    }

    /** Whether new backups go to the folder set in Settings > Backup. */
    public static function uses_custom_folder() {
        return self::custom_base_dir() !== '';
    }

    public static function base_url() {
        // A folder outside the web roots has no web address.
        if (self::uses_custom_folder()) {
            return '';
        }

        $uploads = wp_upload_dir(null, false);
        return trailingslashit($uploads['baseurl']) . 'arnsmtclarc/backups-' . self::private_dir_suffix() . '/';
    }

    // backup_id is mixed-case (wp_generate_password() output) - must use
    // sanitize_text_field(), not sanitize_key(), or the directory created
    // here won't match the backup_id stored in Backup_Repository's row.
    // Only ever called with a machine-generated id, never raw request
    // input, so no path-traversal exposure from the looser filter.
    public static function backup_dir($backup_id) {
        $backup_id = sanitize_text_field($backup_id);
        $dir = self::base_dir() . $backup_id . '/';
        self::ensure_dir($dir);
        self::protect_dir($dir);
        return $dir;
    }

    public static function backup_url($backup_id) {
        $base_url = self::base_url();
        return $base_url !== '' ? $base_url . sanitize_text_field($backup_id) . '/' : '';
    }

    public static function ensure_dir($dir) {
        if (!is_dir($dir)) {
            wp_mkdir_p($dir);
        }
    }

    public static function protect_dir($dir) {
        if (!is_dir($dir)) {
            return;
        }

        $index = trailingslashit($dir) . 'index.html';
        if (!file_exists($index)) {
            file_put_contents($index, '');
        }

        $htaccess = trailingslashit($dir) . '.htaccess';
        $htaccess_content = "Options -Indexes\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n";
        if (!file_exists($htaccess) || file_get_contents($htaccess) !== $htaccess_content) {
            file_put_contents($htaccess, $htaccess_content);
        }

        $readme = trailingslashit($dir) . 'STORAGE_README.txt';
        if (!file_exists($readme)) {
            file_put_contents($readme, "This directory contains ARN Smart Cleanup and Recovery backup files. It is protected by .htaccess on Apache and its random folder name keeps it unguessable on servers that do not read .htaccess (Nginx, IIS). Do not share or link this path; for extra safety add a server-level rule denying all access to uploads/arnsmtclarc/.\n");
        }
    }

    /**
     * Deletes one backup folder (see is_backup_folder()). Local file-system deletion is
     * used instead of WP_Filesystem: backups are deleted from cron and AJAX
     * requests where no FTP credentials can be asked for. A folder is removed
     * only once it is empty, so a file that could not be deleted keeps its
     * folder and no warning is raised.
     */
    public static function remove_tree($dir) {
        $dir = wp_normalize_path($dir);

        if (!$dir || !is_dir($dir) || !self::is_backup_folder($dir)) {
            return false;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $file) {
            if ($file->isDir()) {
                self::remove_empty_dir($file->getPathname());
            } else {
                wp_delete_file($file->getPathname());
            }
        }

        return self::remove_empty_dir($dir);
    }

    /**
     * A folder remove_tree() may delete: inside the current backup folder, or one
     * backup's own folder directly inside another backups-<suffix> folder of this site
     * (a backup made before the backup folder was changed in Settings > Backup).
     */
    private static function is_backup_folder($dir) {
        if (strpos($dir, wp_normalize_path(self::base_dir())) === 0) {
            return true;
        }

        $real = realpath($dir);
        if ($real === false) {
            return false;
        }
        $real = wp_normalize_path($real);
        return basename(dirname($real)) === 'backups-' . self::private_dir_suffix()
            && preg_match('/^backup_\d{8}_\d{6}_[A-Za-z0-9]+$/D', basename($real)) === 1;
    }

    private static function remove_empty_dir($dir) {
        $entries = scandir($dir);
        if ($entries === false || count($entries) !== 2) {
            return false;
        }
        return rmdir($dir);
    }
}
