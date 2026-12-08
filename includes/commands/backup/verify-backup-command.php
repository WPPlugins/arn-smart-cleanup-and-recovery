<?php
if (!defined('ABSPATH')) {
    exit;
}

/** Command Bus entry point for re-checking a backup's restore-readiness. */
class ARNSMTCLARC_Verify_Backup_Command implements ARNSMTCLARC_Command_Interface {

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        // sanitize_text_field(), not sanitize_key() - backup_id is mixed-case.
        $backup_id = isset($input['backup_id']) ? sanitize_text_field($input['backup_id']) : '';
        if (!ARNSMTCLARC_Backup_Manager::current_user_can_manage_backup($backup_id)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html(ARNSMTCLARC_Backup_Manager::permission_message()), 403);
        }
        $result = ARNSMTCLARC_Backup_Manager::verify($backup_id);

        if (is_wp_error($result)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html( $result->get_error_message() ), 422);
        }

        return array(
            'message' => $result['restore_ready'] ? __('Backup verified.', 'arn-smart-cleanup-and-recovery') : __('Backup verification failed.', 'arn-smart-cleanup-and-recovery'),
            'data' => array(
                'verify' => $result,
                'backups' => ARNSMTCLARC_Backup_Repository::latest(20),
            ),
        );
    }
}
