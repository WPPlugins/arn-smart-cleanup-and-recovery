<?php
if (!defined('ABSPATH')) { exit; }

class ARNSMTCLARC_External_Backup_Provider_Local_Mirror implements ARNSMTCLARC_External_Backup_Provider_Interface {
    public function get_key() { return 'local_mirror'; }
    public function is_configured(array $settings) { return !empty($settings['external_backup_local_path']); }
    public function push(array $backup, array $settings) {
        $target = self::safe_target((string) $settings['external_backup_local_path']);
        if ($target === '') {
            return new WP_Error('arnsmtclarc_external_backup_unsafe_path', __('External mirror path must be an absolute folder outside the WordPress root, wp-content and the web server document root.', 'arn-smart-cleanup-and-recovery'));
        }
        if (!wp_mkdir_p($target)) {
            return new WP_Error('arnsmtclarc_external_backup_mkdir_failed', __('External mirror directory could not be created.', 'arn-smart-cleanup-and-recovery'));
        }
        $source_dir = trailingslashit($backup['file_path'] ?? '');
        $manifest = $backup['manifest'] ?? array();
        $archive = !empty($manifest['download_archive']) ? $source_dir . basename($manifest['download_archive']) : $source_dir . 'manifest.json';
        if (!is_readable($archive)) {
            return new WP_Error('arnsmtclarc_external_backup_source_missing', __('Backup archive is not readable.', 'arn-smart-cleanup-and-recovery'));
        }
        $dest = $target . basename($backup['backup_id'] ?? 'backup') . '-' . basename($archive);
        if (!copy($archive, $dest)) {
            return new WP_Error('arnsmtclarc_external_backup_copy_failed', __('Backup could not be copied to external mirror.', 'arn-smart-cleanup-and-recovery'));
        }
        return array('status' => 'synced', 'provider' => $this->get_key(), 'path' => $dest, 'bytes' => filesize($dest));
    }

    /**
     * The mirror folder with links and '..' resolved, or '' when it is not an
     * absolute path or lies inside a web-reachable root (ABSPATH, WP_CONTENT_DIR,
     * the document root) - a full backup copied there would be downloadable.
     * The nearest existing parent is resolved, so the check runs before any
     * folder is created.
     */
    public static function safe_target($path) {
        $path = rtrim(wp_normalize_path(trim($path)), '/');
        // path_is_absolute() accepts a Windows drive path only in the C:\ form; after
        // wp_normalize_path() it reads C:/, so that form is accepted here as well.
        $absolute = path_is_absolute($path) || preg_match('#^[A-Za-z]:/#', $path);
        if ($path === '' || !$absolute || preg_match('#(^|/)\.\.?(/|$)#', $path)) {
            return '';
        }

        $existing = $path;
        while (!file_exists($existing) && dirname($existing) !== $existing) {
            $existing = dirname($existing);
        }
        $real = realpath($existing);
        if ($real === false) {
            return '';
        }
        $resolved = rtrim(wp_normalize_path($real), '/') . substr($path, strlen($existing));
        if ($resolved === '' || dirname($resolved) === $resolved) {
            return '';
        }

        $roots = array(ABSPATH, WP_CONTENT_DIR);
        if (!empty($_SERVER['DOCUMENT_ROOT'])) {
            $roots[] = sanitize_text_field(wp_unslash($_SERVER['DOCUMENT_ROOT']));
        }
        foreach ($roots as $root) {
            $root_real = realpath($root);
            if ($root_real !== false && self::is_inside($resolved, wp_normalize_path($root_real))) {
                return '';
            }
        }

        return trailingslashit($resolved);
    }

    private static function is_inside($path, $root) {
        $path = rtrim($path, '/') . '/';
        $root = rtrim($root, '/') . '/';
        if (DIRECTORY_SEPARATOR === '\\') {
            $path = strtolower($path);
            $root = strtolower($root);
        }
        return strpos($path, $root) === 0;
    }
}
