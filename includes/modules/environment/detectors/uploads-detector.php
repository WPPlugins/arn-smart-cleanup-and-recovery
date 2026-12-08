<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Uploads_Detector {
    const FILE_SCAN_LIMIT = 5000;

    public function detect() {
        $upload = wp_upload_dir(null, false);
        $base_dir = isset($upload['basedir']) ? wp_normalize_path($upload['basedir']) : '';
        $base_url = isset($upload['baseurl']) ? esc_url_raw($upload['baseurl']) : '';
        $summary = array(
            'path' => $base_dir,
            'url' => $base_url,
            'exists' => $base_dir && is_dir($base_dir),
            'scanned_files' => 0,
            'scan_limited' => false,
            'total_bytes' => 0,
        );

        if (!$summary['exists']) {
            return $summary;
        }

        $this->scan_directory($base_dir, $summary);
        return $summary;
    }

    private function scan_directory($dir, array &$summary) {
        if ($summary['scanned_files'] >= self::FILE_SCAN_LIMIT) {
            $summary['scan_limited'] = true;
            return;
        }

        $items = is_readable($dir) ? scandir($dir) : false;
        if (!is_array($items)) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                $this->scan_directory($path, $summary);
                if ($summary['scan_limited']) {
                    return;
                }
                continue;
            }

            if (!is_file($path)) {
                continue;
            }

            $summary['scanned_files']++;
            $summary['total_bytes'] += (int) (is_readable($path) ? filesize($path) : 0);

            if ($summary['scanned_files'] >= self::FILE_SCAN_LIMIT) {
                $summary['scan_limited'] = true;
                return;
            }
        }
    }
}
