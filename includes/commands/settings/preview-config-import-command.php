<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Preview_Config_Import_Command implements ARNSMTCLARC_Command_Interface {

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        // uploaded_config_file() sanitizes the upload fields where they are read;
        // parse_uploaded_file() validates the upload, extension, size, JSON and checksum.
        $payload = ARNSMTCLARC_Config_Portability::parse_uploaded_file(ARNSMTCLARC_Config_Portability::uploaded_config_file());
        if (is_wp_error($payload)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html( $payload->get_error_message() ), 409);
        }

        $preview = ARNSMTCLARC_Config_Portability::preview_payload($payload);
        if (is_wp_error($preview)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html( $preview->get_error_message() ), 409);
        }

        return array(
            'message' => __('Configuration file is valid. Review the sections before applying import.', 'arn-smart-cleanup-and-recovery'),
            'data' => array('preview' => $preview),
        );
    }
}
