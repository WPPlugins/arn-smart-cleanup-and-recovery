<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Command Bus entry point for EXECUTING a restore - the most destructive
 * action in this admin area, so it requires the caller to type the literal
 * string "RESTORE" as confirmation, not just a rubber-stamp confirm dialog.
 */
class ARNSMTCLARC_Restore_Backup_Command implements ARNSMTCLARC_Command_Interface {

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        $confirm = $input['confirm_restore'] ?? '';
        if ($confirm !== 'RESTORE') {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Type RESTORE to confirm backup restore.', 'arn-smart-cleanup-and-recovery'), 409);
        }

        // backup_id is mixed-case; it and the restore mode are used only as sent.
        $backup_id = ARNSMTCLARC_Command_Input::text($input, 'backup_id');
        $mode = ARNSMTCLARC_Command_Input::choice($input, 'restore_mode', array_keys(ARNSMTCLARC_Disaster_Recovery_Center::restore_modes()), 'safe_full');
        if (!ARNSMTCLARC_Backup_Manager::current_user_can_manage_backup($backup_id)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html(ARNSMTCLARC_Backup_Manager::permission_message()), 403);
        }
        $maintenance_mode = !empty($input['maintenance_mode']);
        $result = ARNSMTCLARC_Backup_Restore_Engine::safe_restore($backup_id, $mode, $maintenance_mode);

        if (is_wp_error($result)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html( $result->get_error_message() ), 422);
        }

        return array(
            'message' => __('Safe restore completed. Run System Health and Scan to verify the site state.', 'arn-smart-cleanup-and-recovery'),
            'data' => array('restore' => $result),
        );
    }
}
