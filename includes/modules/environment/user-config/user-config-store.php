<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Deliberate exception to "ARNSMTCLARC_State_Manager owns all pipeline
 * state": this option holds the SITE OWNER'S manual preferences (site type,
 * cleanup sensitivity, protection prefs) for the environment detection
 * wizard, not pipeline flow state (scan/confirm/cleanup progress). It's
 * fine as a plain option, same as any other WP settings value.
 */
class ARNSMTCLARC_User_Config_Store {

    const OPTION_NAME = 'arnsmtclarc_user_environment_config';

    public function get() {
        $defaults = (new ARNSMTCLARC_User_Config_Defaults())->get();
        $stored = get_option(self::OPTION_NAME, array());

        if (!is_array($stored)) {
            $stored = array();
        }

        return wp_parse_args($stored, $defaults);
    }

    public function save($config = array()) {
        $validated = (new ARNSMTCLARC_User_Config_Validator())->validate($config);

        update_option(self::OPTION_NAME, $validated, false);

        return $validated;
    }

    public function delete() {
        delete_option(self::OPTION_NAME);
    }
}
