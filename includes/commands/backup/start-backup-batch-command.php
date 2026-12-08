<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Same batching approach as ARNSMTCLARC_Start_Scan_Batch_Command, applied to
 * backups: Backup_Manager::create_system() runs a large DB dump entirely
 * inside one PHP request, so there's no moment for the hero's Queue
 * Progress bar to show real progress, however long the dump takes.
 *
 * This command does the CHEAP setup through ARNSMTCLARC_Backup_Batch_Runner::start()
 * and stores the run's cursor in the Queue job. ARNSMTCLARC_Process_Backup_Batch_Command
 * drives the part that scales with site size, one runner step per call.
 *
 * ARNSMTCLARC_Create_Backup_Command (single-call, still uses
 * Backup_Manager::create_system()) is intentionally left untouched - it's
 * what Backup_Restore_Engine's automatic pre-restore safety backup uses,
 * which has no browser watching it. Backup_Scheduler drives the same
 * runner as this command, in time-budgeted cron requests.
 */
class ARNSMTCLARC_Start_Backup_Batch_Command implements ARNSMTCLARC_Command_Interface {

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        $backup_type = isset($input['backup_type']) ? sanitize_key($input['backup_type']) : 'full';
        $profiles = ARNSMTCLARC_Backup_Manager::profiles();
        if (!isset($profiles[$backup_type])) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Invalid backup type.', 'arn-smart-cleanup-and-recovery'), 422);
        }
        $profile = $profiles[$backup_type];
        if (!ARNSMTCLARC_Backup_Manager::current_user_can_manage_type($backup_type)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html(ARNSMTCLARC_Backup_Manager::permission_message()), 403);
        }

        // Once a day, before a manual backup: is the backup folder reachable from the web?
        // The Backup & Restore page shows the result after the run.
        ARNSMTCLARC_Backup_Access_Check::maybe_run();

        $cursor = ARNSMTCLARC_Backup_Batch_Runner::start($backup_type, 'manual');
        if (is_wp_error($cursor)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html( $cursor->get_error_message() ), 500);
        }
        $backup_id = $cursor['backup_id'];

        $job_id = ARNSMTCLARC_Queue_Repository::insert('backup', array('backup_type' => $backup_type, 'backup_id' => $backup_id), 'backup', $backup_id);
        if (!$job_id) {
            $failed = ARNSMTCLARC_Backup_Batch_Runner::fail($cursor, __('Queue job could not be created.', 'arn-smart-cleanup-and-recovery'));
            throw new ARNSMTCLARC_Command_Exception(esc_html( $failed->get_error_message() ), 500);
        }
        ARNSMTCLARC_Queue_Repository::mark_running($job_id);
        ARNSMTCLARC_Queue_Repository::update($job_id, array('cursor_json' => $cursor));

        return array(
            'message' => sprintf(
                /* translators: %s: backup type label */
                __('Backup running (%s).', 'arn-smart-cleanup-and-recovery'),
                $profile['label']
            ),
            'data' => array(
                'done' => false,
                'job_id' => $job_id,
                'backup_id' => $backup_id,
                'backup_type' => $backup_type,
                'total_units' => $cursor['total_units'],
            ),
        );
    }
}
