<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Command Bus entry point for building a restore plan (integrity check +
 * step list + warnings) WITHOUT executing anything - the UI shows this plan
 * and requires a separate confirmed run_restore_backup call.
 */
class ARNSMTCLARC_Prepare_Restore_Command implements ARNSMTCLARC_Command_Interface {

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        // backup_id is mixed-case; it and the restore mode are used only as sent.
        $backup_id = ARNSMTCLARC_Command_Input::text($input, 'backup_id');
        $mode = ARNSMTCLARC_Command_Input::choice($input, 'restore_mode', array_keys(ARNSMTCLARC_Disaster_Recovery_Center::restore_modes()), 'safe_full');
        if (!ARNSMTCLARC_Backup_Manager::current_user_can_manage_backup($backup_id)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html(ARNSMTCLARC_Backup_Manager::permission_message()), 403);
        }
        $plan = ARNSMTCLARC_Disaster_Recovery_Center::prepare_restore($backup_id, $mode);

        if (is_wp_error($plan)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html( $plan->get_error_message() ), 422);
        }

        return array(
            'message' => !empty($plan['can_restore']) ? __('Restore plan verified. Confirm before executing.', 'arn-smart-cleanup-and-recovery') : __('Restore plan is blocked by integrity checks.', 'arn-smart-cleanup-and-recovery'),
            'data' => array('plan' => $plan),
        );
    }
}
