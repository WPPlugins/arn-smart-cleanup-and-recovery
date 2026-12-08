<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Backup_File_Archiver {
    public function archive($zip_path, $scope = 'uploads') {
        if (!class_exists('ZipArchive')) {
            return new WP_Error('arnsmtclarc_zip_missing', __('PHP ZipArchive extension is required for file backups.', 'arn-smart-cleanup-and-recovery'));
        }

        $zip = new ZipArchive();
        if ($zip->open($zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return new WP_Error('arnsmtclarc_zip_open_failed', __('Could not create backup archive.', 'arn-smart-cleanup-and-recovery'));
        }

        $roots = $this->roots($scope);
        $files = 0;
        $bytes = 0;
        foreach ($roots as $root_label => $root_path) {
            $result = $this->add_root($zip, $root_path, $root_label);
            $files += $result['files'];
            $bytes += $result['bytes'];
        }

        $zip->close();

        return array(
            'file' => $zip_path,
            'file_count' => $files,
            'bytes' => $bytes,
            'size' => file_exists($zip_path) ? filesize($zip_path) : 0,
        );
    }

    /**
     * The folders a file backup holds, keyed by the name each one carries as
     * the first folder inside the archive. Every path comes from WordPress at
     * run time, so a site whose wp-content, plugins or uploads folder was moved
     * is archived from and restored to its real folders. 'uploads' is this
     * site's own uploads folder (uploads/sites/<n> on a network site).
     * Backup_Restore_Engine maps the same names back, so this is the only
     * place where an archive name meets a path.
     *
     * @return array<string,string> archive name => absolute folder ('' when WordPress gives none)
     */
    public static function root_folders() {
        $uploads = wp_upload_dir(null, false);

        return array(
            'uploads' => (string) ($uploads['basedir'] ?? ''),
            'plugins' => WP_PLUGIN_DIR,
            'themes' => get_theme_root(),
            'mu-plugins' => WPMU_PLUGIN_DIR,
        );
    }

    /**
     * Archive names a backup or restore scope covers: 'uploads' (this site's
     * media), 'files' (plugin and theme code) or 'full' (both).
     *
     * @return string[]
     */
    public static function scope_roots($scope) {
        $names = array();

        if ($scope === 'uploads' || $scope === 'full') {
            $names[] = 'uploads';
        }

        if ($scope === 'files' || $scope === 'full') {
            $names[] = 'plugins';
            $names[] = 'themes';
            $names[] = 'mu-plugins';
        }

        return $names;
    }

    private function roots($scope) {
        $folders = self::root_folders();
        $roots = array();

        foreach (self::scope_roots($scope) as $name) {
            if ($folders[$name] !== '' && is_dir($folders[$name])) {
                $roots[$name] = $folders[$name];
            }
        }

        return $roots;
    }

    private function add_root($zip, $root, $label) {
        $root = wp_normalize_path($root);
        // Backups never go into a backup: the current backup folder and, after the
        // folder was changed in Settings > Backup, the default one that may still hold
        // older backups.
        $backup_bases = array_unique(array(
            wp_normalize_path(ARNSMTCLARC_Backup_Storage::base_dir()),
            wp_normalize_path(ARNSMTCLARC_Backup_Storage::uploads_base_path()),
        ));
        $files = 0;
        $bytes = 0;

        if (!is_dir($root)) {
            return array('files' => 0, 'bytes' => 0);
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $file) {
            $path = wp_normalize_path($file->getPathname());
            $inside = ltrim(substr($path, strlen($root)), '/');
            if ($this->excluded($path, $inside, $label, $backup_bases)) {
                continue;
            }

            $relative = $label . '/' . $inside;
            if ($file->isDir()) {
                $zip->addEmptyDir($relative);
            } elseif ($file->isFile() && is_readable($path)) {
                $zip->addFile($path, $relative);
                $files++;
                $bytes += (int) $file->getSize();
            }
        }

        return array('files' => $files, 'bytes' => $bytes);
    }

    /**
     * $inside is the path inside the archived folder ($label). Plugin, theme and
     * must-use plugin folders are archived whole: folders named "cache" or "logs"
     * there hold code (Elementor keeps core files in such folders). In uploads only
     * the temporary folders at its top level are skipped. A DualFix backup folder
     * (dualfix/ or arnsmtclarc/ backups-<suffix>) is never archived, also when it
     * belongs to another site of the network.
     */
    private function excluded($path, $inside, $label, array $backup_bases) {
        foreach ($backup_bases as $backup_base) {
            if (strpos($path, $backup_base) === 0) {
                return true;
            }
        }

        if (preg_match('#(^|/)(dualfix|arnsmtclarc)/backups(-[a-z0-9]+)?(/|$)#i', $inside)) {
            return true;
        }

        if ($label !== 'uploads') {
            return false;
        }

        return in_array(strtok($inside, '/'), array('cache', 'upgrade', 'debug', 'logs', 'tmp', 'temp'), true);
    }
}
