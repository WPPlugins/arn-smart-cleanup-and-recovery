<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Checks whether the backup folder can be opened from the web (DFX-F-004).
 *
 * A probe file holding a random token is written into the backup folder and
 * requested from the site itself over HTTP, as WordPress' own loopback checks
 * do. When the token comes back, the server ignores the folder's .htaccess
 * (common on Nginx and IIS) and anyone who learns the folder name can download
 * the backups: the Backup & Restore page warns the administrator, who can move
 * new backups to a folder outside the web roots in Settings > Backup.
 *
 * Runs only in the admin area - when the Backup & Restore page opens or a
 * manual backup starts and the last result is older than a day, and from the
 * "Check again" button - never in a visitor's request.
 */
class ARNSMTCLARC_Backup_Access_Check {
    const OPTION = 'arnsmtclarc_backup_access_check';

    /**
     * The last result: 'status' (protected, public, unknown or outside),
     * 'checked_at' (Unix time) and 'folder' (hash of the checked folder path).
     */
    public static function latest() {
        $result = get_option(self::OPTION, array());
        return is_array($result) ? $result : array();
    }

    /** The last result while it is less than a day old and for the current folder, else a new check. */
    public static function maybe_run() {
        $latest = self::latest();
        $fresh = !empty($latest['checked_at']) && (time() - (int) $latest['checked_at']) < DAY_IN_SECONDS;
        if ($fresh && ($latest['folder'] ?? '') === md5(ARNSMTCLARC_Backup_Storage::base_dir())) {
            return $latest;
        }
        return self::run();
    }

    public static function run() {
        $folder = ARNSMTCLARC_Backup_Storage::base_dir();
        $url = ARNSMTCLARC_Backup_Storage::base_url();
        $result = array(
            // A folder outside the web roots has no web address to request.
            'status' => $url === '' ? 'outside' : self::probe($folder, $url),
            'checked_at' => time(),
            'folder' => md5($folder),
        );
        update_option(self::OPTION, $result, false);
        return $result;
    }

    private static function probe($folder, $url) {
        $token = bin2hex(random_bytes(16));
        $name = 'access-check-' . bin2hex(random_bytes(8)) . '.txt';
        if (file_put_contents($folder . $name, $token) === false) {
            return 'unknown';
        }

        $response = wp_safe_remote_get($url . $name, array(
            'timeout' => 5,
            'redirection' => 0,
            // Same as WordPress' own loopback requests (Site Health).
            'sslverify' => apply_filters('https_local_ssl_verify', false), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core filter for loopback requests, applied as core does.
        ));
        wp_delete_file($folder . $name);

        if (is_wp_error($response)) {
            return 'unknown';
        }
        $code = (int) wp_remote_retrieve_response_code($response);
        if ($code === 200 && strpos((string) wp_remote_retrieve_body($response), $token) !== false) {
            return 'public';
        }
        // Refused or not found (or a page without the token): the file was not served.
        // A redirect or a server error says nothing either way.
        return ($code === 200 || ($code >= 400 && $code < 500)) ? 'protected' : 'unknown';
    }
}
