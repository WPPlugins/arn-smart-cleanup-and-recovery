<?php
if (!defined('ABSPATH')) {
    exit;
}

class ARNSMTCLARC_Apply_Config_Import_Command implements ARNSMTCLARC_Command_Interface {

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        $confirm = $input['confirm_overwrite'] ?? '';
        if ($confirm !== '1') {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Confirm overwrite before importing configuration.', 'arn-smart-cleanup-and-recovery'), 409);
        }

        // uploaded_config_file() sanitizes the upload fields where they are read;
        // parse_uploaded_file() validates the upload, extension, size, JSON and checksum.
        $payload = ARNSMTCLARC_Config_Portability::parse_uploaded_file(ARNSMTCLARC_Config_Portability::uploaded_config_file());
        if (is_wp_error($payload)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html( $payload->get_error_message() ), 409);
        }

        $result = ARNSMTCLARC_Config_Portability::import_payload($payload);
        if (is_wp_error($result)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html( $result->get_error_message() ), 409);
        }

        return array(
            'message' => __('Configuration imported. Refresh or run Environment Detection before the next cleanup operation.', 'arn-smart-cleanup-and-recovery'),
            'data' => array(
                'result' => $result,
                'health' => ARNSMTCLARC_Runtime_Health::report(),
            ),
        );
    }
}
