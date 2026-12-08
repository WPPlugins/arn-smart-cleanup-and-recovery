<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_User_Config_Validator {

    public function validate($input = array()) {
        $defaults = new ARNSMTCLARC_User_Config_Defaults();
        $default_values = $defaults->get();

        $site_type = isset($input['site_type']) ? sanitize_key($input['site_type']) : $default_values['site_type'];
        if (!in_array($site_type, $defaults->allowed_site_types(), true)) {
            $site_type = $default_values['site_type'];
        }

        $cleanup_sensitivity = isset($input['cleanup_sensitivity']) ? sanitize_key($input['cleanup_sensitivity']) : $default_values['cleanup_sensitivity'];
        if (!in_array($cleanup_sensitivity, $defaults->allowed_cleanup_sensitivities(), true)) {
            $cleanup_sensitivity = $default_values['cleanup_sensitivity'];
        }

        $automation_preference = isset($input['automation_preference']) ? sanitize_key($input['automation_preference']) : $default_values['automation_preference'];
        if (!in_array($automation_preference, $defaults->allowed_automation_preferences(), true)) {
            $automation_preference = $default_values['automation_preference'];
        }

        $protection_preferences = isset($input['protection_preferences']) ? (array) $input['protection_preferences'] : $default_values['protection_preferences'];
        $protection_preferences = array_map('sanitize_key', $protection_preferences);
        $protection_preferences = array_values(array_intersect(
            $protection_preferences,
            $defaults->allowed_protection_preferences()
        ));

        return array(
            'site_type' => $site_type,
            'cleanup_sensitivity' => $cleanup_sensitivity,
            'protection_preferences' => $protection_preferences,
            'automation_preference' => $automation_preference,
        );
    }
}
