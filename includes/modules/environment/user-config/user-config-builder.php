<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_User_Config_Builder {

    public function build($input = null) {
        $store = new ARNSMTCLARC_User_Config_Store();

        if (is_array($input)) {
            return $store->save($input);
        }

        return $store->get();
    }

    public function suggest_from_environment($environment = array()) {
        $site_type = 'mixed';

        if (!empty($environment['woocommerce']['enabled'])) {
            $site_type = 'woocommerce';
        } elseif (!empty($environment['ecosystem_detection']['commerce']['marketplace'])) {
            $site_type = 'marketplace';
        }

        return array(
            'suggested_site_type' => $site_type,
            'suggested_cleanup_sensitivity' => 'balanced',
            'suggested_automation_preference' => 'preview_required',
        );
    }
}
