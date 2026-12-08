<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Command Bus entry point for rolling back the last Cleanup using its
 * Safety Snapshot (ARNSMTCLARC_Restore_Engine::restore()). Requires the
 * literal confirmation text "RESTORE", same destructive-action pattern as
 * ARNSMTCLARC_Restore_Backup_Command.
 */
class ARNSMTCLARC_Restore_Snapshot_Command implements ARNSMTCLARC_Command_Interface {

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        $confirm = $input['confirm_restore'] ?? '';
        if ($confirm !== 'RESTORE') {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Type RESTORE to confirm snapshot restore.', 'arn-smart-cleanup-and-recovery'), 409);
        }

        // The snapshot is used only exactly as sent.
        $snapshot_id = ARNSMTCLARC_Command_Input::text($input, 'snapshot_id');
        $snapshot = ARNSMTCLARC_Snapshot_Repository::get($snapshot_id);

        if (empty($snapshot)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Snapshot was not found.', 'arn-smart-cleanup-and-recovery'), 404);
        }

        if (!ARNSMTCLARC_Snapshot_Repository::can_restore($snapshot)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('This snapshot cannot be restored (permission, site or expiry mismatch).', 'arn-smart-cleanup-and-recovery'), 403);
        }

        $result = (new ARNSMTCLARC_Restore_Engine())->restore($snapshot_id);

        if (is_wp_error($result)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html( $result->get_error_message() ), 422);
        }

        return array(
            'message' => __('Snapshot restored. Run Verify/Scan for the affected scope to confirm the restored records.', 'arn-smart-cleanup-and-recovery'),
            'data' => array('restore' => $result),
        );
    }
}
