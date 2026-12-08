<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- page templates are included inside Admin_Router::render_callback(), so these variables are function-scoped, not globals
if (!defined('ABSPATH')) {
    exit;
}

/**
 * System Cleanup lives inside Diagnostics (it's runtime maintenance, same
 * domain as Runtime_Health) rather than its own tab. Config Portability
 * and notification testing live on the Settings page instead.
 */
$logs = ARNSMTCLARC_Log_Repository::latest(20);
$reports = ARNSMTCLARC_Report_Repository::latest(20);
$snapshots = ARNSMTCLARC_Snapshot_Repository::listing(10);
$health = ARNSMTCLARC_Runtime_Health::report();
$hardening = ARNSMTCLARC_Hardening_Auditor::audit();
$cleanup_stats = ARNSMTCLARC_System_Cleanup_Manager::stats();

arnsmtclarc_render_module_shell(array(
    'title'       => __('Tools', 'arn-smart-cleanup-and-recovery'),
    'description' => __('Logs, reports, snapshot explorer, diagnostics, and hardening checks.', 'arn-smart-cleanup-and-recovery'),
    'icon'        => 'diagnostics',
    'scope'       => null,
    'center_title' => __('Tools Center', 'arn-smart-cleanup-and-recovery'),
    'center_desc'  => __('Reports, diagnostics, logs, hardening and runtime maintenance tools.', 'arn-smart-cleanup-and-recovery'),
    'actions'     => array(),
    'tabs'        => array(
        'activity' => array(
            'label'  => __('Activity', 'arn-smart-cleanup-and-recovery'),
            'actions' => static function () {
                $filter = isset($_GET['activity_filter']) ? sanitize_key(wp_unslash($_GET['activity_filter'])) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter, changes no state
                if (!in_array($filter, array('all', 'logs', 'reports'), true)) {
                    $filter = 'all';
                }
                $base = remove_query_arg('activity_filter');
                $filters = array(
                    'all'     => __('All', 'arn-smart-cleanup-and-recovery'),
                    'logs'    => __('Logs', 'arn-smart-cleanup-and-recovery'),
                    'reports' => __('Reports', 'arn-smart-cleanup-and-recovery'),
                );
                ?>
                <?php foreach ($filters as $key => $filter_label) : ?>
                    <a class="arnsmtclarc-btn arnsmtclarc-btn-sm <?php echo $filter === $key ? 'is-primary' : 'is-outline'; ?>" href="<?php echo esc_url($key === 'all' ? $base : add_query_arg('activity_filter', $key, $base)); ?>"><?php echo esc_html($filter_label); ?></a>
                <?php endforeach; ?>
                <button class="arnsmtclarc-btn is-primary arnsmtclarc-btn-sm" type="button" data-arnsmtclarc-command="generate_report" data-arnsmtclarc-form="#arnsmtclarc-report-form"><?php esc_html_e('Generate Report', 'arn-smart-cleanup-and-recovery'); ?></button>
                <?php
            },
            'render' => static function () use ($logs, $reports) {
                $filter = isset($_GET['activity_filter']) ? sanitize_key(wp_unslash($_GET['activity_filter'])) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only list filter, changes no state
                if (!in_array($filter, array('all', 'logs', 'reports'), true)) {
                    $filter = 'all';
                }
                ?>
                <h2><?php esc_html_e('Activity', 'arn-smart-cleanup-and-recovery'); ?></h2>

                <form id="arnsmtclarc-report-form">
                    <div class="arnsmtclarc-field-row">
                        <label for="arnsmtclarc-report-type"><?php esc_html_e('Report type', 'arn-smart-cleanup-and-recovery'); ?></label>
                        <select id="arnsmtclarc-report-type" name="report_type">
                            <option value="scan_report_json"><?php esc_html_e('Scan report (JSON)', 'arn-smart-cleanup-and-recovery'); ?></option>
                            <option value="cleanup_report_json"><?php esc_html_e('Cleanup report (JSON)', 'arn-smart-cleanup-and-recovery'); ?></option>
                            <option value="client_summary_json"><?php esc_html_e('Client summary (JSON)', 'arn-smart-cleanup-and-recovery'); ?></option>
                        </select>
                    </div>
                </form>

                <?php if ($filter !== 'reports') : ?>
                    <div class="arnsmtclarc-record-panel arnsmtclarc-mt-16">
                        <div class="arnsmtclarc-record-head arnsmtclarc-icon-heading">
                            <div class="arnsmtclarc-icon-box is-28"><?php arnsmtclarc_icon('logs'); ?></div>
                            <strong><?php esc_html_e('Logs', 'arn-smart-cleanup-and-recovery'); ?></strong>
                        </div>
                        <?php if (empty($logs)) : ?>
                            <div class="arnsmtclarc-empty-state">
                                <strong><?php esc_html_e('No logs yet.', 'arn-smart-cleanup-and-recovery'); ?></strong>
                                <span><?php esc_html_e('Runtime events will appear here as Cleanup and Recovery runs.', 'arn-smart-cleanup-and-recovery'); ?></span>
                            </div>
                        <?php else : ?>
                            <?php
                            $log_tones = array('error' => 'error', 'warning' => 'warning', 'info' => 'info', 'debug' => 'muted');
                            ?>
                            <div class="arnsmtclarc-grid arnsmtclarc-grid-3">
                                <?php foreach ($logs as $log) : ?>
                                    <?php arnsmtclarc_render_accent_row('logs', $log_tones[strtolower($log['level'])] ?? 'info', strtoupper($log['level']) . ' · ' . $log['source'], $log['message'] . ' · ' . $log['created_at']); ?>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if ($filter !== 'logs') : ?>
                    <div class="arnsmtclarc-record-panel arnsmtclarc-mt-16">
                        <div class="arnsmtclarc-record-head arnsmtclarc-icon-heading">
                            <div class="arnsmtclarc-icon-box is-28"><?php arnsmtclarc_icon('reports'); ?></div>
                            <strong><?php esc_html_e('Reports', 'arn-smart-cleanup-and-recovery'); ?></strong>
                        </div>
                        <?php if (empty($reports)) : ?>
                            <div class="arnsmtclarc-empty-state">
                                <strong><?php esc_html_e('No reports yet.', 'arn-smart-cleanup-and-recovery'); ?></strong>
                                <span><?php esc_html_e('Generate one above.', 'arn-smart-cleanup-and-recovery'); ?></span>
                            </div>
                        <?php else : ?>
                            <ul class="arnsmtclarc-detail-list arnsmtclarc-grid arnsmtclarc-grid-3">
                                <?php foreach ($reports as $report) : ?>
                                    <li class="arnsmtclarc-border-left-info arnsmtclarc-pl-12">
                                        <div>
                                            <strong><?php echo esc_html($report['report_id']); ?></strong>
                                            <span><?php echo esc_html($report['report_type']); ?></span>
                                            <small><?php echo esc_html($report['created_at']); ?></small>
                                        </div>
                                        <?php if (!empty($report['file_url'])) : ?>
                                            <a class="arnsmtclarc-btn is-outline arnsmtclarc-btn-sm" href="<?php echo esc_url($report['file_url']); ?>" target="_blank" rel="noopener"><?php esc_html_e('Open', 'arn-smart-cleanup-and-recovery'); ?></a>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
                <?php
            },
        ),
        'snapshots' => array(
            'label'  => __('Snapshots', 'arn-smart-cleanup-and-recovery'),
            'render' => static function () use ($snapshots) {
                ?>
                <h2><?php esc_html_e('Snapshots', 'arn-smart-cleanup-and-recovery'); ?></h2>
                <div class="arnsmtclarc-alert arnsmtclarc-alert-info">
                    <span>
                        <?php esc_html_e('Read-only overview.', 'arn-smart-cleanup-and-recovery'); ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=arn-smart-cleanup-and-recovery-backup-restore&tab=snapshots-rollback')); ?>"><?php esc_html_e('Restore a snapshot from Backup & Restore.', 'arn-smart-cleanup-and-recovery'); ?></a>
                    </span>
                </div>
                <?php if (empty($snapshots)) : ?>
                    <div class="arnsmtclarc-empty-state">
                        <strong><?php esc_html_e('No snapshots yet.', 'arn-smart-cleanup-and-recovery'); ?></strong>
                    </div>
                <?php else : ?>
                    <div class="arnsmtclarc-grid arnsmtclarc-grid-3">
                        <?php foreach ($snapshots as $snap) : ?>
                            <?php arnsmtclarc_render_accent_row('snapshot', $snap['status'] === 'snapshot_expired' ? 'muted' : 'success', $snap['snapshot_id'], $snap['status'] . ' · ' . $snap['record_count'] . ' ' . __('records', 'arn-smart-cleanup-and-recovery') . ' · ' . $snap['created_at']); ?>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php
            },
        ),
        'diagnostics' => array(
            'label'  => __('Diagnostics', 'arn-smart-cleanup-and-recovery'),
            'actions' => static function () {
                // target='system_health' - one of several targets handled by the shared refresh command.
                ?>
                <button class="arnsmtclarc-btn is-outline arnsmtclarc-btn-sm" type="button" data-arnsmtclarc-command="refresh" data-arnsmtclarc-params="<?php echo esc_attr(wp_json_encode(array('target' => 'system_health'))); ?>" data-arnsmtclarc-result-target="#arnsmtclarc-health-result"><?php esc_html_e('Refresh Runtime Health', 'arn-smart-cleanup-and-recovery'); ?></button>
                <?php
            },
            'render' => static function () use ($health, $cleanup_stats) {
                ?>
                <h2><?php esc_html_e('Diagnostics', 'arn-smart-cleanup-and-recovery'); ?></h2>
                <p data-arnsmtclarc-field="health_summary">
                    <?php echo esc_html(sprintf(
                        /* translators: 1: version, 2: PHP version, 3: WP version, 4: missing table count */
                        __('Version %1$s · PHP %2$s · WP %3$s · missing tables %4$d', 'arn-smart-cleanup-and-recovery'),
                        $health['version'],
                        $health['php_version'],
                        $health['wp_version'],
                        (int) $health['missing_tables']
                    )); ?>
                </p>
                <?php
                $diagnostic_checks = array(
                    'schema' => array('label' => __('Schema', 'arn-smart-cleanup-and-recovery'), 'ok' => $health['schema_ok'], 'ok_text' => __('OK', 'arn-smart-cleanup-and-recovery'), 'bad_text' => __('Needs repair', 'arn-smart-cleanup-and-recovery'), 'icon' => 'maintenance'),
                    'state' => array('label' => __('State shape', 'arn-smart-cleanup-and-recovery'), 'ok' => $health['state_ok'], 'ok_text' => __('OK', 'arn-smart-cleanup-and-recovery'), 'bad_text' => __('Needs rebuild', 'arn-smart-cleanup-and-recovery'), 'icon' => 'maintenance'),
                    'asset_guard' => array('label' => __('Asset guard', 'arn-smart-cleanup-and-recovery'), 'ok' => $health['asset_guard'], 'ok_text' => __('Active', 'arn-smart-cleanup-and-recovery'), 'bad_text' => __('Inactive', 'arn-smart-cleanup-and-recovery'), 'icon' => 'safe-mode'),
                    'module_isolation' => array('label' => __('Module isolation', 'arn-smart-cleanup-and-recovery'), 'ok' => $health['module_isolation'], 'ok_text' => __('Active', 'arn-smart-cleanup-and-recovery'), 'bad_text' => __('Inactive', 'arn-smart-cleanup-and-recovery'), 'icon' => 'safe-mode'),
                    'cleanup_guard' => array('label' => __('Cleanup guard', 'arn-smart-cleanup-and-recovery'), 'ok' => $health['cleanup_guard'], 'ok_text' => __('Active', 'arn-smart-cleanup-and-recovery'), 'bad_text' => __('Inactive', 'arn-smart-cleanup-and-recovery'), 'icon' => 'safe-mode'),
                );
                ?>
                <div class="arnsmtclarc-grid arnsmtclarc-grid-5">
                    <?php foreach ($diagnostic_checks as $check) :
                        $tone = $check['ok'] ? 'success' : 'error';
                        ?>
                        <div class="arnsmtclarc-module-card arnsmtclarc-gap-8 arnsmtclarc-justify-center arnsmtclarc-border-top-<?php echo esc_attr($tone); ?>">
                            <div class="arnsmtclarc-icon-box is-32 is-<?php echo esc_attr($tone); ?>"><?php arnsmtclarc_icon($check['icon']); ?></div>
                            <div>
                                <strong class="arnsmtclarc-block arnsmtclarc-fs-12"><?php echo esc_html($check['label']); ?></strong>
                                <span class="arnsmtclarc-badge arnsmtclarc-badge-<?php echo esc_attr($tone); ?> arnsmtclarc-mt-4"><?php echo esc_html($check['ok'] ? $check['ok_text'] : $check['bad_text']); ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <pre id="arnsmtclarc-health-result" class="arnsmtclarc-profile-preview" hidden></pre>

                <div class="arnsmtclarc-record-panel arnsmtclarc-mt-20">
                    <div class="arnsmtclarc-record-head arnsmtclarc-icon-heading">
                        <div class="arnsmtclarc-icon-box is-28"><?php arnsmtclarc_icon('maintenance'); ?></div>
                        <strong><?php esc_html_e('Runtime Cleanup', 'arn-smart-cleanup-and-recovery'); ?></strong>
                    </div>
                    <p class="arnsmtclarc-hint"><?php esc_html_e('Clears operational Cleanup and Recovery data. Never touches your site content.', 'arn-smart-cleanup-and-recovery'); ?></p>
                    <div class="arnsmtclarc-grid arnsmtclarc-grid-4">
                        <?php arnsmtclarc_render_icon_stat_card('logs', 'info', $cleanup_stats['logs'], __('Logs', 'arn-smart-cleanup-and-recovery')); ?>
                        <?php arnsmtclarc_render_icon_stat_card('reports', 'info', $cleanup_stats['reports'], __('Reports', 'arn-smart-cleanup-and-recovery')); ?>
                        <?php arnsmtclarc_render_icon_stat_card('snapshot', 'info', $cleanup_stats['snapshots'], __('Snapshots', 'arn-smart-cleanup-and-recovery')); ?>
                        <?php arnsmtclarc_render_icon_stat_card('backup', 'info', $cleanup_stats['backups'], __('Backups', 'arn-smart-cleanup-and-recovery')); ?>
                    </div>
                    <div class="arnsmtclarc-inline-actions">
                        <button class="arnsmtclarc-btn is-outline arnsmtclarc-btn-sm" type="button" data-arnsmtclarc-command="system_cleanup" data-arnsmtclarc-params="<?php echo esc_attr(wp_json_encode(array('cleanup_target' => 'expired_locks'))); ?>"><?php esc_html_e('Clear Expired Locks', 'arn-smart-cleanup-and-recovery'); ?></button>
                        <button class="arnsmtclarc-btn is-outline arnsmtclarc-btn-sm" type="button" data-arnsmtclarc-command="system_cleanup" data-arnsmtclarc-params="<?php echo esc_attr(wp_json_encode(array('cleanup_target' => 'runtime'))); ?>"><?php esc_html_e('Clear Runtime Cache', 'arn-smart-cleanup-and-recovery'); ?></button>
                        <button class="arnsmtclarc-btn is-danger-soft arnsmtclarc-btn-sm" type="button" data-arnsmtclarc-command="system_cleanup" data-arnsmtclarc-params="<?php echo esc_attr(wp_json_encode(array('cleanup_target' => 'logs', 'confirm_cleanup' => '1'))); ?>" data-arnsmtclarc-confirm="<?php esc_attr_e('Delete all stored logs? This cannot be undone.', 'arn-smart-cleanup-and-recovery'); ?>"><?php esc_html_e('Clear Logs', 'arn-smart-cleanup-and-recovery'); ?></button>
                        <button class="arnsmtclarc-btn is-danger-soft arnsmtclarc-btn-sm" type="button" data-arnsmtclarc-command="system_cleanup" data-arnsmtclarc-params="<?php echo esc_attr(wp_json_encode(array('cleanup_target' => 'reports', 'confirm_cleanup' => '1'))); ?>" data-arnsmtclarc-confirm="<?php esc_attr_e('Delete all report files and records? This cannot be undone.', 'arn-smart-cleanup-and-recovery'); ?>"><?php esc_html_e('Clear Reports', 'arn-smart-cleanup-and-recovery'); ?></button>
                        <button class="arnsmtclarc-btn is-danger-soft arnsmtclarc-btn-sm" type="button" data-arnsmtclarc-command="system_cleanup" data-arnsmtclarc-params="<?php echo esc_attr(wp_json_encode(array('cleanup_target' => 'flow_all', 'confirm_cleanup' => '1'))); ?>" data-arnsmtclarc-confirm="<?php esc_attr_e('Reset every scope\'s pipeline state (scan/preview/verify/cleanup/audit)? Site content is never touched.', 'arn-smart-cleanup-and-recovery'); ?>"><?php esc_html_e('Reset All Flow States', 'arn-smart-cleanup-and-recovery'); ?></button>
                    </div>
                </div>
                <?php
            },
        ),
        'hardening' => array(
            'label'  => __('Hardening', 'arn-smart-cleanup-and-recovery'),
            'render' => static function () use ($hardening) {
                ?>
                <h2><?php esc_html_e('Hardening', 'arn-smart-cleanup-and-recovery'); ?></h2>
                <p>
                    <?php echo esc_html(sprintf(
                        /* translators: 1: passed count, 2: failed count, 3: warning count */
                        __('Passed %1$d · Failed %2$d · Warnings %3$d', 'arn-smart-cleanup-and-recovery'),
                        (int) $hardening['summary']['passed'],
                        (int) $hardening['summary']['failed'],
                        (int) $hardening['summary']['warning']
                    )); ?>
                </p>
                <button class="arnsmtclarc-btn is-outline" type="button" data-arnsmtclarc-command="run_hardening_audit"><?php esc_html_e('Run Hardening Audit', 'arn-smart-cleanup-and-recovery'); ?></button>
                <div class="arnsmtclarc-grid arnsmtclarc-grid-3 arnsmtclarc-mt-14">
                    <?php foreach ($hardening['checks'] as $key => $check) :
                        $tone = $check['status'] === 'passed' ? 'success' : ($check['status'] === 'warning' ? 'warning' : 'error');
                        ?>
                        <div class="arnsmtclarc-module-card is-row arnsmtclarc-border-left-<?php echo esc_attr($tone); ?>">
                            <div class="arnsmtclarc-icon-box is-32 is-<?php echo esc_attr($tone); ?>"><?php arnsmtclarc_icon('hardening'); ?></div>
                            <div class="arnsmtclarc-flex-fill">
                                <strong class="arnsmtclarc-block arnsmtclarc-fs-13"><?php echo esc_html(str_replace('_', ' ', ucfirst($key))); ?></strong>
                                <span class="arnsmtclarc-block arnsmtclarc-mt-2 arnsmtclarc-fs-12 arnsmtclarc-text-secondary"><?php echo esc_html($check['message']); ?></span>
                                <span class="arnsmtclarc-badge arnsmtclarc-badge-<?php echo esc_attr($tone); ?> arnsmtclarc-mt-6"><?php echo esc_html(ucfirst($check['status'])); ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php
            },
        ),
    ),
));
