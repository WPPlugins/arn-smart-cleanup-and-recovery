<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- page templates are included inside Admin_Router::render_callback(), so these variables are function-scoped, not globals
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Each tab is its own real <form> with its own Save button - module-shell's
 * tab system only ever renders the ACTIVE tab's callback (a server-side
 * ?tab= branch, not client-side hidden panels), so there is never more
 * than one settings form in the DOM at a time. Keep this page on the same
 * standard 'tabs' mechanism as Tools/Backup & Restore - a
 * single-scrolling-page-with-anchor-nav variant was tried and reverted
 * because it looked inconsistent with the rest of the plugin.
 *
 * Config export/import (Config_Portability) lives here rather than on
 * Tools - Export uses the existing admin_post download endpoint. Import
 * uses a small dedicated assets/js/admin-import.js for the FormData/
 * multipart upload (the shared admin.js command dispatcher only posts
 * JSON, so this one exception gets its own tiny script rather than
 * teaching the shared one a FormData branch for a single button).
 */
$settings = ARNSMTCLARC_Settings_Manager::get_settings();

arnsmtclarc_render_module_shell(array(
    'title'       => __('Settings', 'arn-smart-cleanup-and-recovery'),
    'description' => __('Safety, automation, backup, notification and advanced configuration for the whole plugin.', 'arn-smart-cleanup-and-recovery'),
    'icon'        => 'settings',
    'scope'       => null,
    'center_title' => __('Settings & Stabilization', 'arn-smart-cleanup-and-recovery'),
    'center_desc'  => __('General behavior, safety policy, automation, performance, notifications, registry protection and configuration portability.', 'arn-smart-cleanup-and-recovery'),
    'actions'     => array(),
    'tabs'        => array(
        'general' => array(
            'label'  => __('General', 'arn-smart-cleanup-and-recovery'),
            'render' => static function () use ($settings) {
                ?>
                <h2 class="arnsmtclarc-icon-heading"><span class="arnsmtclarc-icon-box is-30 is-inline"><?php arnsmtclarc_icon('settings'); ?></span><?php esc_html_e('General', 'arn-smart-cleanup-and-recovery'); ?></h2>
                <form id="arnsmtclarc-settings-general-form">
                    <div class="arnsmtclarc-grid arnsmtclarc-grid-2">
                        <div class="arnsmtclarc-field-row is-wide">
                            <label for="arnsmtclarc-batch-size"><?php esc_html_e('Batch size', 'arn-smart-cleanup-and-recovery'); ?></label>
                            <input type="number" id="arnsmtclarc-batch-size" name="batch_size" min="10" max="250" value="<?php echo esc_attr($settings['batch_size'] ? $settings['batch_size'] : ''); ?>" placeholder="<?php esc_attr_e('Automatic', 'arn-smart-cleanup-and-recovery'); ?>">
                            <p class="arnsmtclarc-hint">
                                <?php
                                echo esc_html(sprintf(
                                    /* translators: %d: number of items the server profile handles per batch */
                                    __('Leave empty for Automatic: the server profile sets it (now %d per batch).', 'arn-smart-cleanup-and-recovery'),
                                    ARNSMTCLARC_Batch_Profile_Manager::automatic()['batch_size']
                                ));
                                ?>
                            </p>
                        </div>
                    </div>
                </form>
                <button class="arnsmtclarc-btn is-primary" type="button" data-arnsmtclarc-command="save_settings" data-arnsmtclarc-form="#arnsmtclarc-settings-general-form"><?php esc_html_e('Save General Settings', 'arn-smart-cleanup-and-recovery'); ?></button>
                <?php
            },
        ),
        'automation' => array(
            'label'  => __('Automation', 'arn-smart-cleanup-and-recovery'),
            // Status cards read wp_next_scheduled() (real cron state) and
            // History_Repository::by_event('auto_mode_run') (written by
            // Auto_Mode_Manager::notify() on every run) - no new top-level
            // menu page, this stays a section within the existing tab.
            'render' => static function () use ($settings) {
                $next_run_ts = wp_next_scheduled(ARNSMTCLARC_Auto_Mode_Manager::HOOK);
                $recent_runs = ARNSMTCLARC_History_Repository::by_event('auto_mode_run', 5);
                $last_run = !empty($recent_runs[0]) ? $recent_runs[0] : array();
                $last_payload = isset($last_run['payload']) && is_array($last_run['payload']) ? $last_run['payload'] : array();
                ?>
                <h2 class="arnsmtclarc-icon-heading"><span class="arnsmtclarc-icon-box is-30 is-inline"><?php arnsmtclarc_icon('automation'); ?></span><?php esc_html_e('Automation', 'arn-smart-cleanup-and-recovery'); ?></h2>

                <div class="arnsmtclarc-grid arnsmtclarc-grid-4">
                    <?php arnsmtclarc_render_icon_stat_card('automation', $settings['auto_mode'] !== 'disabled' ? 'success' : 'muted', $settings['auto_mode'] !== 'disabled' ? __('Active', 'arn-smart-cleanup-and-recovery') : __('Disabled', 'arn-smart-cleanup-and-recovery'), __('Status', 'arn-smart-cleanup-and-recovery'), ucwords(str_replace('_', ' ', $settings['auto_mode']))); ?>
                    <?php arnsmtclarc_render_icon_stat_card('last-scan', 'info', $next_run_ts ? date_i18n('Y-m-d H:i', $next_run_ts) : '—', __('Next run', 'arn-smart-cleanup-and-recovery'), ucfirst($settings['auto_mode_frequency'])); ?>
                    <?php arnsmtclarc_render_icon_stat_card('last-scan', 'info', !empty($last_run['created_at']) ? $last_run['created_at'] : __('Never', 'arn-smart-cleanup-and-recovery'), __('Last run', 'arn-smart-cleanup-and-recovery'), !empty($last_payload['mode']) ? ucwords(str_replace('_', ' ', $last_payload['mode'])) : null); ?>
                    <?php arnsmtclarc_render_icon_stat_card('universal-cleanup', 'success', (int) ($last_payload['total_cleaned'] ?? 0), __('Last run cleaned', 'arn-smart-cleanup-and-recovery'), sprintf(/* translators: %d: safe item count */ __('%d safe item(s) seen', 'arn-smart-cleanup-and-recovery'), (int) ($last_payload['total_safe'] ?? 0))); ?>
                </div>

                <?php if (!empty($last_payload['scopes']) && is_array($last_payload['scopes'])) : ?>
                    <div class="arnsmtclarc-record-panel">
                        <div class="arnsmtclarc-record-head arnsmtclarc-icon-heading">
                            <div class="arnsmtclarc-icon-box is-28"><?php arnsmtclarc_icon('automation'); ?></div>
                            <strong><?php esc_html_e('Last run — per scope', 'arn-smart-cleanup-and-recovery'); ?></strong>
                        </div>
                        <div class="arnsmtclarc-grid arnsmtclarc-grid-3">
                            <?php foreach ($last_payload['scopes'] as $scope_key => $scope_result) :
                                $stage = sanitize_key($scope_result['stage'] ?? 'idle');
                                $badge = $stage === 'cleaned' || $stage === 'audited' ? 'success' : ($stage === 'idle' ? 'muted' : 'info');
                                $scope_sub = sprintf(/* translators: 1: item count, 2: safe count, 3: cleaned count */ __('%1$d found, %2$d safe, %3$d cleaned', 'arn-smart-cleanup-and-recovery'), (int) ($scope_result['item_count'] ?? 0), (int) ($scope_result['safe_item_count'] ?? 0), (int) ($scope_result['cleaned_count'] ?? 0));
                                if (!empty($scope_result['skipped_reason'])) {
                                    $scope_sub .= ' · ' . $scope_result['skipped_reason'];
                                }
                                ?>
                                <?php arnsmtclarc_render_accent_row('universal-cleanup', $badge, ARNSMTCLARC_Scope_Registry::label($scope_key), $scope_sub, ucfirst($stage)); ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if (count($recent_runs) > 1) : ?>
                    <div class="arnsmtclarc-record-panel">
                        <div class="arnsmtclarc-record-head arnsmtclarc-icon-heading">
                            <div class="arnsmtclarc-icon-box is-28"><?php arnsmtclarc_icon('logs'); ?></div>
                            <strong><?php esc_html_e('Recent runs', 'arn-smart-cleanup-and-recovery'); ?></strong>
                        </div>
                        <div class="arnsmtclarc-grid arnsmtclarc-grid-2">
                            <?php foreach (array_slice($recent_runs, 1) as $run) :
                                $run_payload = isset($run['payload']) && is_array($run['payload']) ? $run['payload'] : array();
                                ?>
                                <?php arnsmtclarc_render_accent_row('logs', 'muted', ucwords(str_replace('_', ' ', $run_payload['mode'] ?? '')), sprintf(/* translators: 1: cleaned count, 2: safe count */ __('%1$d cleaned, %2$d safe items seen', 'arn-smart-cleanup-and-recovery'), (int) ($run_payload['total_cleaned'] ?? 0), (int) ($run_payload['total_safe'] ?? 0)) . ' · ' . $run['created_at']); ?>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>

                <h3><?php esc_html_e('Configuration', 'arn-smart-cleanup-and-recovery'); ?></h3>
                <form id="arnsmtclarc-settings-automation-form">
                    <div class="arnsmtclarc-grid arnsmtclarc-grid-2">
                        <div class="arnsmtclarc-field-row is-wide">
                            <label for="arnsmtclarc-auto-mode"><?php esc_html_e('Auto mode', 'arn-smart-cleanup-and-recovery'); ?></label>
                            <select id="arnsmtclarc-auto-mode" name="auto_mode">
                                <?php
                                $auto_modes = array(
                                    'disabled' => __('Disabled', 'arn-smart-cleanup-and-recovery'),
                                    'suggest_only' => __('Suggest only', 'arn-smart-cleanup-and-recovery'),
                                    'approval_required' => __('Approval required', 'arn-smart-cleanup-and-recovery'),
                                    'safe_auto' => __('Safe auto', 'arn-smart-cleanup-and-recovery'),
                                    'scheduled_safe_auto' => __('Scheduled safe auto', 'arn-smart-cleanup-and-recovery'),
                                );
                                foreach ($auto_modes as $value => $label) :
                                    ?>
                                    <option value="<?php echo esc_attr($value); ?>" <?php selected($settings['auto_mode'], $value); ?>><?php echo esc_html($label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="arnsmtclarc-field-row is-wide">
                            <label for="arnsmtclarc-auto-mode-freq"><?php esc_html_e('Auto mode frequency', 'arn-smart-cleanup-and-recovery'); ?></label>
                            <select id="arnsmtclarc-auto-mode-freq" name="auto_mode_frequency">
                                <?php foreach (array('daily', 'weekly', 'monthly') as $freq) : ?>
                                    <option value="<?php echo esc_attr($freq); ?>" <?php selected($settings['auto_mode_frequency'], $freq); ?>><?php echo esc_html(ucfirst($freq)); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </form>
                <button class="arnsmtclarc-btn is-primary" type="button" data-arnsmtclarc-command="save_settings" data-arnsmtclarc-form="#arnsmtclarc-settings-automation-form"><?php esc_html_e('Save Automation Settings', 'arn-smart-cleanup-and-recovery'); ?></button>
                <?php
            },
        ),
        'backup' => array(
            'label'  => __('Backup', 'arn-smart-cleanup-and-recovery'),
            'render' => static function () use ($settings) {
                ?>
                <h2 class="arnsmtclarc-icon-heading"><span class="arnsmtclarc-icon-box is-30 is-inline"><?php arnsmtclarc_icon('backup'); ?></span><?php esc_html_e('Backup', 'arn-smart-cleanup-and-recovery'); ?></h2>
                <div class="arnsmtclarc-alert arnsmtclarc-alert-info">
                    <span><?php esc_html_e('Backup schedule, type and retention live on the Backup & Restore page (Storage & Retention tab). This tab sets where backups are stored and the backup mirror copy.', 'arn-smart-cleanup-and-recovery'); ?></span>
                </div>
                <form id="arnsmtclarc-settings-backup-form">
                    <div class="arnsmtclarc-grid arnsmtclarc-grid-2">
                        <div class="arnsmtclarc-field-row is-wide">
                            <label for="arnsmtclarc-storage-path"><?php esc_html_e('Backup folder (outside the WordPress root; leave empty to keep backups in the uploads folder)', 'arn-smart-cleanup-and-recovery'); ?></label>
                            <input type="text" id="arnsmtclarc-storage-path" name="backup_storage_path" value="<?php echo esc_attr($settings['backup_storage_path']); ?>" placeholder="/home/user/arnsmtclarc-private">
                            <p class="arnsmtclarc-hint"><?php esc_html_e('New backups are written here. Backups made earlier stay where they are until they are deleted.', 'arn-smart-cleanup-and-recovery'); ?></p>
                        </div>
                    </div>
                    <label class="arnsmtclarc-toggle-row">
                        <input type="checkbox" name="external_backup_enabled" <?php checked(!empty($settings['external_backup_enabled'])); ?>>
                        <span><?php esc_html_e('Copy each finished backup to a mirror folder on this server', 'arn-smart-cleanup-and-recovery'); ?></span>
                    </label>
                    <div class="arnsmtclarc-grid arnsmtclarc-grid-2">
                        <div class="arnsmtclarc-field-row is-wide">
                            <label for="arnsmtclarc-mirror-path"><?php esc_html_e('Local mirror path (outside the WordPress root)', 'arn-smart-cleanup-and-recovery'); ?></label>
                            <input type="text" id="arnsmtclarc-mirror-path" name="external_backup_local_path" value="<?php echo esc_attr($settings['external_backup_local_path']); ?>" placeholder="/home/user/arnsmtclarc-backups">
                        </div>
                    </div>
                </form>
                <button class="arnsmtclarc-btn is-primary" type="button" data-arnsmtclarc-command="save_backup_policy" data-arnsmtclarc-form="#arnsmtclarc-settings-backup-form"><?php esc_html_e('Save Backup Delivery Settings', 'arn-smart-cleanup-and-recovery'); ?></button>
                <?php
            },
        ),
        'notification' => array(
            'label'  => __('Notification', 'arn-smart-cleanup-and-recovery'),
            'render' => static function () use ($settings) {
                ?>
                <h2 class="arnsmtclarc-icon-heading"><span class="arnsmtclarc-icon-box is-30 is-inline"><?php arnsmtclarc_icon('notifications'); ?></span><?php esc_html_e('Notification', 'arn-smart-cleanup-and-recovery'); ?></h2>
                <form id="arnsmtclarc-settings-notification-form">
                    <div class="arnsmtclarc-grid arnsmtclarc-grid-3">
                        <div>
                            <label class="arnsmtclarc-toggle-row">
                                <input type="checkbox" name="notify_email_enabled" <?php checked(!empty($settings['notify_email_enabled'])); ?>>
                                <span><?php esc_html_e('Email alerts', 'arn-smart-cleanup-and-recovery'); ?></span>
                            </label>
                            <div class="arnsmtclarc-field-row is-wide">
                                <label for="arnsmtclarc-notify-email"><?php esc_html_e('Notification email', 'arn-smart-cleanup-and-recovery'); ?></label>
                                <input type="email" id="arnsmtclarc-notify-email" name="notify_email_to" value="<?php echo esc_attr($settings['notify_email_to']); ?>">
                            </div>
                        </div>
                        <div>
                            <label class="arnsmtclarc-toggle-row">
                                <input type="checkbox" name="notify_webhook_enabled" <?php checked(!empty($settings['notify_webhook_enabled'])); ?>>
                                <span><?php esc_html_e('Webhook alerts', 'arn-smart-cleanup-and-recovery'); ?></span>
                            </label>
                            <div class="arnsmtclarc-field-row is-wide">
                                <label for="arnsmtclarc-notify-webhook"><?php esc_html_e('Webhook URL', 'arn-smart-cleanup-and-recovery'); ?></label>
                                <input type="url" id="arnsmtclarc-notify-webhook" name="notify_webhook_url" value="" autocomplete="off" placeholder="<?php echo esc_attr(ARNSMTCLARC_Credential_Vault::has('notify_webhook_url') ? __('Saved. Leave blank to keep.', 'arn-smart-cleanup-and-recovery') : ''); ?>">
                            </div>
                            <?php if (ARNSMTCLARC_Credential_Vault::has('notify_webhook_url')) : ?>
                                <label class="arnsmtclarc-toggle-row">
                                    <input type="checkbox" name="remove_notify_webhook_url">
                                    <span><?php esc_html_e('Remove the saved webhook URL', 'arn-smart-cleanup-and-recovery'); ?></span>
                                </label>
                            <?php endif; ?>
                        </div>
                        <div>
                            <label class="arnsmtclarc-toggle-row">
                                <input type="checkbox" name="notify_slack_enabled" <?php checked(!empty($settings['notify_slack_enabled'])); ?>>
                                <span><?php esc_html_e('Slack alerts', 'arn-smart-cleanup-and-recovery'); ?></span>
                            </label>
                            <div class="arnsmtclarc-field-row is-wide">
                                <label for="arnsmtclarc-notify-slack"><?php esc_html_e('Slack webhook URL', 'arn-smart-cleanup-and-recovery'); ?></label>
                                <input type="url" id="arnsmtclarc-notify-slack" name="notify_slack_webhook" value="" autocomplete="off" placeholder="<?php echo esc_attr(ARNSMTCLARC_Credential_Vault::has('notify_slack_webhook') ? __('Saved. Leave blank to keep.', 'arn-smart-cleanup-and-recovery') : ''); ?>">
                            </div>
                            <?php if (ARNSMTCLARC_Credential_Vault::has('notify_slack_webhook')) : ?>
                                <label class="arnsmtclarc-toggle-row">
                                    <input type="checkbox" name="remove_notify_slack_webhook">
                                    <span><?php esc_html_e('Remove the saved Slack webhook URL', 'arn-smart-cleanup-and-recovery'); ?></span>
                                </label>
                            <?php endif; ?>
                        </div>
                        <div>
                            <label class="arnsmtclarc-toggle-row">
                                <input type="checkbox" name="notify_discord_enabled" <?php checked(!empty($settings['notify_discord_enabled'])); ?>>
                                <span><?php esc_html_e('Discord alerts', 'arn-smart-cleanup-and-recovery'); ?></span>
                            </label>
                            <div class="arnsmtclarc-field-row is-wide">
                                <label for="arnsmtclarc-notify-discord"><?php esc_html_e('Discord webhook URL', 'arn-smart-cleanup-and-recovery'); ?></label>
                                <input type="url" id="arnsmtclarc-notify-discord" name="notify_discord_webhook" value="" autocomplete="off" placeholder="<?php echo esc_attr(ARNSMTCLARC_Credential_Vault::has('notify_discord_webhook') ? __('Saved. Leave blank to keep.', 'arn-smart-cleanup-and-recovery') : ''); ?>">
                            </div>
                            <?php if (ARNSMTCLARC_Credential_Vault::has('notify_discord_webhook')) : ?>
                                <label class="arnsmtclarc-toggle-row">
                                    <input type="checkbox" name="remove_notify_discord_webhook">
                                    <span><?php esc_html_e('Remove the saved Discord webhook URL', 'arn-smart-cleanup-and-recovery'); ?></span>
                                </label>
                            <?php endif; ?>
                        </div>
                        <div>
                            <label class="arnsmtclarc-toggle-row">
                                <input type="checkbox" name="notify_telegram_enabled" <?php checked(!empty($settings['notify_telegram_enabled'])); ?>>
                                <span><?php esc_html_e('Telegram alerts', 'arn-smart-cleanup-and-recovery'); ?></span>
                            </label>
                            <div class="arnsmtclarc-field-row is-wide">
                                <label for="arnsmtclarc-notify-telegram-token"><?php esc_html_e('Telegram bot token', 'arn-smart-cleanup-and-recovery'); ?></label>
                                <input type="password" id="arnsmtclarc-notify-telegram-token" name="notify_telegram_bot_token" value="" autocomplete="new-password" placeholder="<?php echo esc_attr(ARNSMTCLARC_Credential_Vault::has('notify_telegram_bot_token') ? __('Saved. Leave blank to keep.', 'arn-smart-cleanup-and-recovery') : ''); ?>">
                            </div>
                            <?php if (ARNSMTCLARC_Credential_Vault::has('notify_telegram_bot_token')) : ?>
                                <label class="arnsmtclarc-toggle-row">
                                    <input type="checkbox" name="remove_notify_telegram_bot_token">
                                    <span><?php esc_html_e('Remove the saved Telegram bot token', 'arn-smart-cleanup-and-recovery'); ?></span>
                                </label>
                            <?php endif; ?>
                            <div class="arnsmtclarc-field-row is-wide">
                                <label for="arnsmtclarc-notify-telegram-chat"><?php esc_html_e('Telegram chat ID', 'arn-smart-cleanup-and-recovery'); ?></label>
                                <input type="text" id="arnsmtclarc-notify-telegram-chat" name="notify_telegram_chat_id" value="<?php echo esc_attr($settings['notify_telegram_chat_id']); ?>">
                            </div>
                        </div>
                    </div>
                    <h3><?php esc_html_e('Events', 'arn-smart-cleanup-and-recovery'); ?></h3>
                    <div class="arnsmtclarc-grid arnsmtclarc-grid-4">
                        <label class="arnsmtclarc-toggle-row"><input type="checkbox" name="notify_event_failed_scan" <?php checked(!empty($settings['notify_event_failed_scan'])); ?>><span><?php esc_html_e('Failed scan/cleanup', 'arn-smart-cleanup-and-recovery'); ?></span></label>
                        <label class="arnsmtclarc-toggle-row"><input type="checkbox" name="notify_event_cleanup_completed" <?php checked(!empty($settings['notify_event_cleanup_completed'])); ?>><span><?php esc_html_e('Cleanup completed', 'arn-smart-cleanup-and-recovery'); ?></span></label>
                        <label class="arnsmtclarc-toggle-row"><input type="checkbox" name="notify_event_backup_restore" <?php checked(!empty($settings['notify_event_backup_restore'])); ?>><span><?php esc_html_e('Backup / restore events', 'arn-smart-cleanup-and-recovery'); ?></span></label>
                        <label class="arnsmtclarc-toggle-row"><input type="checkbox" name="notify_event_auto_mode" <?php checked(!empty($settings['notify_event_auto_mode'])); ?>><span><?php esc_html_e('Auto Mode runs', 'arn-smart-cleanup-and-recovery'); ?></span></label>
                    </div>
                </form>
                <div class="arnsmtclarc-inline-actions">
                    <button class="arnsmtclarc-btn is-primary" type="button" data-arnsmtclarc-command="save_settings" data-arnsmtclarc-form="#arnsmtclarc-settings-notification-form"><?php esc_html_e('Save Notification Settings', 'arn-smart-cleanup-and-recovery'); ?></button>
                    <button class="arnsmtclarc-btn is-outline" type="button" data-arnsmtclarc-command="test_notification" data-arnsmtclarc-params="<?php echo esc_attr(wp_json_encode(array('channel' => 'all'))); ?>" data-arnsmtclarc-result-target="#arnsmtclarc-notify-test-result"><?php esc_html_e('Send Test Alert', 'arn-smart-cleanup-and-recovery'); ?></button>
                </div>
                <pre id="arnsmtclarc-notify-test-result" class="arnsmtclarc-profile-preview" hidden></pre>
                <?php
            },
        ),
        'advanced' => array(
            'label'  => __('Advanced', 'arn-smart-cleanup-and-recovery'),
            'render' => static function () use ($settings) {
                ?>
                <h2 class="arnsmtclarc-icon-heading"><span class="arnsmtclarc-icon-box is-30 is-inline"><?php arnsmtclarc_icon('diagnostics'); ?></span><?php esc_html_e('Advanced', 'arn-smart-cleanup-and-recovery'); ?></h2>
                <form id="arnsmtclarc-settings-advanced-form">
                    <label class="arnsmtclarc-toggle-row">
                        <input type="checkbox" name="debug_mode" <?php checked(!empty($settings['debug_mode'])); ?>>
                        <span><?php esc_html_e('Debug mode (verbose logging)', 'arn-smart-cleanup-and-recovery'); ?></span>
                    </label>
                    <div class="arnsmtclarc-field-row">
                        <label for="arnsmtclarc-log-retention"><?php esc_html_e('Log retention (days)', 'arn-smart-cleanup-and-recovery'); ?></label>
                        <input type="number" id="arnsmtclarc-log-retention" name="log_retention_days" min="7" max="180" value="<?php echo esc_attr($settings['log_retention_days']); ?>">
                    </div>
                    <label class="arnsmtclarc-toggle-row">
                        <input type="checkbox" name="delete_data_on_uninstall" <?php checked(!empty($settings['delete_data_on_uninstall'])); ?>>
                        <span><?php esc_html_e('Delete all Cleanup and Recovery data when the plugin is deleted: settings, scan and cleanup history, backup records and snapshots in the database; the backup and report files in this site\'s uploads/arnsmtclarc folder; this site\'s Cleanup and Recovery folder inside the backup folder set in Settings > Backup (the folder you chose stays); and the plugin\'s log folders.', 'arn-smart-cleanup-and-recovery'); ?></span>
                    </label>
                </form>
                <button class="arnsmtclarc-btn is-primary" type="button" data-arnsmtclarc-command="save_settings" data-arnsmtclarc-form="#arnsmtclarc-settings-advanced-form"><?php esc_html_e('Save Advanced Settings', 'arn-smart-cleanup-and-recovery'); ?></button>

                <div class="arnsmtclarc-record-panel arnsmtclarc-mt-20">
                    <div class="arnsmtclarc-record-head arnsmtclarc-icon-heading">
                        <div class="arnsmtclarc-icon-box is-28"><?php arnsmtclarc_icon('restore'); ?></div>
                        <strong><?php esc_html_e('Configuration Portability', 'arn-smart-cleanup-and-recovery'); ?></strong>
                    </div>
                    <p class="arnsmtclarc-hint"><?php esc_html_e('Settings and the confirmed environment profile only - runtime data (logs, scan results, backups), notification webhook addresses, the Telegram bot token and the data deletion setting are never exported.', 'arn-smart-cleanup-and-recovery'); ?></p>
                    <div class="arnsmtclarc-inline-actions">
                        <a class="arnsmtclarc-btn is-outline" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=arnsmtclarc_export_config'), 'arnsmtclarc_export_config')); ?>"><?php esc_html_e('Download Config Export', 'arn-smart-cleanup-and-recovery'); ?></a>
                    </div>

                    <div class="arnsmtclarc-field-row arnsmtclarc-mt-16">
                        <label for="arnsmtclarc-import-file"><?php esc_html_e('Import a config export file (.json)', 'arn-smart-cleanup-and-recovery'); ?></label>
                        <input type="file" id="arnsmtclarc-import-file" accept=".json,application/json">
                    </div>
                    <div class="arnsmtclarc-inline-actions">
                        <button class="arnsmtclarc-btn is-outline" type="button" id="arnsmtclarc-import-preview-btn" data-idle-text="<?php esc_attr_e('Preview Import', 'arn-smart-cleanup-and-recovery'); ?>" data-busy-text="<?php esc_attr_e('Reading file…', 'arn-smart-cleanup-and-recovery'); ?>"><?php esc_html_e('Preview Import', 'arn-smart-cleanup-and-recovery'); ?></button>
                    </div>
                    <pre id="arnsmtclarc-import-preview-result" class="arnsmtclarc-profile-preview" hidden></pre>
                    <div id="arnsmtclarc-import-apply-row" class="arnsmtclarc-inline-actions" hidden>
                        <label class="arnsmtclarc-toggle-row arnsmtclarc-m-0">
                            <input type="checkbox" id="arnsmtclarc-import-confirm">
                            <span><?php esc_html_e('I understand this overwrites current settings and the confirmed environment profile.', 'arn-smart-cleanup-and-recovery'); ?></span>
                        </label>
                        <button class="arnsmtclarc-btn is-danger-soft" type="button" id="arnsmtclarc-import-apply-btn" data-idle-text="<?php esc_attr_e('Apply Import', 'arn-smart-cleanup-and-recovery'); ?>" data-busy-text="<?php esc_attr_e('Importing…', 'arn-smart-cleanup-and-recovery'); ?>"><?php esc_html_e('Apply Import', 'arn-smart-cleanup-and-recovery'); ?></button>
                    </div>
                </div>
                <?php
            },
        ),
    ),
));
