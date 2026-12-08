<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Drives Settings' `auto_mode` field (disabled/suggest_only/approval_required/
 * safe_auto/scheduled_safe_auto) and Notification_Hub's `auto_mode_completed`/
 * `auto_mode_blocked` events.
 *
 * Mode semantics:
 * - disabled: no schedule at all.
 * - suggest_only: scans every real scope on the configured frequency and
 *   notifies with real counts. Never writes anything outside Cleanup and Recovery's own
 *   tables (Scan does not touch site content) and never previews, verifies
 *   or cleans - a pure "here is what's accumulating" signal.
 * - approval_required: also runs Preview + Verify automatically (so the
 *   real safe/review/dangerous counts and cleanup_gate_status exist and are
 *   visible on every scope's Operation Flow next time someone opens it),
 *   then stops - Cleanup still requires a human to click Confirm Cleanup.
 * - safe_auto / scheduled_safe_auto: runs the full guarded pipeline
 *   (Scan -> Preview -> Verify -> Cleanup -> Audit) automatically, but
 *   Cleanup only ever runs for a scope where Verify itself set
 *   `cleanup_gate_allowed = true` - the exact same gate a human clicking
 *   "Confirm Cleanup" is bound by, and Cleanup still auto-creates a Safety
 *   Snapshot first (Request_Cleanup_Command's own rule, replicated here).
 *   The two modes are intentionally identical in what they execute - no
 *   fake distinction invented just to make two settings values do visibly
 *   different things.
 *
 * Time-budgeted run: the pipeline above is split into steps (one scanner
 * module, one batch of result rows, Preview, Verify, Snapshot + Cleanup,
 * Audit) and a cron request takes steps only while its
 * ARNSMTCLARC_Scheduled_Run_Budget has time left. The run state (mode,
 * scope list, finished scope rows, the current scope's step) is stored in
 * RUN_OPTION and CONTINUE_HOOK continues it in the next request. Each step
 * calls the same domain classes in the same order as the former
 * single-request run, so the scope rows, history entry and notification
 * are the same.
 *
 * Consistency of an interrupted run: the option is marked 'in_request'
 * while a request works on it. A request that finds the mark set knows the
 * previous one died mid-step, so the scope that was in progress ends with
 * skipped_reason 'interrupted' (its scan is only marked completed once all
 * of its result rows are stored) and the run goes on with the next scope.
 */
class ARNSMTCLARC_Auto_Mode_Manager {
    const HOOK = 'arnsmtclarc_auto_mode_event';
    const CONTINUE_HOOK = 'arnsmtclarc_auto_mode_continue';
    const RUN_OPTION = 'arnsmtclarc_auto_mode_run';

    public static function sync_schedule() {
        $settings = ARNSMTCLARC_Settings_Manager::get_settings();
        $mode = sanitize_key($settings['auto_mode'] ?? 'disabled');
        $freq = self::sanitize_frequency($settings['auto_mode_frequency'] ?? 'weekly');

        $timestamp = wp_next_scheduled(self::HOOK);
        if ($timestamp) {
            wp_unschedule_event($timestamp, self::HOOK);
        }

        if ($mode === 'disabled') {
            return;
        }

        wp_schedule_event(time() + HOUR_IN_SECONDS, $freq, self::HOOK);
    }

    /**
     * Scheduled cron entry. Continues a run that is still in progress;
     * otherwise starts a new one when Auto Mode is not disabled.
     */
    public static function run_scheduled_auto_mode() {
        if (ARNSMTCLARC_Queue_Lock_Manager::wait_for_restore(self::HOOK)) {
            return;
        }

        if (get_option(self::RUN_OPTION, false) === false) {
            $settings = ARNSMTCLARC_Settings_Manager::get_settings();
            $mode = sanitize_key($settings['auto_mode'] ?? 'disabled');

            if ($mode === 'disabled') {
                return;
            }

            update_option(self::RUN_OPTION, array(
                'mode' => $mode,
                'scopes' => self::real_scopes(),
                'scope_index' => 0,
                'summary' => array(),
                'current' => null,
                'in_request' => false,
            ), false);
        }

        self::advance();
    }

    /** Continuation cron entry, scheduled by advance() while a run is unfinished. */
    public static function continue_scheduled_auto_mode() {
        if (ARNSMTCLARC_Queue_Lock_Manager::wait_for_restore(self::CONTINUE_HOOK)) {
            return;
        }
        self::advance();
    }

    private static function advance() {
        $lock = ARNSMTCLARC_Queue_Lock_Manager::acquire('auto_mode_run', 'cron', ARNSMTCLARC_Scheduled_Run_Budget::LOCK_TTL);
        if (is_wp_error($lock)) {
            // Another cron request is working on the run right now.
            return;
        }

        try {
            $run = get_option(self::RUN_OPTION, false);
            if (!is_array($run) || !isset($run['scopes']) || !is_array($run['scopes'])) {
                return;
            }

            if (!empty($run['in_request'])) {
                $run = self::close_interrupted_scope($run);
            }

            $run['in_request'] = true;
            update_option(self::RUN_OPTION, $run, false);
            $budget = new ARNSMTCLARC_Scheduled_Run_Budget();

            while ($budget->has_time()) {
                if (absint($run['scope_index']) >= count($run['scopes'])) {
                    delete_option(self::RUN_OPTION);
                    self::notify($run['mode'], $run['summary']);
                    return;
                }
                $run = self::step($run);
            }

            $run['in_request'] = false;
            update_option(self::RUN_OPTION, $run, false);
            wp_schedule_single_event(time(), self::CONTINUE_HOOK);
        } finally {
            ARNSMTCLARC_Queue_Lock_Manager::release($lock['lock_id']);
        }
    }

    private static function real_scopes() {
        return ARNSMTCLARC_Scope_Registry::all();
    }

    /**
     * One step of the current scope. When the scope is done its result row
     * goes into the run summary and the next scope starts on the next step.
     *
     * THE FIX for a real robustness gap found while testing: this runs
     * unattended, on a cron tick, across every real scope - if one scope's
     * scanner throws (a real PHP Error/Exception, not the WP_Error objects
     * this pipeline already handles), an uncaught throwable here would
     * abort the ENTIRE run and silently skip every scope after it, with no
     * notification and no history entry. One misbehaving module must not
     * be able to block cleanup automation for the other scopes, so each
     * scope's steps are isolated.
     */
    private static function step(array $run) {
        $scope = $run['scopes'][absint($run['scope_index'])];
        $state = is_array($run['current']) ? $run['current'] : self::new_scope_state($scope);

        try {
            $state = self::step_scope($state, $run['mode']);
        } catch (\Throwable $exception) {
            $state = self::failed_scope_state($scope, 'exception: ' . $exception->getMessage());
            // Settings > Notification "Failed scan/cleanup".
            ARNSMTCLARC_Notification_Hub::dispatch('scan_failed', array(
                'severity' => 'high',
                'message' => sprintf(
                    /* translators: 1: scope label, 2: error message */
                    __('Auto Mode: %1$s stopped with an unexpected error: %2$s', 'arn-smart-cleanup-and-recovery'),
                    ARNSMTCLARC_Scope_Registry::label($scope),
                    $exception->getMessage()
                ),
                'scope' => $scope,
            ));
        }

        if (!empty($state['done'])) {
            $run['summary'][$scope] = $state['result'];
            $run['scope_index'] = absint($run['scope_index']) + 1;
            $run['current'] = null;
        } else {
            $run['current'] = $state;
        }

        return $run;
    }

    private static function close_interrupted_scope(array $run) {
        $scope_index = absint($run['scope_index']);
        if ($scope_index < count($run['scopes'])) {
            $scope = $run['scopes'][$scope_index];
            $run['summary'][$scope] = self::failed_scope_state($scope, 'interrupted')['result'];
            $run['scope_index'] = $scope_index + 1;
            $run['current'] = null;
        }
        return $run;
    }

    private static function new_scope_state($scope) {
        return array(
            'result' => array(
                'scope' => $scope,
                'stage' => 'idle',
                'item_count' => 0,
                'safe_item_count' => 0,
                'cleaned_count' => 0,
                'skipped_reason' => '',
            ),
            'step' => 'scan',
            'module_index' => 0,
            'items' => array(),
            'scan_id' => '',
            'offset' => 0,
            'done' => false,
        );
    }

    private static function failed_scope_state($scope, $reason) {
        $state = self::new_scope_state($scope);
        $state['result']['skipped_reason'] = $reason;
        $state['done'] = true;
        return $state;
    }

    private static function step_scope(array $state, $mode) {
        switch ($state['step']) {
            case 'scan':
                return self::step_scan($state);
            case 'store':
                return self::step_store($state, $mode);
            case 'preview':
                return self::step_preview($state);
            case 'verify':
                return self::step_verify($state, $mode);
            case 'cleanup':
                return self::step_cleanup($state);
            default:
                return self::step_audit($state);
        }
    }

    /** Runs one scanner module of the scope. */
    private static function step_scan(array $state) {
        $scope = $state['result']['scope'];
        $modules = array_values(ARNSMTCLARC_Module_Registry::for_scope($scope));
        if (empty($modules)) {
            $state['result']['skipped_reason'] = 'no_modules_registered';
            $state['done'] = true;
            return $state;
        }

        $module_index = absint($state['module_index']);
        if (isset($modules[$module_index])) {
            $state['items'] = array_merge($state['items'], $modules[$module_index]->scan($scope));
            $module_index++;
            $state['module_index'] = $module_index;
        }

        if ($module_index >= count($modules)) {
            $state['scan_id'] = 'scan_' . $scope . '_' . uniqid('', true);
            $state['step'] = 'store';
        }

        return $state;
    }

    /**
     * Stores one batch of result rows (Batch_Profile_Manager::current(): the
     * Batch size setting, or the batch profile's size when it is Automatic,
     * as the admin batch scan uses). The scan is marked completed only after
     * its last row is stored.
     */
    private static function step_store(array $state, $mode) {
        $profile = ARNSMTCLARC_Batch_Profile_Manager::current();
        $batch_size = max(10, (int) $profile['batch_size']);
        $offset = absint($state['offset']);

        // Scanner items are already the flat shape Result_Repository::insert()
        // expects (see Run_Scan_Command) - do not re-wrap them.
        foreach (array_slice($state['items'], $offset, $batch_size) as $item) {
            ARNSMTCLARC_Result_Repository::insert($state['scan_id'], $item);
            $offset++;
        }
        $state['offset'] = $offset;

        $item_count = count($state['items']);
        if ($offset < $item_count) {
            return $state;
        }

        ARNSMTCLARC_State_Manager::mark_scan_completed($state['result']['scope'], $state['scan_id']);
        $state['items'] = array();
        $state['result']['stage'] = 'scanned';
        $state['result']['item_count'] = $item_count;

        if ($item_count === 0 || $mode === 'suggest_only') {
            $state['done'] = true;
            return $state;
        }

        $state['step'] = 'preview';
        return $state;
    }

    private static function step_preview(array $state) {
        $scope = $state['result']['scope'];
        $preview = (new ARNSMTCLARC_Preview_Builder())->build($state['scan_id'], $scope);
        if (is_wp_error($preview)) {
            $state['result']['skipped_reason'] = $preview->get_error_message();
            $state['done'] = true;
            return $state;
        }
        ARNSMTCLARC_State_Manager::update_flow($scope, array('preview_id' => $preview['preview_id']));
        $state['result']['stage'] = 'previewed';
        $state['preview_id'] = $preview['preview_id'];
        $state['step'] = 'verify';
        return $state;
    }

    private static function step_verify(array $state, $mode) {
        $scope = $state['result']['scope'];
        $verify = (new ARNSMTCLARC_Verify_Runner())->run($state['preview_id']);
        if (is_wp_error($verify)) {
            $state['result']['skipped_reason'] = $verify->get_error_message();
            $state['done'] = true;
            return $state;
        }

        $verify_summary = $verify['summary'];
        ARNSMTCLARC_State_Manager::update_flow($scope, array(
            'verify_id'             => $verify['verify_id'],
            'cleanup_gate_allowed'  => !empty($verify_summary['cleanup_gate_allowed']),
            'cleanup_gate_status'   => sanitize_key($verify_summary['cleanup_gate_status'] ?? 'not_ready'),
            'cleanup_gate_reasons'  => isset($verify_summary['cleanup_gate_reasons']) && is_array($verify_summary['cleanup_gate_reasons']) ? $verify_summary['cleanup_gate_reasons'] : array(),
            'safe_item_count'       => absint($verify_summary['safe_count'] ?? 0),
            'review_item_count'     => absint($verify_summary['needs_review_count'] ?? 0),
            'dangerous_item_count'  => absint($verify_summary['dangerous_count'] ?? 0),
        ));
        $state['result']['stage'] = 'verified';
        $state['result']['safe_item_count'] = absint($verify_summary['safe_count'] ?? 0);

        if ($mode === 'approval_required') {
            $state['done'] = true;
            return $state;
        }

        $state['step'] = 'cleanup';
        return $state;
    }

    /** Safety Snapshot and Cleanup stay one step: Cleanup never runs without its snapshot. */
    private static function step_cleanup(array $state) {
        $scope = $state['result']['scope'];
        $flow = ARNSMTCLARC_State_Manager::get_flow($scope);
        if (empty($flow['cleanup_gate_allowed'])) {
            $state['result']['skipped_reason'] = 'cleanup_gate_not_allowed';
            $state['done'] = true;
            return $state;
        }

        $backup = ARNSMTCLARC_Backup_Manager::backup_before_cleanup();
        if (is_wp_error($backup)) {
            $state['result']['skipped_reason'] = $backup->get_error_message();
            $state['done'] = true;
            ARNSMTCLARC_Logger::warning('auto_mode', 'Automatic cleanup stopped: the backup before cleanup failed.', array(
                'scope' => $scope,
                'reason' => $state['result']['skipped_reason'],
            ));
            return $state;
        }

        $snapshot = (new ARNSMTCLARC_Snapshot_Manager())->create($flow['preview_id'], $flow['verify_id']);
        if (is_wp_error($snapshot)) {
            $state['result']['skipped_reason'] = $snapshot->get_error_message();
            $state['done'] = true;
            return $state;
        }

        $cleanup = (new ARNSMTCLARC_Cleanup_Executor())->run($flow['preview_id'], $snapshot['snapshot_id']);
        if (is_wp_error($cleanup)) {
            $state['result']['skipped_reason'] = $cleanup->get_error_message();
            $state['done'] = true;
            return $state;
        }

        ARNSMTCLARC_Snapshot_Repository::attach_cleanup($snapshot['snapshot_id'], $cleanup['cleanup_id']);
        ARNSMTCLARC_State_Manager::update_flow($scope, array('cleanup_id' => $cleanup['cleanup_id']));
        $state['result']['stage'] = 'cleaned';
        $state['result']['cleaned_count'] = absint($cleanup['summary']['deleted_count'] ?? 0);
        $state['cleanup_id'] = $cleanup['cleanup_id'];
        $state['step'] = 'audit';
        return $state;
    }

    private static function step_audit(array $state) {
        $audit = (new ARNSMTCLARC_Audit_Runner())->run($state['cleanup_id']);
        if (!is_wp_error($audit)) {
            ARNSMTCLARC_State_Manager::update_flow($state['result']['scope'], array('audit_id' => $audit['audit_id']));
            $state['result']['stage'] = 'audited';
        }
        $state['done'] = true;
        return $state;
    }

    private static function notify($mode, array $summary) {
        $total_cleaned = 0;
        $total_safe = 0;
        $blocked_scopes = array();

        foreach ($summary as $scope => $row) {
            $total_cleaned += (int) $row['cleaned_count'];
            $total_safe += (int) $row['safe_item_count'];
            if ($row['skipped_reason'] === 'cleanup_gate_not_allowed') {
                $blocked_scopes[] = ARNSMTCLARC_Scope_Registry::label($scope);
            }
        }

        /**
         * THE FIX for an "Array to string conversion" warning: History_Repository
         * reserves the payload key 'summary' for its own human-readable string
         * blurb (normalize_rows() casts payload['summary'] to a string) - the
         * per-scope results array is stored under 'scopes' instead so it
         * doesn't collide with that convention.
         */
        ARNSMTCLARC_History_Repository::add('auto_mode_run', '', array(
            'mode' => $mode,
            'scopes' => $summary,
            'total_cleaned' => $total_cleaned,
            'total_safe' => $total_safe,
        ));

        $event = !empty($blocked_scopes) && in_array($mode, array('safe_auto', 'scheduled_safe_auto'), true)
            ? 'auto_mode_blocked'
            : 'auto_mode_completed';

        $message = $total_cleaned > 0
            ? sprintf(
                /* translators: 1: mode key, 2: cleaned item count, 3: number of scopes */
                __('Auto Mode (%1$s) ran: %2$d item(s) cleaned across %3$d scope(s).', 'arn-smart-cleanup-and-recovery'),
                $mode,
                $total_cleaned,
                count($summary)
            )
            : sprintf(
                /* translators: 1: mode key, 2: safe item count, 3: number of scopes */
                __('Auto Mode (%1$s) ran: %2$d safe item(s) detected across %3$d scope(s), nothing cleaned yet.', 'arn-smart-cleanup-and-recovery'),
                $mode,
                $total_safe,
                count($summary)
            );

        ARNSMTCLARC_Notification_Hub::dispatch($event, array(
            'severity' => 'info',
            'message'  => $message,
            'summary'  => $summary,
        ));
    }

    private static function sanitize_frequency($freq) {
        $freq = sanitize_key($freq);
        return in_array($freq, array('daily', 'weekly', 'monthly'), true) ? $freq : 'weekly';
    }
}
