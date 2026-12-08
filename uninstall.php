<?php
// phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
if (!defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

/**
 * Runs on one site (every site of a network, see below).
 *
 * The plugin's cron events are always removed: without the plugin nothing handles them.
 * Its options, tables, transients, the files under this site's uploads/arnsmtclarc/
 * (backups and reports), its backups-<suffix> folder in the backup folder set in
 * Settings > Backup and its log folders are removed only when this site turned on
 * Settings > Advanced > "Delete all Cleanup and Recovery data when the plugin is deleted";
 * otherwise the data and the files stay for a later reinstall.
 */
function arnsmtclarc_uninstall_site() {
    global $wpdb;

    foreach (array(
        'arnsmtclarc_async_queue_runner',
        'arnsmtclarc_scheduled_backup_event',
        'arnsmtclarc_scheduled_backup_continue',
        'arnsmtclarc_auto_mode_event',
        'arnsmtclarc_auto_mode_continue',
    ) as $hook) {
        wp_unschedule_hook($hook);
    }

    $settings = get_option('arnsmtclarc_settings', array());
    if (!is_array($settings) || empty($settings['delete_data_on_uninstall'])) {
        return;
    }

    // The log and backup folder names come from the private folder suffix, an option deleted below.
    $log_dirs = arnsmtclarc_uninstall_log_dirs();
    $storage_dir = arnsmtclarc_uninstall_storage_dir($settings);

    // The 17 tables of includes/storage/db/schema.php.
    foreach (array(
        'arnsmtclarc_scan_sessions',
        'arnsmtclarc_results',
        'arnsmtclarc_logs',
        'arnsmtclarc_suggestions',
        'arnsmtclarc_previews',
        'arnsmtclarc_cleanups',
        'arnsmtclarc_verifications',
        'arnsmtclarc_snapshots',
        'arnsmtclarc_simulations',
        'arnsmtclarc_queue_jobs',
        'arnsmtclarc_locks',
        'arnsmtclarc_health_scores',
        'arnsmtclarc_advisor_issues',
        'arnsmtclarc_reports',
        'arnsmtclarc_history',
        'arnsmtclarc_notifications',
        'arnsmtclarc_backups',
    ) as $table) {
        $wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}{$table}");
    }

    // Every option the plugin writes starts with "arnsmtclarc_" (settings, state,
    // per-verification records, run state, logger fallback ...); its transients too.
    // delete_option() keeps WordPress' option cache in step with the table.
    $option_names = $wpdb->get_col($wpdb->prepare(
        "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
        $wpdb->esc_like('arnsmtclarc_') . '%',
        $wpdb->esc_like('_transient_arnsmtclarc_') . '%',
        $wpdb->esc_like('_transient_timeout_arnsmtclarc_') . '%'
    ));
    foreach ((array) $option_names as $option_name) {
        delete_option($option_name);
    }

    // Transients kept in a persistent object cache never reach the options table.
    delete_transient('arnsmtclarc_health_score_cache');

    $files_dir = arnsmtclarc_uninstall_files_dir();
    if ($files_dir !== '') {
        arnsmtclarc_uninstall_remove_tree($files_dir);
    }

    if ($storage_dir !== '') {
        arnsmtclarc_uninstall_remove_tree($storage_dir);
    }

    foreach ($log_dirs as $log_dir) {
        arnsmtclarc_uninstall_remove_tree($log_dir);
    }
}

/**
 * The real path of this site's uploads/arnsmtclarc/ folder, or '' when there is
 * nothing the plugin may delete (see arnsmtclarc_uninstall_owned_dir()).
 */
function arnsmtclarc_uninstall_files_dir() {
    $uploads = wp_upload_dir(null, false);
    if (!empty($uploads['error']) || empty($uploads['basedir'])) {
        return '';
    }

    return arnsmtclarc_uninstall_owned_dir($uploads['basedir'], 'arnsmtclarc');
}

/**
 * The real path of this site's backups-<suffix> folder inside the backup folder set in
 * Settings > Backup, or '' when none is set or there is nothing the plugin may delete
 * (see arnsmtclarc_uninstall_owned_dir()). The folder the administrator chose stays.
 */
function arnsmtclarc_uninstall_storage_dir(array $settings) {
    $path = trim((string) ($settings['backup_storage_path'] ?? ''));
    $suffix = (string) get_option('arnsmtclarc_private_dir_suffix', '');
    if ($path === '' || !preg_match('/^[a-f0-9]{32}$/D', $suffix)) {
        return '';
    }

    return arnsmtclarc_uninstall_owned_dir($path, 'backups-' . $suffix);
}

/**
 * The real paths of this site's log folders: arnsmtclarc-logs-<name> in its uploads
 * folder and the central copy in the main site's uploads folder (the same folder on a
 * single site). The name is derived from the private folder suffix as ARNSMTCLARC_Logger
 * derives it; without a valid suffix the plugin never wrote a log folder.
 */
function arnsmtclarc_uninstall_log_dirs() {
    $suffix = (string) get_option('arnsmtclarc_private_dir_suffix', '');
    if (!preg_match('/^[a-f0-9]{32}$/D', $suffix)) {
        return array();
    }

    $name = 'arnsmtclarc-logs-' . substr(hash_hmac('sha256', 'log-folder', $suffix), 0, 32);
    $parents = array();
    $uploads = wp_upload_dir(null, false);
    if (empty($uploads['error']) && !empty($uploads['basedir'])) {
        $parents[] = $uploads['basedir'];
    }
    $central = arnsmtclarc_uninstall_central_uploads_dir();
    if ($central !== '') {
        $parents[] = $central;
    }

    $dirs = array();
    foreach ($parents as $parent) {
        $dir = arnsmtclarc_uninstall_owned_dir($parent, $name);
        if ($dir !== '') {
            $dirs[] = $dir;
        }
    }

    return array_values(array_unique($dirs));
}

/**
 * The uploads folder of the network's main site, where ARNSMTCLARC_Logger keeps the
 * central log copy (wp_upload_dir() there, custom upload locations included); on a
 * single site it is the site's own uploads folder. '' when WordPress cannot report it.
 */
function arnsmtclarc_uninstall_central_uploads_dir() {
    $switched = false;
    if (is_multisite() && !is_main_site()) {
        switch_to_blog(get_main_site_id());
        $switched = true;
    }

    $uploads = wp_upload_dir(null, false);

    if ($switched) {
        restore_current_blog();
    }

    return (empty($uploads['error']) && !empty($uploads['basedir'])) ? (string) $uploads['basedir'] : '';
}

/**
 * The real path of the folder $name directly inside $parent, or '' when there is
 * nothing the plugin may delete: no parent folder, no such folder, or an entry that
 * resolves anywhere else than directly inside the parent (a symbolic link or
 * junction pointing outside it).
 */
function arnsmtclarc_uninstall_owned_dir($parent, $name) {
    $parent_real = realpath($parent);
    $path = rtrim($parent, '/\\') . '/' . $name;
    if ($parent_real === false || is_link($path) || !is_dir($path)) {
        return '';
    }

    $real = realpath($path);
    if ($real === false || wp_normalize_path($real) !== wp_normalize_path($parent_real) . '/' . $name) {
        return '';
    }

    return wp_normalize_path($real);
}

/**
 * Deletes a folder and everything in it without following links: an entry that is a
 * symbolic link or junction, or that resolves outside its parent folder, loses only
 * the link itself, never the files it points to. Local file-system deletion is used
 * instead of WP_Filesystem: no FTP credentials can be asked for during uninstall, and
 * WP_Filesystem's recursive delete follows links.
 */
function arnsmtclarc_uninstall_remove_tree($dir) {
    $entries = scandir($dir);
    if ($entries === false) {
        return;
    }

    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }

        $path = $dir . '/' . $entry;
        $real = realpath($path);
        $is_link = is_link($path) || ($real !== false && wp_normalize_path($real) !== $path);

        if ($is_link) {
            wp_delete_file($path);
            if (file_exists($path) || is_link($path)) {
                // A junction or a link to a folder on Windows: rmdir() removes only the link.
                rmdir($path);
            }
        } elseif (is_dir($path)) {
            arnsmtclarc_uninstall_remove_tree($path);
        } else {
            wp_delete_file($path);
        }
    }

    // A file that could not be deleted keeps its folder (and no warning is raised).
    if (count((array) scandir($dir)) === 2) {
        rmdir($dir);
    }
}

if (is_multisite()) {
    // Plugin data is per site; each site's own setting decides for its data.
    foreach (get_sites(array('fields' => 'ids', 'number' => 0)) as $arnsmtclarc_site_id) {
        switch_to_blog((int) $arnsmtclarc_site_id);
        arnsmtclarc_uninstall_site();
        restore_current_blog();
    }
} else {
    arnsmtclarc_uninstall_site();
}
