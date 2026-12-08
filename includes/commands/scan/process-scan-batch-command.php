<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * The write phase of a batch scan started by ARNSMTCLARC_Start_Scan_Batch_Command.
 * admin.js calls this repeatedly with the same job_id, each call inserting
 * the next batch of items and reporting real progress, until `done: true`.
 *
 * Idempotent by design: a late/duplicate call against an already-completed
 * job just reports the final state again rather than erroring or
 * re-inserting anything.
 */
class ARNSMTCLARC_Process_Scan_Batch_Command implements ARNSMTCLARC_Command_Interface {

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        $job_id = sanitize_text_field($input['job_id'] ?? '');
        $job = ARNSMTCLARC_Queue_Repository::get_job_or_fail($job_id, 'scan', __('Scan batch job was not found.', 'arn-smart-cleanup-and-recovery'));

        $cursor = is_array($job['cursor']) ? $job['cursor'] : array();
        $scan_id = sanitize_text_field($cursor['scan_id'] ?? '');
        $scope = ARNSMTCLARC_Scope_Registry::normalize($cursor['scope'] ?? ARNSMTCLARC_Scope_Registry::ALL);

        if (sanitize_key($job['status'] ?? '') === 'completed') {
            return array(
                'message' => __('Scan already completed.', 'arn-smart-cleanup-and-recovery'),
                'data' => array(
                    'done' => true,
                    'progress' => 100,
                    'scope' => $scope,
                    'scan_id' => $scan_id,
                    'stored' => $scan_id !== '' ? ARNSMTCLARC_Result_Repository::count_by_scan($scan_id) : 0,
                    'flow' => $scope !== '' ? ARNSMTCLARC_State_Manager::get_flow($scope) : array(),
                ),
            );
        }

        $items = isset($cursor['items']) && is_array($cursor['items']) ? $cursor['items'] : array();
        $offset = absint($cursor['offset'] ?? 0);
        $total = count($items);

        $profile = ARNSMTCLARC_Batch_Profile_Manager::current();
        $batch_size = max(10, (int) $profile['batch_size']);

        $batch = array_slice($items, $offset, $batch_size);
        foreach ($batch as $item) {
            ARNSMTCLARC_Result_Repository::insert($scan_id, $item);
        }

        $new_offset = $offset + count($batch);
        $done = $new_offset >= $total;
        $progress = $total > 0 ? (int) round(($new_offset / $total) * 100) : 100;

        if ($done) {
            ARNSMTCLARC_State_Manager::mark_scan_completed($scope, $scan_id);
            ARNSMTCLARC_Queue_Repository::mark_completed($job_id, array('scan_id' => $scan_id, 'scope' => $scope, 'offset' => $new_offset));
        } else {
            ARNSMTCLARC_Queue_Repository::update_progress($job_id, $progress, array_merge($cursor, array('offset' => $new_offset)));
        }

        return array(
            'message' => $done
                ? sprintf(
                    /* translators: %s: scope label */
                    __('Scan completed for %s.', 'arn-smart-cleanup-and-recovery'),
                    ARNSMTCLARC_Scope_Registry::label($scope)
                )
                : sprintf(
                    /* translators: 1: items processed so far, 2: total items */
                    __('Storing results: %1$d / %2$d', 'arn-smart-cleanup-and-recovery'),
                    $new_offset,
                    $total
                ),
            'data' => array(
                'done' => $done,
                'processed' => $new_offset,
                'total' => $total,
                'progress' => $progress,
                'scope' => $scope,
                'scan_id' => $scan_id,
                'stored' => $done ? ARNSMTCLARC_Result_Repository::count_by_scan($scan_id) : null,
                'flow' => $done ? ARNSMTCLARC_State_Manager::get_flow($scope) : null,
            ),
        );
    }
}
