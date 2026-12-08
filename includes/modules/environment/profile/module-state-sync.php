<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * sync() is a pure function: it returns the per-module map only. Writing
 * pipeline state is the caller's job (ARNSMTCLARC_State_Manager is the only
 * class allowed to persist it) - nothing is saved here.
 */
class ARNSMTCLARC_Module_State_Sync {

    public function sync($profile = array()) {
        return array(
            'wordpress_core' => $this->module_state('wordpress_core', $profile),
            'seo_protection' => $this->module_state('seo_protection', $profile),
            'builder_protection' => $this->module_state('builder_protection', $profile),
            'custom_field_protection' => $this->module_state('custom_field_protection', $profile),
            'arn_ecosystem_protection' => $this->module_state('arn_ecosystem_protection', $profile),
        );
    }

    private function module_state($module, $profile) {
        $active = in_array($module, $profile['active_layers'] ?? array(), true);
        $disabled = in_array($module, $profile['disabled_layers'] ?? array(), true);

        return array(
            'enabled' => $active && !$disabled,
            'status' => $active && !$disabled ? 'active' : 'disabled',
            'source' => 'environment_profile',
        );
    }
}
