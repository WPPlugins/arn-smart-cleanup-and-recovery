<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * This command is that missing step. The Setup Wizard's last tab ("Results")
 * calls this once the user accepts the detected profile. From that point on,
 * ARNSMTCLARC_State_Manager::is_profile_confirmed() is true and
 * is_setup_completed() is true - so the wizard can open straight to a
 * summary screen next time instead of re-running from scratch.
 */
class ARNSMTCLARC_Confirm_Profile_Command implements ARNSMTCLARC_Command_Interface {

    /** The detected profile is sent as a nested object (Command_Bus accepts lists only here). */
    const ARRAY_FIELDS = array('profile');

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        $profile = isset($input['profile']) && is_array($input['profile']) ? ARNSMTCLARC_Config_Portability::sanitize_recursive($input['profile']) : array();

        if (empty($profile)) {
            throw new ARNSMTCLARC_Command_Exception(
                esc_html__('Run Environment Scan before confirming a profile.', 'arn-smart-cleanup-and-recovery'),
                409
            );
        }

        ARNSMTCLARC_State_Manager::confirm_profile($profile);
        ARNSMTCLARC_State_Manager::mark_setup_completed();

        return array(
            'message' => __('Profile confirmed. Setup Wizard will open to the summary screen next time.', 'arn-smart-cleanup-and-recovery'),
            'data' => array(
                'setup_completed'   => true,
                'profile_confirmed' => true,
                'confirmed_profile' => $profile,
            ),
        );
    }
}
