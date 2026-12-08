<?php
if (!defined('ABSPATH')) {
    exit;
}

/** Command Bus entry point for the "Check again" button of the backup folder access check. */
class ARNSMTCLARC_Check_Backup_Access_Command implements ARNSMTCLARC_Command_Interface {

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        return array(
            'message' => __('Backup folder access checked.', 'arn-smart-cleanup-and-recovery'),
            'data' => array('access_check' => ARNSMTCLARC_Backup_Access_Check::run()),
        );
    }
}
