<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Refresh_Command implements ARNSMTCLARC_Command_Interface {

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        $target = isset($input['target']) ? sanitize_key($input['target']) : '';

        switch ($target) {
            case 'system_health':
                return array(
                    'message' => __('System health refreshed.', 'arn-smart-cleanup-and-recovery'),
                    'data' => array('health' => ARNSMTCLARC_Runtime_Health::report()),
                );

            case 'backup_intelligence':
                $intelligence = ARNSMTCLARC_Backup_Recommendation_Engine::build();
                ARNSMTCLARC_Logger::info('backup_intelligence', 'Backup intelligence refreshed.', array('score' => $intelligence['health']['score'] ?? 0));

                return array(
                    'message' => __('Backup intelligence refreshed.', 'arn-smart-cleanup-and-recovery'),
                    'data' => array('backup_intelligence' => $intelligence),
                );

            default:
                throw new ARNSMTCLARC_Command_Exception(esc_html__('Unknown refresh target.', 'arn-smart-cleanup-and-recovery'), 422);
        }
    }
}
