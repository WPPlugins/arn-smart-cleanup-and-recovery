<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * A live progress percentage requires the work to be split across multiple
 * round trips the browser can watch between - a single-request command has
 * no moment where "in progress" is observable.
 *
 * This command does the FAST part synchronously (running the scanner
 * modules - typically a handful of SQL queries, not the slow part) and
 * stops before the part that actually scales with site size: writing
 * potentially thousands of items into Result_Repository one row at a time.
 * That write phase is what ARNSMTCLARC_Process_Scan_Batch_Command drives in
 * batches, admin.js calling it repeatedly until done.
 *
 * The item list is stashed in the Queue job's own `cursor_json` column
 * (ARNSMTCLARC_Queue_Repository already has this column specifically for
 * resumable job state - unused until now) rather than a new transient, so
 * this reuses the existing schema instead of inventing parallel storage.
 */
class ARNSMTCLARC_Start_Scan_Batch_Command implements ARNSMTCLARC_Command_Interface {

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        $scope = ARNSMTCLARC_Scope_Registry::normalize($input['scope'] ?? ARNSMTCLARC_Scope_Registry::ALL);
        $modules = ARNSMTCLARC_Module_Registry::for_scope($scope);

        if (empty($modules)) {
            throw new ARNSMTCLARC_Command_Exception(
                sprintf(
                    /* translators: %s: scope label */
                    esc_html__('No scan modules are registered for "%s" yet.', 'arn-smart-cleanup-and-recovery'),
                    esc_html( ARNSMTCLARC_Scope_Registry::label($scope) )
                ),
                404
            );
        }

        $items = array();
        foreach ($modules as $module) {
            $items = array_merge($items, $module->scan($scope));
        }

        $scan_id = 'scan_' . $scope . '_' . uniqid('', true);
        $total = count($items);

        $job_id = ARNSMTCLARC_Queue_Repository::insert('scan', array('scope' => $scope, 'total_items' => $total), 'scan', $scope);
        if (!$job_id) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Queue job could not be created.', 'arn-smart-cleanup-and-recovery'), 500);
        }

        ARNSMTCLARC_Queue_Repository::mark_running($job_id);

        if ($total === 0) {
            // Nothing found - finish immediately, no batches needed.
            ARNSMTCLARC_State_Manager::mark_scan_completed($scope, $scan_id);
            ARNSMTCLARC_Queue_Repository::mark_completed($job_id, array('scan_id' => $scan_id, 'scope' => $scope, 'offset' => 0));

            return array(
                'message' => sprintf(
                    /* translators: %s: scope label */
                    __('Scan completed for %s.', 'arn-smart-cleanup-and-recovery'),
                    ARNSMTCLARC_Scope_Registry::label($scope)
                ),
                'data' => array(
                    'done' => true,
                    'job_id' => $job_id,
                    'scope' => $scope,
                    'scan_id' => $scan_id,
                    'total_items' => 0,
                    'stored' => 0,
                    'flow' => ARNSMTCLARC_State_Manager::get_flow($scope),
                ),
            );
        }

        ARNSMTCLARC_Queue_Repository::update($job_id, array('cursor_json' => array(
            'scan_id' => $scan_id,
            'scope' => $scope,
            'items' => $items,
            'offset' => 0,
        )));

        $profile = ARNSMTCLARC_Batch_Profile_Manager::current();

        return array(
            'message' => sprintf(
                /* translators: %s: scope label */
                __('Scan running for %s.', 'arn-smart-cleanup-and-recovery'),
                ARNSMTCLARC_Scope_Registry::label($scope)
            ),
            'data' => array(
                'done' => false,
                'job_id' => $job_id,
                'scope' => $scope,
                'scan_id' => $scan_id,
                'total_items' => $total,
                'batch_size' => max(10, (int) $profile['batch_size']),
            ),
        );
    }
}
