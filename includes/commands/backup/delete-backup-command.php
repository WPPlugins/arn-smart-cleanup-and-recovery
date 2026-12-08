<?php
if (!defined('ABSPATH')) {
    exit;
}

/** Command Bus entry point for deleting a stored backup. */
class ARNSMTCLARC_Delete_Backup_Command implements ARNSMTCLARC_Command_Interface {

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        // Server-side confirmation required - a client-side window.confirm()
        // popup alone is not a real safeguard against a stray/forged request.
        $confirmed = isset($input['confirm_delete']) && $input['confirm_delete'] === '1';
        if (!$confirmed) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Delete confirmation missing.', 'arn-smart-cleanup-and-recovery'), 409);
        }

        // Use sanitize_text_field(), not sanitize_key() - real backup_id
        // values are mixed-case (wp_generate_password(8, false, false)),
        // sanitize_key() would lowercase and break the lookup.
        $backup_id = isset($input['backup_id']) ? sanitize_text_field($input['backup_id']) : '';
        if (!ARNSMTCLARC_Backup_Manager::current_user_can_manage_backup($backup_id)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html(ARNSMTCLARC_Backup_Manager::permission_message()), 403);
        }
        $result = ARNSMTCLARC_Backup_Manager::delete($backup_id);

        if (is_wp_error($result)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html( $result->get_error_message() ), 422);
        }

        return array(
            'message' => __('Backup deleted.', 'arn-smart-cleanup-and-recovery'),
            'data' => array(
                'backups' => ARNSMTCLARC_Backup_Repository::latest(20),
                'stats' => ARNSMTCLARC_Backup_Repository::stats(),
            ),
        );
    }
}
