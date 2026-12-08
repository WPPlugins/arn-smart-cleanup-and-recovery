<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Queue_Manager {
    /**
     * Must catch `\Throwable`, not just `Exception` - a scanner hitting a
     * real PHP \Error (TypeError, method on null) against messy live-site
     * data would otherwise skip the mark_failed()/release() cleanup below
     * and leave the lock row stuck until its expires_at, blocking every
     * further Run Scan/Preview/Verify/Cleanup/Audit click in the meantime.
     * Lock release lives in one `finally` block (not duplicated per return
     * path) so a future new return path can't forget to call it.
     */
    public function run_sync($job_type, array $payload, callable $callback, $operation_type = '') {
        $profile = ARNSMTCLARC_Batch_Profile_Manager::current();
        $job_id = ARNSMTCLARC_Queue_Repository::insert($job_type, array_merge($payload, array('batch_profile' => $profile)), $operation_type ?: $job_type, $payload['reference_id'] ?? '');

        if (!$job_id) {
            return new WP_Error('queue_job_failed', __('Queue job could not be created.', 'arn-smart-cleanup-and-recovery'));
        }

        $lock = ARNSMTCLARC_Queue_Lock_Manager::acquire($operation_type ?: $job_type, $job_id, max(120, (int) $profile['time_limit'] * 20));
        if (is_wp_error($lock)) {
            ARNSMTCLARC_Queue_Repository::mark_failed($job_id, $lock->get_error_message());
            return $lock;
        }

        ARNSMTCLARC_Queue_Repository::mark_running($job_id);
        ARNSMTCLARC_State_Manager::mark_queue_running($job_id, $job_type, $profile, $lock);

        try {
            $result = call_user_func($callback, $job_id, $profile);
            if (is_wp_error($result)) {
                ARNSMTCLARC_Queue_Repository::mark_failed($job_id, $result->get_error_message());
                ARNSMTCLARC_State_Manager::mark_queue_failed($job_id, $result->get_error_message());
                return $result;
            }

            ARNSMTCLARC_Queue_Repository::mark_completed($job_id, array('processed_count' => is_array($result) ? absint($result['processed_count'] ?? 0) : 0));
            ARNSMTCLARC_State_Manager::mark_queue_completed($job_id, is_array($result) ? $result : array());

            return is_array($result) ? array_merge($result, array('queue_job_id' => $job_id, 'batch_profile' => $profile)) : array('queue_job_id' => $job_id, 'batch_profile' => $profile);
        } catch (\Throwable $exception) {
            ARNSMTCLARC_Queue_Repository::mark_failed($job_id, $exception->getMessage());
            ARNSMTCLARC_State_Manager::mark_queue_failed($job_id, $exception->getMessage());
            return new WP_Error('queue_job_exception', $exception->getMessage());
        } finally {
            ARNSMTCLARC_Queue_Lock_Manager::release($lock['lock_id']);
        }
    }

}
