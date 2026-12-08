<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * This command performs zero get_option()/update_option() calls. It only
 * detects and returns. Nothing is written until the user explicitly clicks
 * "Confirm Detected Profile", which goes through the already-existing
 * ARNSMTCLARC_Confirm_Profile_Command -> ARNSMTCLARC_State_Manager::confirm_profile(),
 * exactly once.
 */
class ARNSMTCLARC_Run_Environment_Detection_Command implements ARNSMTCLARC_Command_Interface {

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        $raw_profile = (new ARNSMTCLARC_Environment_Scanner())->scan();
        $intelligence = (new ARNSMTCLARC_Environment_Intelligence_Builder())->build($raw_profile);

        $profile = $intelligence['environment_profile']['profile'] ?? array();
        $module_state = $intelligence['environment_profile']['module_state'] ?? array();

        return array(
            'message' => __('Environment scan completed. Review the detected profile below, then confirm it to finish setup.', 'arn-smart-cleanup-and-recovery'),
            'data' => array(
                'raw_environment'          => $raw_profile,
                'environment_intelligence' => $intelligence,
                'profile'                  => $profile,
                'module_state'             => $module_state,
            ),
        );
    }
}
