<?php
if (!defined('ABSPATH')) {
    exit;
}

/** All 17 tables are created up front at activation, not piecemeal. */
class ARNSMTCLARC_Schema {
    /** The tables create_tables() makes, without the site's table prefix. */
    const TABLES = array(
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
    );

    public static function create_tables() {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset_collate = $wpdb->get_charset_collate();
        $sessions = $wpdb->prefix . 'arnsmtclarc_scan_sessions';
        $results = $wpdb->prefix . 'arnsmtclarc_results';
        $logs = $wpdb->prefix . 'arnsmtclarc_logs';
        $suggestions = $wpdb->prefix . 'arnsmtclarc_suggestions';
        $previews = $wpdb->prefix . 'arnsmtclarc_previews';
        $cleanups = $wpdb->prefix . 'arnsmtclarc_cleanups';
        $verifications = $wpdb->prefix . 'arnsmtclarc_verifications';
        $snapshots = $wpdb->prefix . 'arnsmtclarc_snapshots';
        $simulations = $wpdb->prefix . 'arnsmtclarc_simulations';
        $queue_jobs = $wpdb->prefix . 'arnsmtclarc_queue_jobs';
        $locks = $wpdb->prefix . 'arnsmtclarc_locks';
        $health_scores = $wpdb->prefix . 'arnsmtclarc_health_scores';
        $advisor_issues = $wpdb->prefix . 'arnsmtclarc_advisor_issues';
        $reports = $wpdb->prefix . 'arnsmtclarc_reports';
        $history = $wpdb->prefix . 'arnsmtclarc_history';
        $notifications = $wpdb->prefix . 'arnsmtclarc_notifications';
        $backups = $wpdb->prefix . 'arnsmtclarc_backups';

        dbDelta("CREATE TABLE {$sessions} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            scan_id VARCHAR(64) NOT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'pending',
            scope VARCHAR(64) NOT NULL DEFAULT 'all',
            totals_json LONGTEXT NULL,
            started_at DATETIME NULL,
            completed_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY scan_id (scan_id),
            KEY status (status)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$results} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            scan_id VARCHAR(64) NOT NULL,
            module VARCHAR(64) NOT NULL,
            item_type VARCHAR(64) NOT NULL,
            item_key VARCHAR(191) NOT NULL,
            severity VARCHAR(20) NOT NULL DEFAULT 'info',
            risk VARCHAR(20) NOT NULL DEFAULT 'low',
            confidence TINYINT UNSIGNED NOT NULL DEFAULT 0,
            payload_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY scan_id (scan_id),
            KEY module (module),
            KEY severity (severity)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$suggestions} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            scan_id VARCHAR(64) NOT NULL,
            suggestion_type VARCHAR(64) NOT NULL,
            module VARCHAR(64) NOT NULL,
            label VARCHAR(191) NOT NULL,
            description TEXT NULL,
            item_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
            risk VARCHAR(20) NOT NULL DEFAULT 'low',
            confidence TINYINT UNSIGNED NOT NULL DEFAULT 0,
            priority VARCHAR(20) NOT NULL DEFAULT 'low',
            recommended_action VARCHAR(64) NOT NULL DEFAULT 'review',
            payload_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY scan_id (scan_id),
            KEY module (module),
            KEY risk (risk),
            KEY priority (priority)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$previews} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            preview_id VARCHAR(64) NOT NULL,
            scan_id VARCHAR(64) NOT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'ready',
            item_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
            risk VARCHAR(20) NOT NULL DEFAULT 'low',
            confidence TINYINT UNSIGNED NOT NULL DEFAULT 0,
            summary_json LONGTEXT NULL,
            items_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY preview_id (preview_id),
            KEY scan_id (scan_id),
            KEY status (status)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$simulations} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            simulation_id VARCHAR(64) NOT NULL,
            preview_id VARCHAR(64) NOT NULL,
            scan_id VARCHAR(64) NOT NULL,
            scope VARCHAR(64) NOT NULL DEFAULT 'all',
            status VARCHAR(32) NOT NULL DEFAULT 'ready',
            checksum VARCHAR(191) NOT NULL DEFAULT '',
            summary_json LONGTEXT NULL,
            items_json LONGTEXT NULL,
            expires_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY simulation_id (simulation_id),
            KEY preview_id (preview_id),
            KEY scan_id (scan_id),
            KEY scope (scope),
            KEY status (status),
            KEY expires_at (expires_at)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$cleanups} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            cleanup_id VARCHAR(64) NOT NULL,
            preview_id VARCHAR(64) NOT NULL,
            scan_id VARCHAR(64) NOT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'completed',
            item_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
            deleted_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
            skipped_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
            failed_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
            summary_json LONGTEXT NULL,
            items_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY cleanup_id (cleanup_id),
            KEY preview_id (preview_id),
            KEY scan_id (scan_id),
            KEY status (status)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$verifications} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            verify_id VARCHAR(64) NOT NULL,
            cleanup_id VARCHAR(64) NOT NULL,
            preview_id VARCHAR(64) NOT NULL,
            scan_id VARCHAR(64) NOT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'verified',
            checked_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
            verified_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
            remaining_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
            skipped_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
            failed_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
            summary_json LONGTEXT NULL,
            items_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY verify_id (verify_id),
            KEY cleanup_id (cleanup_id),
            KEY scan_id (scan_id),
            KEY status (status)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$snapshots} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            snapshot_id VARCHAR(64) NOT NULL,
            preview_id VARCHAR(64) NOT NULL,
            simulation_id VARCHAR(64) NOT NULL,
            cleanup_id VARCHAR(64) NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'snapshot_restorable',
            created_by BIGINT UNSIGNED NOT NULL DEFAULT 0,
            site_url VARCHAR(191) NOT NULL DEFAULT '',
            record_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
            estimated_restore_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
            summary_json LONGTEXT NULL,
            records_json LONGTEXT NULL,
            package_json LONGTEXT NULL,
            expires_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY snapshot_id (snapshot_id),
            KEY preview_id (preview_id),
            KEY simulation_id (simulation_id),
            KEY cleanup_id (cleanup_id),
            KEY created_by (created_by),
            KEY status (status)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$queue_jobs} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            job_id VARCHAR(64) NOT NULL,
            job_type VARCHAR(64) NOT NULL,
            reference_type VARCHAR(64) NOT NULL DEFAULT '',
            reference_id VARCHAR(64) NOT NULL DEFAULT '',
            status VARCHAR(32) NOT NULL DEFAULT 'pending',
            progress TINYINT UNSIGNED NOT NULL DEFAULT 0,
            attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
            payload_json LONGTEXT NULL,
            cursor_json LONGTEXT NULL,
            last_error TEXT NULL,
            started_at DATETIME NULL,
            completed_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY job_id (job_id),
            KEY job_type (job_type),
            KEY status (status),
            KEY reference_type (reference_type),
            KEY created_at (created_at)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$locks} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            lock_id VARCHAR(64) NOT NULL,
            operation_type VARCHAR(64) NOT NULL,
            owner VARCHAR(191) NOT NULL DEFAULT '',
            started_at DATETIME NOT NULL,
            expires_at DATETIME NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY lock_id (lock_id),
            KEY operation_type (operation_type),
            KEY expires_at (expires_at)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$health_scores} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            scan_id VARCHAR(64) NOT NULL DEFAULT '',
            score TINYINT UNSIGNED NOT NULL DEFAULT 0,
            band VARCHAR(32) NOT NULL DEFAULT '',
            breakdown_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY scan_id (scan_id),
            KEY score (score),
            KEY created_at (created_at)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$advisor_issues} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            scan_id VARCHAR(64) NOT NULL DEFAULT '',
            issue_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
            report_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY scan_id (scan_id),
            KEY created_at (created_at)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$reports} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            report_id VARCHAR(64) NOT NULL,
            report_type VARCHAR(64) NOT NULL,
            file_path TEXT NULL,
            file_url TEXT NULL,
            payload_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            expires_at DATETIME NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY report_id (report_id),
            KEY report_type (report_type),
            KEY created_at (created_at)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$history} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_type VARCHAR(64) NOT NULL,
            reference_id VARCHAR(64) NOT NULL DEFAULT '',
            payload_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY event_type (event_type),
            KEY reference_id (reference_id),
            KEY created_at (created_at)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$notifications} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            event_type VARCHAR(64) NOT NULL,
            severity VARCHAR(32) NOT NULL DEFAULT 'info',
            title VARCHAR(191) NOT NULL DEFAULT '',
            message TEXT NULL,
            payload_json LONGTEXT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'stored',
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY event_type (event_type),
            KEY severity (severity),
            KEY status (status),
            KEY created_at (created_at)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$backups} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            backup_id VARCHAR(64) NOT NULL,
            backup_type VARCHAR(64) NOT NULL DEFAULT 'full',
            status VARCHAR(32) NOT NULL DEFAULT 'pending',
            storage VARCHAR(32) NOT NULL DEFAULT 'local',
            file_path TEXT NULL,
            file_url TEXT NULL,
            manifest_json LONGTEXT NULL,
            size_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
            checksum VARCHAR(191) NOT NULL DEFAULT '',
            restore_ready TINYINT UNSIGNED NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            completed_at DATETIME NULL,
            expires_at DATETIME NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY backup_id (backup_id),
            KEY backup_type (backup_type),
            KEY status (status),
            KEY restore_ready (restore_ready),
            KEY created_at (created_at)
        ) {$charset_collate};");

        dbDelta("CREATE TABLE {$logs} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            level VARCHAR(20) NOT NULL,
            source VARCHAR(100) NOT NULL,
            message TEXT NOT NULL,
            context_json LONGTEXT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            KEY level (level),
            KEY source (source),
            KEY created_at (created_at)
        ) {$charset_collate};");
    }
}
