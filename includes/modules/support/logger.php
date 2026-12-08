<?php
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.WP.AlternativeFunctions.file_system_operations_is_writable
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Writes to both a DB table (arnsmtclarc_logs, see includes/storage/db/
 * schema.php) and a physical JSONL audit file, so a DB failure doesn't leave
 * the admin blind.
 */
class ARNSMTCLARC_Logger {
    const FALLBACK_OPTION = 'arnsmtclarc_log_fallback';
    const MAX_FALLBACK_ROWS = 200;
    const LOG_DIR_NAME = 'arnsmtclarc-logs';
    const SUPPRESSION_OPTION = 'arnsmtclarc_log_suppression_index';
    const SUPPRESSION_TTL = 90;
    private static $table_checked = false;

    public static function info($source, $message, array $context = array()) {
        return self::write('INFO', $source, $message, $context);
    }

    public static function warning($source, $message, array $context = array()) {
        return self::write('WARNING', $source, $message, $context);
    }

    public static function error($source, $message, array $context = array()) {
        return self::write('ERROR', $source, $message, $context);
    }

    public static function debug($source, $message, array $context = array()) {
        $settings = ARNSMTCLARC_Settings_Manager::get_settings();
        if (empty($settings['debug_mode'])) {
            return false;
        }

        return self::write('DEBUG', $source, $message, $context);
    }

    public static function write($level, $source, $message, array $context = array()) {
        global $wpdb;

        $clean_context = self::sanitize_context($context);

        $row = array(
            'level' => self::clean_level($level),
            'source' => sanitize_key($source),
            'message' => sanitize_textarea_field($message),
            'context_json' => wp_json_encode($clean_context),
            'created_at' => current_time('mysql'),
        );

        if (self::should_suppress($row, $clean_context)) {
            return false;
        }

        // Always write a physical JSONL audit trail first. The UI also reads this file,
        // so a DB failure or fatal later in the request does not leave the admin blind.
        self::write_file($row);

        if (!isset($wpdb) || !is_object($wpdb)) {
            self::write_fallback($row, 'wpdb_unavailable');
            return false;
        }

        $table = $wpdb->prefix . 'arnsmtclarc_logs';
        self::ensure_log_table($table);

        $inserted = $wpdb->insert(
            $table,
            $row,
            array('%s', '%s', '%s', '%s', '%s')
        );

        if ($inserted === false) {
            $row['db_error'] = isset($wpdb->last_error) ? sanitize_text_field($wpdb->last_error) : '';
            self::write_fallback($row, 'db_insert_failed');
            self::write_file($row, 'db_insert_failed');
            return false;
        }

        return true;
    }

    public static function fallback_rows() {
        $rows = get_option(self::FALLBACK_OPTION, array());
        return is_array($rows) ? $rows : array();
    }

    public static function file_rows($limit = 100) {
        $limit = max(1, min(300, absint($limit)));
        $rows = array();
        $seen = array();

        foreach (self::current_log_files() as $file) {
            if (!$file || !file_exists($file) || !is_readable($file)) {
                continue;
            }

            $lines = @file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            if (!is_array($lines)) {
                continue;
            }

            $lines = array_slice($lines, -1 * $limit);

            foreach (array_reverse($lines) as $line) {
                $decoded = json_decode($line, true);
                if (!is_array($decoded)) {
                    continue;
                }

                $key = md5(($decoded['created_at'] ?? '') . '|' . ($decoded['level'] ?? '') . '|' . ($decoded['source'] ?? '') . '|' . ($decoded['message'] ?? ''));
                if (isset($seen[$key])) {
                    continue;
                }

                $seen[$key] = true;
                $decoded['fallback_reason'] = $decoded['fallback_reason'] ?? 'file_audit';
                $decoded['log_file'] = $file;
                $rows[] = $decoded;
            }
        }

        return array_slice($rows, 0, $limit);
    }

    /**
     * Log folder name carries a random per-site suffix (arnsmtclarc-logs-<32 hex>).
     * The suffix is derived from the backup folder's secret suffix but does not
     * reveal it, so a log folder name that leaks (for example through a listable
     * uploads folder) does not lead to the backups. The daily file names are not
     * predictable either (log_file_name()).
     */
    private static function log_dir_name() {
        return self::LOG_DIR_NAME . '-' . substr(hash_hmac('sha256', 'log-folder', ARNSMTCLARC_Backup_Storage::private_dir_suffix()), 0, 32);
    }

    /**
     * Daily log file name of $date (UTC, Y-m-d): arnsmtclarc-<date>-<32 hex>.jsonl. The
     * hex part is an HMAC of the date with the secret folder suffix, so on servers that
     * ignore .htaccess (Nginx, IIS) a log folder name that leaks does not reveal its
     * file names; the folder's index.html and index.php keep it from being listed.
     */
    public static function log_file_name($date) {
        return 'arnsmtclarc-' . $date . '-' . substr(hash_hmac('sha256', 'log-file|' . $date, ARNSMTCLARC_Backup_Storage::private_dir_suffix()), 0, 32) . '.jsonl';
    }

    /** The daily log files write_file() wrote into $dir. */
    public static function log_files($dir) {
        return glob(trailingslashit($dir) . 'arnsmtclarc-*.jsonl') ?: array();
    }

    public static function log_directories() {
        $dirs = array();
        $upload = wp_upload_dir(null, false);

        if (!empty($upload['basedir'])) {
            $dirs[] = trailingslashit($upload['basedir']) . self::log_dir_name();
        }

        // Multisite stores a site's uploads under /uploads/sites/{blog_id}. Keep a central
        // audit mirror in the main site's uploads folder as well, so hosting file managers
        // and support staff can always find/download the file. On a single site it is the
        // same folder and array_unique() drops the copy.
        $central = self::central_upload_basedir();
        if ($central !== '') {
            $dirs[] = trailingslashit($central) . self::log_dir_name();
        }

        $dirs = array_filter(array_unique($dirs));
        return array_values($dirs);
    }

    /**
     * The uploads folder of the network's main site, as wp_upload_dir() reports it there
     * (custom upload locations included); on a single site or on the main site it is this
     * site's own uploads folder. '' when WordPress cannot report it.
     */
    private static function central_upload_basedir() {
        $switched = false;
        if (is_multisite() && !is_main_site()) {
            switch_to_blog(get_main_site_id());
            $switched = true;
        }

        $upload = wp_upload_dir(null, false);

        if ($switched) {
            restore_current_blog();
        }

        return (empty($upload['error']) && !empty($upload['basedir'])) ? (string) $upload['basedir'] : '';
    }

    /**
     * Deletes this site's log folders with the files the plugin wrote into them
     * (daily logs, .htaccess, index.php, index.html). A folder that still holds anything
     * else, or that is a link, stays. Used when a network site is deleted.
     */
    public static function remove_log_directories() {
        foreach (self::log_directories() as $dir) {
            if (!is_dir($dir) || is_link($dir)) {
                continue;
            }

            $files = self::log_files($dir);
            $files[] = trailingslashit($dir) . '.htaccess';
            $files[] = trailingslashit($dir) . 'index.php';
            $files[] = trailingslashit($dir) . 'index.html';
            foreach ($files as $file) {
                if (is_file($file) && !is_link($file)) {
                    wp_delete_file($file);
                }
            }

            if (count((array) scandir($dir)) === 2) {
                rmdir($dir); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- the plugin's own, now empty log folder.
            }
        }
    }

    public static function current_log_files() {
        $files = array();
        foreach (self::log_directories() as $dir) {
            $files[] = trailingslashit($dir) . self::log_file_name(gmdate('Y-m-d'));
        }
        return array_values(array_unique($files));
    }

    private static function ensure_log_directories() {
        $ready = array();

        foreach (self::log_directories() as $dir) {
            if ($dir === '') {
                continue;
            }

            if (!file_exists($dir)) {
                wp_mkdir_p($dir);
            }

            if (file_exists($dir) && is_dir($dir)) {
                $htaccess = trailingslashit($dir) . '.htaccess';
                $htaccess_content = "Options -Indexes\n<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Deny from all\n</IfModule>\n";
                if (!file_exists($htaccess) || file_get_contents($htaccess) !== $htaccess_content) {
                    if (is_writable($dir)) {
                        file_put_contents($htaccess, $htaccess_content);
                    }
                }

                $index = trailingslashit($dir) . 'index.php';
                if (!file_exists($index)) {
                    if (is_writable($dir)) {
                        file_put_contents($index, "<?php\n// Silence is golden.\n");
                    }
                }

                // Nginx serves index.html, not index.php, unless configured to: either one
                // stops an autoindex listing of the folder.
                $index_html = trailingslashit($dir) . 'index.html';
                if (!file_exists($index_html)) {
                    if (is_writable($dir)) {
                        file_put_contents($index_html, '');
                    }
                }

                $ready[] = $dir;
            }
        }

        return $ready;
    }

    private static function write_file(array $row, $reason = '') {
        $dirs = self::ensure_log_directories();
        if (empty($dirs)) {
            return false;
        }

        if ($reason !== '') {
            $row['fallback_reason'] = sanitize_key($reason);
        }

        $row['site_url'] = function_exists('home_url') ? esc_url_raw(home_url('/')) : '';
        $encoded = wp_json_encode($row);
        if (!$encoded) {
            return false;
        }

        $written = false;
        foreach (self::current_log_files() as $file) {
            $written = (is_writable(dirname($file)) && file_put_contents($file, $encoded . PHP_EOL, FILE_APPEND | LOCK_EX) !== false) || $written;
        }

        return $written;
    }

    public static function diagnostics() {
        self::ensure_log_directories();

        $items = array();
        foreach (self::log_directories() as $dir) {
            $file = trailingslashit($dir) . self::log_file_name(gmdate('Y-m-d'));
            $file_exists = file_exists($file);
            $last_write = $file_exists ? filemtime($file) : 0;

            $items[] = array(
                'directory' => $dir,
                'directory_exists' => file_exists($dir) && is_dir($dir),
                'directory_writable' => file_exists($dir) && is_writable($dir),
                'file' => $file,
                'file_exists' => $file_exists,
                'file_writable' => $file_exists ? is_writable($file) : (file_exists($dir) && is_writable($dir)),
                'file_size' => $file_exists ? filesize($file) : 0,
                'last_write' => $last_write ? date_i18n('Y-m-d H:i:s', $last_write) : '',
                'last_write_unix' => $last_write,
            );
        }
        return $items;
    }

    private static function ensure_log_table($table) {
        global $wpdb;

        if (self::$table_checked) {
            return;
        }

        self::$table_checked = true;
        $exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table));

        if ($exists === $table) {
            return;
        }

        ARNSMTCLARC_Schema::create_tables();
    }

    private static function should_suppress(array $row, array $context) {
        $level = strtoupper((string) ($row['level'] ?? 'INFO'));

        if (in_array($level, array('ERROR', 'WARNING'), true)) {
            return false;
        }

        $source = (string) ($row['source'] ?? '');
        $message = (string) ($row['message'] ?? '');

        // These are user-visible action boundary events. They must always stay auditable.
        if (preg_match('/\b(requested|completed|failed|blocked|downloaded|created)\b/i', $message)) {
            return false;
        }

        if (self::is_internal_phase_noise($source, $message, $context)) {
            $context = array('suppression_bucket' => sanitize_key($source), 'message' => sanitize_text_field($message));
        }

        $key = md5($level . '|' . $source . '|' . $message . '|' . wp_json_encode($context));
        $now = time();
        $index = get_option(self::SUPPRESSION_OPTION, array());
        $index = is_array($index) ? $index : array();

        foreach ($index as $hash => $timestamp) {
            if (($now - absint($timestamp)) > self::SUPPRESSION_TTL) {
                unset($index[$hash]);
            }
        }

        if (isset($index[$key]) && ($now - absint($index[$key])) <= self::SUPPRESSION_TTL) {
            update_option(self::SUPPRESSION_OPTION, $index, false);
            return true;
        }

        $index[$key] = $now;
        update_option(self::SUPPRESSION_OPTION, $index, false);

        return false;
    }

    private static function is_internal_phase_noise($source, $message, array $context) {
        $source = sanitize_key($source);
        $message = strtolower((string) $message);

        if (in_array($source, array('preview', 'simulation', 'registry', 'state', 'scan', 'suggestions'), true)) {
            if (preg_match('/\b(hydrated|mapped|normalized|candidate|item|internal|phase|summary|registry|state)\b/i', $message)) {
                return true;
            }
        }

        if (isset($context['item_id']) || isset($context['item_key']) || isset($context['preview_item'])) {
            return true;
        }

        return false;
    }

    private static function write_fallback(array $row, $reason) {
        $rows = self::fallback_rows();
        $row['fallback_reason'] = sanitize_key($reason);
        array_unshift($rows, $row);
        $rows = array_slice($rows, 0, self::MAX_FALLBACK_ROWS);
        update_option(self::FALLBACK_OPTION, $rows, false);
    }

    private static function clean_level($level) {
        $level = strtoupper(sanitize_key($level));
        $allowed = array('INFO', 'WARNING', 'ERROR', 'DEBUG');
        return in_array($level, $allowed, true) ? $level : 'INFO';
    }

    private static function sanitize_context(array $context) {
        $clean = array();

        foreach ($context as $key => $value) {
            $key = sanitize_key(is_string($key) ? $key : 'item');

            if (is_array($value)) {
                $clean[$key] = self::sanitize_context($value);
            } elseif (is_bool($value)) {
                $clean[$key] = $value;
            } elseif (is_int($value) || is_float($value)) {
                $clean[$key] = $value;
            } elseif ($value === null) {
                $clean[$key] = null;
            } else {
                $clean[$key] = sanitize_text_field((string) $value);
            }
        }

        return $clean;
    }
}
