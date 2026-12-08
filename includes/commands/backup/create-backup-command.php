<?php
if (!defined('ABSPATH')) {
    exit;
}

/** Command Bus entry point for creating a manual backup. Business logic lives in ARNSMTCLARC_Backup_Manager. */
class ARNSMTCLARC_Create_Backup_Command implements ARNSMTCLARC_Command_Interface {

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        $backup_type = isset($input['backup_type']) ? sanitize_key($input['backup_type']) : 'full';
        $result = ARNSMTCLARC_Backup_Manager::create($backup_type);

        if (is_wp_error($result)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html( $result->get_error_message() ), 422);
        }

        return array(
            'message' => __('Backup completed and manifest is restore-ready.', 'arn-smart-cleanup-and-recovery'),
            'data' => array(
                'backup' => $result,
                'backups' => ARNSMTCLARC_Backup_Repository::latest(20),
                'stats' => ARNSMTCLARC_Backup_Repository::stats(),
            ),
        );
    }
}
