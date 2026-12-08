<?php
if (!defined('ABSPATH')) {
    exit;
}

/** Command Bus entry point for the Notifications tab's "Send Test Alert" button. */
class ARNSMTCLARC_Test_Notification_Command implements ARNSMTCLARC_Command_Interface {

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        $channel = isset($input['channel']) ? sanitize_key($input['channel']) : 'all';
        $result = ARNSMTCLARC_Notification_Hub::test($channel);

        return array(
            'message' => __('Notification test processed. Check the delivery report and notification history.', 'arn-smart-cleanup-and-recovery'),
            'data' => array(
                'result' => $result,
                'notifications' => ARNSMTCLARC_Notification_Repository::latest(20),
                'notification_stats' => ARNSMTCLARC_Notification_Repository::stats(),
            ),
        );
    }
}
