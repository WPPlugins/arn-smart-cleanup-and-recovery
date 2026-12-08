<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * The Command Bus entry point for Preview. Scope-aware like every
 * other command - reads the scan_id already recorded for this scope's flow
 * (ARNSMTCLARC_State_Manager::get_flow($scope)) rather than trusting a
 * client-supplied scan_id, so a preview request can't accidentally attach
 * to a scan from a different scope. Requires that scope's scan to have
 * actually completed first - the same sequential-gate rule Setup Wizard
 * and Run Scan already follow.
 */
class ARNSMTCLARC_Request_Preview_Command implements ARNSMTCLARC_Command_Interface {

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        $scope = ARNSMTCLARC_Scope_Registry::normalize($input['scope'] ?? ARNSMTCLARC_Scope_Registry::ALL);
        $flow = ARNSMTCLARC_State_Manager::get_flow($scope);

        if (empty($flow['scan_completed']) || empty($flow['scan_id'])) {
            throw new ARNSMTCLARC_Command_Exception(
                sprintf(
                    /* translators: %s: scope label */
                    esc_html__('Run Scan for %s before requesting a preview.', 'arn-smart-cleanup-and-recovery'),
                    esc_html( ARNSMTCLARC_Scope_Registry::label($scope) )
                ),
                409
            );
        }

        $queue_result = (new ARNSMTCLARC_Queue_Manager())->run_sync(
            'preview',
            array('reference_id' => $scope),
            function ($job_id, $profile) use ($scope, $flow) {
                $result = (new ARNSMTCLARC_Preview_Builder())->build($flow['scan_id'], $scope);

                if (is_wp_error($result)) {
                    return $result;
                }

                ARNSMTCLARC_State_Manager::update_flow($scope, array('preview_id' => $result['preview_id']));

                return array(
                    'message' => sprintf(
                        /* translators: %s: scope label */
                        __('Preview ready for %s.', 'arn-smart-cleanup-and-recovery'),
                        ARNSMTCLARC_Scope_Registry::label($scope)
                    ),
                    'data' => array_merge($result, array(
                        'flow' => ARNSMTCLARC_State_Manager::get_flow($scope),
                    )),
                );
            },
            'preview'
        );

        if (is_wp_error($queue_result)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html( $queue_result->get_error_message() ), 422);
        }

        return $queue_result;
    }
}
