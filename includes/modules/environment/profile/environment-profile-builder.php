<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * build() is a pure function - it never persists anything.
 * ARNSMTCLARC_Confirm_Profile_Command is the only thing that saves a
 * profile, and only once the user explicitly confirms it.
 */
class ARNSMTCLARC_Environment_Profile_Builder {

    public function build($context = array()) {
        $layers  = (new ARNSMTCLARC_Layer_Activation_Builder())->build($context);
        $results = (new ARNSMTCLARC_Environment_Blueprint_Builder())->build($context, $layers);

        $results['maintenance_advisor'] = (new ARNSMTCLARC_Maintenance_Advisor_Builder())->build($results);

        return array(
            'profile'      => $results,
            'module_state' => (new ARNSMTCLARC_Module_State_Sync())->sync($results),
        );
    }
}
