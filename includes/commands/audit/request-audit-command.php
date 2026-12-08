<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Command Bus entry point for Audit - the automatic post-cleanup
 * results/health check. Runs automatically right after Cleanup finishes;
 * not a manual pre-cleanup approval step (that's Verify).
 */
class ARNSMTCLARC_Request_Audit_Command implements ARNSMTCLARC_Command_Interface {

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        $scope = ARNSMTCLARC_Scope_Registry::normalize($input['scope'] ?? ARNSMTCLARC_Scope_Registry::ALL);
        $flow = ARNSMTCLARC_State_Manager::get_flow($scope);

        if (empty($flow['cleanup_id'])) {
            throw new ARNSMTCLARC_Command_Exception(
                sprintf(
                    /* translators: %s: scope label */
                    esc_html__('Run Cleanup for %s before Audit.', 'arn-smart-cleanup-and-recovery'),
                    esc_html( ARNSMTCLARC_Scope_Registry::label($scope) )
                ),
                409
            );
        }

        // Wrapped in run_sync() so this creates a real Queue job entry
        // (visible in the hero's Queue Progress widget) instead of running
        // entirely outside the Queue system.
        $queue_result = (new ARNSMTCLARC_Queue_Manager())->run_sync(
            'audit',
            array('reference_id' => $scope),
            function ($job_id, $profile) use ($scope, $flow) {
                $result = (new ARNSMTCLARC_Audit_Runner())->run($flow['cleanup_id']);

                if (is_wp_error($result)) {
                    return $result;
                }

                ARNSMTCLARC_State_Manager::update_flow($scope, array(
                    'audit_id' => $result['audit_id'],
                ));

                return array(
                    'message' => sprintf(
                        /* translators: %s: scope label */
                        __('Audit completed for %s.', 'arn-smart-cleanup-and-recovery'),
                        ARNSMTCLARC_Scope_Registry::label($scope)
                    ),
                    'data' => array_merge($result, array(
                        'flow' => ARNSMTCLARC_State_Manager::get_flow($scope),
                    )),
                );
            },
            'audit'
        );

        if (is_wp_error($queue_result)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html( $queue_result->get_error_message() ), 422);
        }

        return $queue_result;
    }
}
