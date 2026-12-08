<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Save_Environment_Config_Command implements ARNSMTCLARC_Command_Interface {

    /** "Protection preferences" is a checkbox group (Command_Bus accepts lists only here). */
    const ARRAY_FIELDS = array('protection_preferences');

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        $saved = (new ARNSMTCLARC_User_Config_Store())->save($input);

        return array(
            'message' => __('Setup preferences saved. Run Environment Scan to rebuild the profile with these preferences.', 'arn-smart-cleanup-and-recovery'),
            'data' => array('config' => $saved),
        );
    }
}
