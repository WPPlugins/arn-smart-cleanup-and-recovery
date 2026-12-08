<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- page templates are included inside Admin_Router::render_callback(), so these variables are function-scoped, not globals
if (!defined('ABSPATH')) {
    exit;
}

// Every kept backup and every snapshot that can still be restored: the restore,
// download and delete buttons of a backup or snapshot are only in these lists.
$backups = ARNSMTCLARC_Backup_Repository::all();
$health = ARNSMTCLARC_Backup_Health_Analyzer::analyze();
$intelligence = ARNSMTCLARC_Backup_Recommendation_Engine::build();
$snapshots = ARNSMTCLARC_Snapshot_Repository::listing(20);
// Is the backup folder reachable from the web? Checked at most once a day (DFX-F-004).
$access = ARNSMTCLARC_Backup_Access_Check::maybe_run();

arnsmtclarc_render_module_shell(array(
    'title'       => __('Backup & Restore', 'arn-smart-cleanup-and-recovery'),
    'description' => __('Full/database/uploads backups, snapshots, and guided restore.', 'arn-smart-cleanup-and-recovery'),
    'icon'        => 'backup',
    'scope'       => null,
    // This page's own jobs are keyed by backup_id, not a Scope_Registry
    // scope, so the hero's Queue Progress bar must be scoped explicitly
    // to 'backup' jobs (it can't fall back to a scan scope here).
    'queue_reference_type' => 'backup',
    // Hero ring shows this page's own Backup component score
    // (Backup_Health_Analyzer - always computed regardless of scan
    // state, so this page never shows the neutral "no data" idle ring).
    'health_component' => 'backup',
    'center_title' => __('Backup & Restore Center', 'arn-smart-cleanup-and-recovery'),
    'center_desc'  => __('Snapshots, local backups, safe restore wizard, rollback history, policy and emergency recovery tools.', 'arn-smart-cleanup-and-recovery'),
    // These four buttons map directly to create_backup's backup_type
    // param (full/database/uploads/files) - no separate backend feature.
    'actions'     => array(
        array('label' => __('Full Backup', 'arn-smart-cleanup-and-recovery'), 'command' => 'create_backup', 'primary' => true, 'params' => array('backup_type' => 'full')),
        array('label' => __('Database Only', 'arn-smart-cleanup-and-recovery'), 'command' => 'create_backup', 'params' => array('backup_type' => 'database')),
        array('label' => __('Uploads Only', 'arn-smart-cleanup-and-recovery'), 'command' => 'create_backup', 'params' => array('backup_type' => 'uploads')),
        array('label' => __('Plugins/Themes Only', 'arn-smart-cleanup-and-recovery'), 'command' => 'create_backup', 'params' => array('backup_type' => 'files')),
        // The shared 'refresh' command dispatches by target; 'backup_intelligence' rebuilds health/recommendation data.
        array('label' => __('Refresh Backup Intelligence', 'arn-smart-cleanup-and-recovery'), 'command' => 'refresh', 'params' => array('target' => 'backup_intelligence')),
    ),
    'tabs'        => array(
        'backup-center' => array(
            'label'  => __('Backup Center', 'arn-smart-cleanup-and-recovery'),
            'render' => static function () use ($backups, $health, $intelligence, $access) {
                ?>
                <?php
                // Same 80/50 traffic-light thresholds as Health_Score_Builder.
                $backup_health_tone = $health['score'] >= 80 ? 'success' : ($health['score'] >= 50 ? 'warning' : 'error');
                $severity_tones = array('critical' => 'error', 'high' => 'error', 'medium' => 'warning', 'warning' => 'warning', 'low' => 'info', 'info' => 'info');
                $settings_url = admin_url('admin.php?page=arn-smart-cleanup-and-recovery-settings&tab=backup');
                $storage_path = (string) (ARNSMTCLARC_Settings_Manager::get_settings()['backup_storage_path'] ?? '');
                $uses_custom_folder = ARNSMTCLARC_Backup_Storage::uses_custom_folder();
                // Backups made before the backup folder was changed stay in uploads until deleted.
                $uploads_base = wp_normalize_path(ARNSMTCLARC_Backup_Storage::uploads_base_path());
                $older_in_uploads = $uses_custom_folder ? count(array_filter($backups, static function ($row) use ($uploads_base) {
                    return strpos(wp_normalize_path((string) ($row['file_path'] ?? '')), $uploads_base) === 0;
                })) : 0;
                $access_messages = array(
                    'public' => __('Your backup folder can be opened from the web: this server does not apply the folder\'s .htaccess protection (common on Nginx and IIS), so anyone who learns the folder name could download your backups. Set a backup folder outside the web root in Settings > Backup, or add a server rule that denies access to uploads/arnsmtclarc/.', 'arn-smart-cleanup-and-recovery'),
                    'unknown' => __('Could not check whether the backup folder can be opened from the web (the site could not reach itself). On Nginx or IIS, set a backup folder outside the web root in Settings > Backup, or deny access to uploads/arnsmtclarc/ in the server configuration.', 'arn-smart-cleanup-and-recovery'),
                    'protected' => __('The backup folder cannot be opened from the web.', 'arn-smart-cleanup-and-recovery'),
                    'outside' => __('Backups are stored outside the web root, in the folder set in Settings > Backup.', 'arn-smart-cleanup-and-recovery'),
                );
                $access_status = $access['status'] ?? 'unknown';
                ?>
                <h2><?php esc_html_e('Backup Center', 'arn-smart-cleanup-and-recovery'); ?></h2>
                <?php if ($storage_path !== '' && !$uses_custom_folder) : ?>
                    <div class="arnsmtclarc-alert arnsmtclarc-alert-warning">
                        <span><?php esc_html_e('The backup folder set in Settings > Backup cannot be used (it must be outside the web roots and writable), so new backups go to the uploads folder.', 'arn-smart-cleanup-and-recovery'); ?> <a href="<?php echo esc_url($settings_url); ?>"><?php esc_html_e('Open Settings > Backup', 'arn-smart-cleanup-and-recovery'); ?></a></span>
                    </div>
                <?php endif; ?>
                <div class="arnsmtclarc-alert <?php echo esc_attr(in_array($access_status, array('public', 'unknown'), true) ? 'arnsmtclarc-alert-warning' : 'arnsmtclarc-alert-info'); ?>">
                    <span>
                        <?php echo esc_html($access_messages[$access_status] ?? $access_messages['unknown']); ?>
                        <?php if (!empty($access['checked_at'])) : ?>
                            <?php echo esc_html(sprintf(/* translators: %s: date and time of the last check */ __('Last checked: %s.', 'arn-smart-cleanup-and-recovery'), wp_date('Y-m-d H:i', (int) $access['checked_at']))); ?>
                        <?php endif; ?>
                        <?php if (in_array($access_status, array('public', 'unknown'), true)) : ?>
                            <a href="<?php echo esc_url($settings_url); ?>"><?php esc_html_e('Open Settings > Backup', 'arn-smart-cleanup-and-recovery'); ?></a>
                        <?php endif; ?>
                    </span>
                    <button class="arnsmtclarc-btn is-outline arnsmtclarc-btn-sm" type="button" data-arnsmtclarc-command="check_backup_access"><?php esc_html_e('Check again', 'arn-smart-cleanup-and-recovery'); ?></button>
                </div>
                <?php if ($older_in_uploads > 0) : ?>
                    <div class="arnsmtclarc-alert arnsmtclarc-alert-warning">
                        <span><?php echo esc_html(sprintf(/* translators: %d: number of backups */ _n('%d backup listed below is still in the uploads folder: it was made before the backup folder was changed. Delete it when you no longer need it.', '%d backups listed below are still in the uploads folder: they were made before the backup folder was changed. Delete them when you no longer need them.', $older_in_uploads, 'arn-smart-cleanup-and-recovery'), $older_in_uploads)); ?></span>
                    </div>
                <?php endif; ?>
                <div class="arnsmtclarc-grid arnsmtclarc-grid-4">
                    <?php arnsmtclarc_render_icon_stat_card('backup-health', $backup_health_tone, $health['score'] . '/100', __('Health score', 'arn-smart-cleanup-and-recovery'), $health['band']); ?>
                    <?php arnsmtclarc_render_icon_stat_card('backup', 'info', $health['total_backups'], __('Total backups', 'arn-smart-cleanup-and-recovery')); ?>
                    <?php arnsmtclarc_render_icon_stat_card('last-scan', 'info', $health['latest_backup_age_hours'] !== null ? (round($health['latest_backup_age_hours'], 1) . 'h') : '—', __('Latest backup age', 'arn-smart-cleanup-and-recovery')); ?>
                    <?php arnsmtclarc_render_icon_stat_card('backup', 'info', size_format((int) $health['storage_used_bytes']), __('Storage used', 'arn-smart-cleanup-and-recovery')); ?>
                </div>

                <?php if (!empty($intelligence['recommendations'])) : ?>
                    <div class="arnsmtclarc-record-panel">
                        <div class="arnsmtclarc-record-head"><strong><?php esc_html_e('Recommendations', 'arn-smart-cleanup-and-recovery'); ?></strong></div>
                        <div class="arnsmtclarc-grid arnsmtclarc-grid-2">
                            <?php foreach ($intelligence['recommendations'] as $rec) : ?>
                                <?php arnsmtclarc_render_accent_row('notifications', $severity_tones[$rec['severity']] ?? 'info', ucfirst($rec['severity']), $rec['message']); ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="arnsmtclarc-record-panel">
                    <div class="arnsmtclarc-record-head"><strong><?php esc_html_e('Recent Backups', 'arn-smart-cleanup-and-recovery'); ?></strong></div>
                    <?php if (empty($backups)) : ?>
                        <div class="arnsmtclarc-empty-state">
                            <strong><?php esc_html_e('No backups yet.', 'arn-smart-cleanup-and-recovery'); ?></strong>
                            <span><?php esc_html_e('Use one of the Full/Database/Uploads/Plugins backup buttons above to make one.', 'arn-smart-cleanup-and-recovery'); ?></span>
                        </div>
                    <?php else : ?>
                        <?php
                        // Tone by real backup status: completed=success, failed=error, else info.
                        $backup_tones = array('completed' => 'success', 'failed' => 'error');
                        ?>
                        <ul class="arnsmtclarc-detail-list arnsmtclarc-grid arnsmtclarc-grid-2">
                            <?php foreach ($backups as $row) : ?>
                                <li class="arnsmtclarc-border-left-<?php echo esc_attr($backup_tones[$row['status']] ?? 'info'); ?> arnsmtclarc-pl-12">
                                    <div>
                                        <strong><?php echo esc_html($row['backup_id']); ?></strong>
                                        <span><?php echo esc_html(ucfirst($row['backup_type'])); ?> &middot; <?php echo esc_html($row['status']); ?> &middot; <?php echo esc_html(size_format((int) $row['size_bytes'])); ?></span>
                                        <small><?php echo esc_html($row['created_at']); ?> &middot; <?php echo !empty($row['restore_ready']) ? esc_html__('Restore-ready', 'arn-smart-cleanup-and-recovery') : esc_html__('Not restore-ready', 'arn-smart-cleanup-and-recovery'); ?></small>
                                    </div>
                                    <div class="arnsmtclarc-inline-actions">
                                        <button class="arnsmtclarc-btn is-outline arnsmtclarc-btn-sm" type="button" data-arnsmtclarc-command="verify_backup" data-arnsmtclarc-params="<?php echo esc_attr(wp_json_encode(array('backup_id' => $row['backup_id']))); ?>"><?php esc_html_e('Verify', 'arn-smart-cleanup-and-recovery'); ?></button>
                                        <a class="arnsmtclarc-btn is-outline arnsmtclarc-btn-sm" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=arnsmtclarc_download_backup&backup_id=' . rawurlencode($row['backup_id'])), 'arnsmtclarc_download_backup')); ?>"><?php esc_html_e('Download', 'arn-smart-cleanup-and-recovery'); ?></a>
                                        <button class="arnsmtclarc-btn is-danger-soft arnsmtclarc-btn-sm" type="button" data-arnsmtclarc-command="delete_backup" data-arnsmtclarc-params="<?php echo esc_attr(wp_json_encode(array('backup_id' => $row['backup_id'], 'confirm_delete' => '1'))); ?>" data-arnsmtclarc-confirm="<?php esc_attr_e('Delete this backup permanently? This cannot be undone.', 'arn-smart-cleanup-and-recovery'); ?>"><?php esc_html_e('Delete', 'arn-smart-cleanup-and-recovery'); ?></button>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
                <?php
            },
        ),
        'snapshots-rollback' => array(
            'label'  => __('Snapshots & Rollback', 'arn-smart-cleanup-and-recovery'),
            // Intentionally duplicates the Backup Center list markup - this
            // tab shows Recent Backups (real create_backup records) plus
            // Recent Snapshots (Cleanup's automatic pre-cleanup snapshots),
            // two distinct data sources that both belong here.
            'render' => static function () use ($snapshots, $backups) {
                ?>
                <h2><?php esc_html_e('Snapshots & Rollback', 'arn-smart-cleanup-and-recovery'); ?></h2>
                <div class="arnsmtclarc-alert arnsmtclarc-alert-info">
                    <span><?php esc_html_e('Snapshots are captured automatically right before Cleanup runs (Confirm Cleanup and Auto Mode). Restoring one rolls back every row Cleanup changed for that run.', 'arn-smart-cleanup-and-recovery'); ?></span>
                </div>
                <div class="arnsmtclarc-record-panel">
                    <div class="arnsmtclarc-record-head"><strong><?php esc_html_e('Recent Backups', 'arn-smart-cleanup-and-recovery'); ?></strong></div>
                    <?php if (empty($backups)) : ?>
                        <div class="arnsmtclarc-empty-state">
                            <strong><?php esc_html_e('No backups yet.', 'arn-smart-cleanup-and-recovery'); ?></strong>
                            <span><?php esc_html_e('Use one of the backup buttons at the top of this page to make one.', 'arn-smart-cleanup-and-recovery'); ?></span>
                        </div>
                    <?php else : ?>
                        <?php $backup_tones = array('completed' => 'success', 'failed' => 'error'); ?>
                        <ul class="arnsmtclarc-detail-list arnsmtclarc-grid arnsmtclarc-grid-2">
                            <?php foreach ($backups as $row) : ?>
                                <li class="arnsmtclarc-border-left-<?php echo esc_attr($backup_tones[$row['status']] ?? 'info'); ?> arnsmtclarc-pl-12">
                                    <div>
                                        <strong><?php echo esc_html($row['backup_id']); ?></strong>
                                        <span><?php echo esc_html(ucfirst($row['backup_type'])); ?> &middot; <?php echo esc_html($row['status']); ?> &middot; <?php echo esc_html(size_format((int) $row['size_bytes'])); ?></span>
                                        <small><?php echo esc_html($row['created_at']); ?> &middot; <?php echo !empty($row['restore_ready']) ? esc_html__('Restore-ready', 'arn-smart-cleanup-and-recovery') : esc_html__('Not restore-ready', 'arn-smart-cleanup-and-recovery'); ?></small>
                                    </div>
                                    <div class="arnsmtclarc-inline-actions">
                                        <a class="arnsmtclarc-btn is-outline arnsmtclarc-btn-sm" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=arnsmtclarc_download_backup&backup_id=' . rawurlencode($row['backup_id'])), 'arnsmtclarc_download_backup')); ?>"><?php esc_html_e('Download', 'arn-smart-cleanup-and-recovery'); ?></a>
                                        <?php if (!empty($row['restore_ready'])) : ?>
                                            <button class="arnsmtclarc-btn is-danger-soft arnsmtclarc-btn-sm" type="button" data-arnsmtclarc-command="restore_backup" data-arnsmtclarc-params="<?php echo esc_attr(wp_json_encode(array('backup_id' => $row['backup_id'], 'confirm_restore' => 'RESTORE'))); ?>" data-arnsmtclarc-confirm="<?php esc_attr_e('This overwrites live data with this backup. Cleanup and Recovery takes a fresh safety backup first, but this cannot be casually undone. Continue?', 'arn-smart-cleanup-and-recovery'); ?>"><?php esc_html_e('Restore', 'arn-smart-cleanup-and-recovery'); ?></button>
                                        <?php endif; ?>
                                        <button class="arnsmtclarc-btn is-danger-soft arnsmtclarc-btn-sm" type="button" data-arnsmtclarc-command="delete_backup" data-arnsmtclarc-params="<?php echo esc_attr(wp_json_encode(array('backup_id' => $row['backup_id'], 'confirm_delete' => '1'))); ?>" data-arnsmtclarc-confirm="<?php esc_attr_e('Delete this backup permanently? This cannot be undone.', 'arn-smart-cleanup-and-recovery'); ?>"><?php esc_html_e('Delete', 'arn-smart-cleanup-and-recovery'); ?></button>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
                <div class="arnsmtclarc-record-panel">
                    <div class="arnsmtclarc-record-head"><strong><?php esc_html_e('Recent Snapshots', 'arn-smart-cleanup-and-recovery'); ?></strong></div>
                    <?php if (empty($snapshots)) : ?>
                        <div class="arnsmtclarc-empty-state">
                            <strong><?php esc_html_e('No snapshots yet.', 'arn-smart-cleanup-and-recovery'); ?></strong>
                            <span><?php esc_html_e('A snapshot is created the first time Verify approves a Cleanup run.', 'arn-smart-cleanup-and-recovery'); ?></span>
                        </div>
                    <?php else : ?>
                        <ul class="arnsmtclarc-detail-list arnsmtclarc-grid arnsmtclarc-grid-2">
                            <?php foreach ($snapshots as $snap) : ?>
                                <li class="arnsmtclarc-border-left-<?php echo esc_attr($snap['status'] !== 'snapshot_expired' ? 'success' : 'muted'); ?> arnsmtclarc-pl-12">
                                    <div>
                                        <strong><?php echo esc_html($snap['snapshot_id']); ?></strong>
                                        <span><?php echo esc_html($snap['status']); ?> &middot; <?php echo esc_html($snap['record_count']); ?> <?php esc_html_e('records', 'arn-smart-cleanup-and-recovery'); ?></span>
                                        <small><?php echo esc_html($snap['created_at']); ?> &middot; <?php esc_html_e('expires', 'arn-smart-cleanup-and-recovery'); ?> <?php echo esc_html($snap['expires_at']); ?></small>
                                    </div>
                                    <?php if ($snap['status'] !== 'snapshot_expired') : ?>
                                        <div class="arnsmtclarc-inline-actions">
                                            <button class="arnsmtclarc-btn is-danger-soft arnsmtclarc-btn-sm" type="button" data-arnsmtclarc-command="restore_snapshot" data-arnsmtclarc-params="<?php echo esc_attr(wp_json_encode(array('snapshot_id' => $snap['snapshot_id'], 'confirm_restore' => 'RESTORE'))); ?>" data-arnsmtclarc-confirm="<?php esc_attr_e('This restores every database row this Cleanup changed, back to its pre-cleanup value. Continue?', 'arn-smart-cleanup-and-recovery'); ?>"><?php esc_html_e('Restore Snapshot', 'arn-smart-cleanup-and-recovery'); ?></button>
                                        </div>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
                <?php
            },
        ),
        'restore-wizard' => array(
            'label'  => __('Restore Wizard', 'arn-smart-cleanup-and-recovery'),
            'render' => static function () use ($backups) {
                $restore_ready = array_values(array_filter($backups, static function ($row) { return !empty($row['restore_ready']); }));
                ?>
                <h2><?php esc_html_e('Restore Wizard', 'arn-smart-cleanup-and-recovery'); ?></h2>
                <div class="arnsmtclarc-alert arnsmtclarc-alert-warning">
                    <span><?php esc_html_e('Restoring a backup overwrites live data. Cleanup and Recovery automatically takes a fresh database safety backup right before restoring, but review the mode carefully first.', 'arn-smart-cleanup-and-recovery'); ?></span>
                </div>
                <?php if (empty($restore_ready)) : ?>
                    <div class="arnsmtclarc-empty-state">
                        <strong><?php esc_html_e('No restore-ready backups yet.', 'arn-smart-cleanup-and-recovery'); ?></strong>
                        <span><?php esc_html_e('Create a backup first using one of the buttons at the top of this page.', 'arn-smart-cleanup-and-recovery'); ?></span>
                    </div>
                <?php else : ?>
                    <form id="arnsmtclarc-restore-form">
                        <div class="arnsmtclarc-field-row">
                            <label for="arnsmtclarc-restore-backup"><?php esc_html_e('Backup', 'arn-smart-cleanup-and-recovery'); ?></label>
                            <select id="arnsmtclarc-restore-backup" name="backup_id">
                                <?php foreach ($restore_ready as $row) : ?>
                                    <option value="<?php echo esc_attr($row['backup_id']); ?>"><?php echo esc_html($row['backup_id'] . ' (' . $row['backup_type'] . ', ' . $row['created_at'] . ')'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="arnsmtclarc-field-row">
                            <label for="arnsmtclarc-restore-mode"><?php esc_html_e('Restore mode', 'arn-smart-cleanup-and-recovery'); ?></label>
                            <select id="arnsmtclarc-restore-mode" name="restore_mode">
                                <option value="safe_full"><?php esc_html_e('Safe full restore', 'arn-smart-cleanup-and-recovery'); ?></option>
                                <option value="database"><?php esc_html_e('Database only', 'arn-smart-cleanup-and-recovery'); ?></option>
                                <option value="options"><?php esc_html_e('Options table only', 'arn-smart-cleanup-and-recovery'); ?></option>
                                <option value="uploads"><?php esc_html_e('Uploads only', 'arn-smart-cleanup-and-recovery'); ?></option>
                                <option value="files"><?php esc_html_e('Plugins/themes files only', 'arn-smart-cleanup-and-recovery'); ?></option>
                            </select>
                        </div>
                        <label class="arnsmtclarc-toggle-row">
                            <input type="checkbox" name="maintenance_mode" checked>
                            <span><?php esc_html_e('Enable emergency maintenance mode during restore', 'arn-smart-cleanup-and-recovery'); ?></span>
                        </label>
                    </form>

                    <button class="arnsmtclarc-btn is-outline" type="button" data-arnsmtclarc-command="prepare_restore" data-arnsmtclarc-form="#arnsmtclarc-restore-form" data-arnsmtclarc-result-target="#arnsmtclarc-restore-plan"><?php esc_html_e('Preview Restore Plan', 'arn-smart-cleanup-and-recovery'); ?></button>
                    <pre id="arnsmtclarc-restore-plan" class="arnsmtclarc-profile-preview" hidden></pre>

                    <button class="arnsmtclarc-btn is-danger-soft" type="button" data-arnsmtclarc-command="restore_backup" data-arnsmtclarc-form="#arnsmtclarc-restore-form" data-arnsmtclarc-params="<?php echo esc_attr(wp_json_encode(array('confirm_restore' => 'RESTORE'))); ?>" data-arnsmtclarc-confirm="<?php esc_attr_e('This overwrites live data with the selected backup. A safety backup is taken first, but this cannot be undone lightly. Continue?', 'arn-smart-cleanup-and-recovery'); ?>"><?php esc_html_e('Restore Now', 'arn-smart-cleanup-and-recovery'); ?></button>
                <?php endif; ?>
                <?php
            },
        ),
        'storage-retention' => array(
            'label'  => __('Storage & Retention', 'arn-smart-cleanup-and-recovery'),
            'render' => static function () {
                $settings = ARNSMTCLARC_Settings_Manager::get_settings();
                ?>
                <h2><?php esc_html_e('Storage & Retention', 'arn-smart-cleanup-and-recovery'); ?></h2>
                <form id="arnsmtclarc-backup-policy-form">
                    <label class="arnsmtclarc-toggle-row">
                        <input type="checkbox" name="scheduled_backup" <?php checked(!empty($settings['scheduled_backup'])); ?>>
                        <span><?php esc_html_e('Scheduled automatic backups', 'arn-smart-cleanup-and-recovery'); ?></span>
                    </label>
                    <div class="arnsmtclarc-field-row">
                        <label for="arnsmtclarc-backup-freq"><?php esc_html_e('Schedule frequency', 'arn-smart-cleanup-and-recovery'); ?></label>
                        <select id="arnsmtclarc-backup-freq" name="backup_schedule_frequency">
                            <?php foreach (array('daily', 'weekly', 'monthly') as $freq) : ?>
                                <option value="<?php echo esc_attr($freq); ?>" <?php selected($settings['backup_schedule_frequency'], $freq); ?>><?php echo esc_html(ucfirst($freq)); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="arnsmtclarc-field-row">
                        <label for="arnsmtclarc-backup-schedule-type"><?php esc_html_e('Scheduled backup type', 'arn-smart-cleanup-and-recovery'); ?></label>
                        <select id="arnsmtclarc-backup-schedule-type" name="backup_schedule_type">
                            <?php foreach (array('full', 'database', 'uploads', 'files') as $type) : ?>
                                <option value="<?php echo esc_attr($type); ?>" <?php selected($settings['backup_schedule_type'], $type); ?>><?php echo esc_html(ucfirst($type)); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <label class="arnsmtclarc-toggle-row">
                        <input type="checkbox" name="backup_before_cleanup" <?php checked(!empty($settings['backup_before_cleanup'])); ?>>
                        <span><?php esc_html_e('Backup before cleanup: a database backup right before each cleanup. The latest 3 are kept on their own and do not count toward Retention count.', 'arn-smart-cleanup-and-recovery'); ?></span>
                    </label>
                    <div class="arnsmtclarc-field-row">
                        <label for="arnsmtclarc-retention-count"><?php esc_html_e('Retention count (backups to keep)', 'arn-smart-cleanup-and-recovery'); ?></label>
                        <input type="number" id="arnsmtclarc-retention-count" name="backup_retention_count" min="1" max="50" value="<?php echo esc_attr($settings['backup_retention_count']); ?>">
                    </div>
                    <div class="arnsmtclarc-field-row">
                        <label for="arnsmtclarc-max-age"><?php esc_html_e('Max backup age (days) before it is flagged stale', 'arn-smart-cleanup-and-recovery'); ?></label>
                        <input type="number" id="arnsmtclarc-max-age" name="backup_max_age_days" min="1" max="90" value="<?php echo esc_attr($settings['backup_max_age_days']); ?>">
                    </div>
                </form>
                <button class="arnsmtclarc-btn is-primary" type="button" data-arnsmtclarc-command="save_backup_policy" data-arnsmtclarc-form="#arnsmtclarc-backup-policy-form"><?php esc_html_e('Save Backup Policy', 'arn-smart-cleanup-and-recovery'); ?></button>
                <?php
            },
        ),
    ),
));
