<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Pure detection: returns the raw payload, writes nothing. Nothing is
 * persisted until the user confirms a profile via
 * ARNSMTCLARC_Confirm_Profile_Command.
 */
class ARNSMTCLARC_Environment_Scanner {

    public function scan() {
        $sections = array(
            'wordpress'   => (new ARNSMTCLARC_WordPress_Detector())->detect(),
            'server'      => (new ARNSMTCLARC_Server_Detector())->detect(),
            'database'    => (new ARNSMTCLARC_Database_Detector())->detect(),
            'uploads'     => (new ARNSMTCLARC_Uploads_Detector())->detect(),
            'plugins'     => (new ARNSMTCLARC_Plugin_Detector())->detect(),
            'theme'       => (new ARNSMTCLARC_Theme_Detector())->detect(),
            'woocommerce' => (new ARNSMTCLARC_WooCommerce_Detector())->detect(),
        );

        return (new ARNSMTCLARC_Environment_Payload_Builder())->build($sections);
    }
}
