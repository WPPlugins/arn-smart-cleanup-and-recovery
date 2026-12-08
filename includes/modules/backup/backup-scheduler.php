<?php
if (!defined('ABSPATH')) { exit; }

/**
 * The scheduled backup runs through ARNSMTCLARC_Backup_Batch_Runner in
 * time-budgeted cron requests (ARNSMTCLARC_Scheduled_Run_Budget): the run's
 * cursor is stored in RUN_OPTION between requests and CONTINUE_HOOK picks
 * it up where it stopped. The result (backup files, manifest, repository
 * row, notifications, retention) is the same as one create_system() call.
 * Both cron hooks are registered in plugin.php's run().
 *
 * Consistency of an interrupted run: the option is marked 'in_request'
 * while a request works on it. A request that finds the mark set knows the
 * previous one died mid-step (fatal error, time limit), so the half-written
 * backup is marked failed through fail_manifest() and the failure is notified.
 * When the scheduled event finds the mark, it then starts the fresh backup
 * that is due in the same event.
 */
class ARNSMTCLARC_Backup_Scheduler {
    const HOOK = 'arnsmtclarc_scheduled_backup_event';
    const CONTINUE_HOOK = 'arnsmtclarc_scheduled_backup_continue';
    const RUN_OPTION = 'arnsmtclarc_scheduled_backup_run';

    public static function sync() {
        $settings = ARNSMTCLARC_Settings_Manager::get_settings();
        $enabled = !empty($settings['scheduled_backup']);
        $freq = self::sanitize_frequency($settings['backup_schedule_frequency'] ?? 'weekly');
        $timestamp = wp_next_scheduled(self::HOOK);
        if ($timestamp) {
            wp_unschedule_event($timestamp, self::HOOK);
        }
        if (!$enabled) {
            return;
        }
        wp_schedule_event(time() + HOUR_IN_SECONDS, $freq, self::HOOK);
    }

    /**
     * Scheduled cron entry. Continues a run that is still in progress;
     * otherwise starts a new one when scheduled backups are enabled.
     */
    public static function run_scheduled_backup() {
        if (ARNSMTCLARC_Queue_Lock_Manager::wait_for_restore(self::HOOK)) {
            return;
        }

        if (get_option(self::RUN_OPTION, false) === false && !self::start_run()) {
            return;
        }

        // A run whose request died is closed by advance(); the backup this
        // scheduled event is due for then starts now, not one period later.
        if (self::advance() && self::start_run()) {
            self::advance();
        }
    }

    /** Stores a new scheduled run; false when none was started. */
    private static function start_run() {
        // Returns before any backup OR retention (delete) work.
        $settings = ARNSMTCLARC_Settings_Manager::get_settings();
        if (empty($settings['scheduled_backup'])) { return false; }
        $type = sanitize_key($settings['backup_schedule_type'] ?? 'full');
        $cursor = ARNSMTCLARC_Backup_Batch_Runner::start($type, 'scheduled');
        if (is_wp_error($cursor)) {
            self::end_run($cursor);
            return false;
        }
        update_option(self::RUN_OPTION, array('cursor' => $cursor, 'in_request' => false), false);
        return true;
    }

    /** Continuation cron entry, scheduled by advance() while a run is unfinished. */
    public static function continue_scheduled_backup() {
        if (ARNSMTCLARC_Queue_Lock_Manager::wait_for_restore(self::CONTINUE_HOOK)) {
            return;
        }
        self::advance();
    }

    /**
     * Works on the stored run for one time budget. True when it found the run
     * left by a request that died and closed it (end_interrupted_run()).
     */
    private static function advance() {
        $lock = ARNSMTCLARC_Queue_Lock_Manager::acquire('scheduled_backup', 'cron', ARNSMTCLARC_Scheduled_Run_Budget::LOCK_TTL);
        if (is_wp_error($lock)) {
            // Another cron request is working on the run right now.
            return false;
        }

        try {
            $run = get_option(self::RUN_OPTION, false);
            if (!is_array($run) || empty($run['cursor']) || !is_array($run['cursor'])) {
                return false;
            }
            $cursor = $run['cursor'];

            if (!empty($run['in_request'])) {
                self::end_interrupted_run($cursor);
                return true;
            }

            update_option(self::RUN_OPTION, array('cursor' => $cursor, 'in_request' => true), false);
            $budget = new ARNSMTCLARC_Scheduled_Run_Budget();

            try {
                while ($budget->has_time()) {
                    if (ARNSMTCLARC_Backup_Batch_Runner::ready_to_finish($cursor)) {
                        self::end_run(ARNSMTCLARC_Backup_Batch_Runner::finish($cursor));
                        return false;
                    }
                    $cursor = ARNSMTCLARC_Backup_Batch_Runner::step($cursor);
                }
            } catch (\Throwable $e) {
                self::end_run(ARNSMTCLARC_Backup_Batch_Runner::fail($cursor, $e->getMessage()));
                return false;
            }

            update_option(self::RUN_OPTION, array('cursor' => $cursor, 'in_request' => false), false);
            wp_schedule_single_event(time(), self::CONTINUE_HOOK);
            return false;
        } finally {
            ARNSMTCLARC_Queue_Lock_Manager::release($lock['lock_id']);
        }
    }

    /**
     * The previous request died while working on the run. If it died after
     * finalize_manifest() had already completed the backup, only the stored
     * run is cleared; otherwise the backup is marked failed.
     */
    private static function end_interrupted_run(array $cursor) {
        $row = ARNSMTCLARC_Backup_Repository::get(sanitize_text_field($cursor['backup_id'] ?? ''));
        if (is_array($row) && sanitize_key($row['status'] ?? '') === 'completed') {
            delete_option(self::RUN_OPTION);
            return;
        }
        self::end_run(ARNSMTCLARC_Backup_Batch_Runner::fail($cursor, __('The scheduled backup was interrupted before it finished.', 'arn-smart-cleanup-and-recovery')));
    }

    /** Same tail as the former single-request run: failure notice, then retention. */
    private static function end_run($result) {
        delete_option(self::RUN_OPTION);
        if (is_wp_error($result)) {
            ARNSMTCLARC_Notification_Hub::dispatch('backup_failed', array('severity' => 'high', 'message' => $result->get_error_message()));
        }
        ARNSMTCLARC_Backup_Manager::enforce_retention();
    }

    private static function sanitize_frequency($freq) {
        $freq = sanitize_key($freq);
        return in_array($freq, array('daily','weekly','monthly'), true) ? $freq : 'weekly';
    }
}
