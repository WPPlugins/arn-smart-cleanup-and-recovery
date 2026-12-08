<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * The work phase of a batch backup started by
 * ARNSMTCLARC_Start_Backup_Batch_Command - see that class's docblock for
 * the full reasoning. admin.js calls this repeatedly with the same
 * job_id, each call advancing exactly one ARNSMTCLARC_Backup_Batch_Runner
 * step:
 * - 'database' phase: one page (up to 500 rows) of one table. When a
 *   table's rows run out, moves to the next table; when every table is
 *   done, writes the SQL footer and advances to the next phase.
 * - 'files' phase: the archiver walks the whole plugins/themes/uploads
 *   tree in one call (chunking a ZipArchive walk across HTTP requests is
 *   real extra engineering ZipArchive doesn't support out of the box) -
 *   still its own distinct, visible progress step, not silently folded
 *   into "done" at the very end.
 * - 'manifest' phase (always last): the runner's finish(), which calls the
 *   exact same Backup_Manager::finalize_manifest()/fail_manifest() the
 *   synchronous create_system() uses, so checksum/download-archive/
 *   history/notification/retention behavior is identical either way.
 *
 * Idempotent by design: a late/duplicate call against an already-completed
 * job just reports the final state again.
 */
class ARNSMTCLARC_Process_Backup_Batch_Command implements ARNSMTCLARC_Command_Interface {

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        $job_id = sanitize_text_field($input['job_id'] ?? '');
        $job = ARNSMTCLARC_Queue_Repository::get_job_or_fail($job_id, 'backup', __('Backup batch job was not found.', 'arn-smart-cleanup-and-recovery'));

        $cursor = is_array($job['cursor']) ? $job['cursor'] : array();
        $backup_id = sanitize_text_field($cursor['backup_id'] ?? '');
        if (!ARNSMTCLARC_Backup_Manager::current_user_can_manage_type($cursor['backup_type'] ?? '')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html(ARNSMTCLARC_Backup_Manager::permission_message()), 403);
        }

        if (sanitize_key($job['status'] ?? '') === 'completed') {
            return array(
                'message' => __('Backup already completed.', 'arn-smart-cleanup-and-recovery'),
                'data' => array(
                    'done' => true,
                    'progress' => 100,
                    'backup_id' => $backup_id,
                    'backup' => $backup_id !== '' ? ARNSMTCLARC_Backup_Repository::get($backup_id) : array(),
                ),
            );
        }

        if (ARNSMTCLARC_Backup_Batch_Runner::ready_to_finish($cursor)) {
            return $this->finish($job_id, $cursor, $backup_id);
        }

        $phase = ARNSMTCLARC_Backup_Batch_Runner::phase($cursor);
        try {
            $cursor = ARNSMTCLARC_Backup_Batch_Runner::step($cursor);
        } catch (\Throwable $e) {
            $failed = ARNSMTCLARC_Backup_Batch_Runner::fail($cursor, $e->getMessage());
            ARNSMTCLARC_Queue_Repository::mark_failed($job_id, $e->getMessage());
            throw new ARNSMTCLARC_Command_Exception(esc_html( $failed->get_error_message() ), 500);
        }

        $progress = ARNSMTCLARC_Backup_Batch_Runner::progress($cursor);
        ARNSMTCLARC_Queue_Repository::update_progress($job_id, $progress, $cursor);

        return array(
            'message' => sprintf(
                /* translators: 1: current phase, 2: percent complete */
                __('Backup running: %1$s (%2$d%%)', 'arn-smart-cleanup-and-recovery'),
                $phase,
                $progress
            ),
            'data' => array(
                'done' => false,
                'phase' => $phase,
                'progress' => $progress,
                'processed' => absint($cursor['processed_units'] ?? 0),
                'total' => absint($cursor['total_units'] ?? 0),
                'backup_id' => $backup_id,
            ),
        );
    }

    private function finish($job_id, array $cursor, $backup_id) {
        $result = ARNSMTCLARC_Backup_Batch_Runner::finish($cursor);
        if (is_wp_error($result)) {
            ARNSMTCLARC_Queue_Repository::mark_failed($job_id, $result->get_error_message());
            throw new ARNSMTCLARC_Command_Exception(esc_html( $result->get_error_message() ), 500);
        }

        ARNSMTCLARC_Queue_Repository::mark_completed($job_id, array('backup_id' => $backup_id));

        return array(
            'message' => __('Backup completed and manifest is restore-ready.', 'arn-smart-cleanup-and-recovery'),
            'data' => array(
                'done' => true,
                'progress' => 100,
                'backup_id' => $backup_id,
                'backup' => $result,
                'backups' => ARNSMTCLARC_Backup_Repository::latest(20),
                'stats' => ARNSMTCLARC_Backup_Repository::stats(),
            ),
        );
    }
}
