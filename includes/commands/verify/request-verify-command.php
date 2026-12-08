<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Reads the preview_id already recorded for this scope's flow rather than
 * trusting a client-supplied id, same pattern as Request_Preview_Command.
 * After a successful run, writes the cleanup gate outcome
 * (cleanup_gate_allowed/status/reasons, safe/review/dangerous item counts)
 * into this scope's flow - that's what Cleanup will read to
 * decide whether it's allowed to run at all.
 */
class ARNSMTCLARC_Request_Verify_Command implements ARNSMTCLARC_Command_Interface {

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        $scope = ARNSMTCLARC_Scope_Registry::normalize($input['scope'] ?? ARNSMTCLARC_Scope_Registry::ALL);
        $flow = ARNSMTCLARC_State_Manager::get_flow($scope);

        if (empty($flow['preview_id'])) {
            throw new ARNSMTCLARC_Command_Exception(
                sprintf(
                    /* translators: %s: scope label */
                    esc_html__('Request a preview for %s before running Verify.', 'arn-smart-cleanup-and-recovery'),
                    esc_html( ARNSMTCLARC_Scope_Registry::label($scope) )
                ),
                409
            );
        }

        $queue_result = (new ARNSMTCLARC_Queue_Manager())->run_sync(
            'verify',
            array('reference_id' => $scope),
            function ($job_id, $profile) use ($scope, $flow) {
                $result = (new ARNSMTCLARC_Verify_Runner())->run($flow['preview_id']);

                if (is_wp_error($result)) {
                    return $result;
                }

                $summary = $result['summary'];

                ARNSMTCLARC_State_Manager::update_flow($scope, array(
                    'verify_id' => $result['verify_id'],
                    'cleanup_gate_allowed' => !empty($summary['cleanup_gate_allowed']),
                    'cleanup_gate_status' => sanitize_key($summary['cleanup_gate_status'] ?? 'not_ready'),
                    'cleanup_gate_reasons' => isset($summary['cleanup_gate_reasons']) && is_array($summary['cleanup_gate_reasons']) ? $summary['cleanup_gate_reasons'] : array(),
                    'safe_item_count' => absint($summary['safe_count'] ?? 0),
                    'review_item_count' => absint($summary['needs_review_count'] ?? 0),
                    'dangerous_item_count' => absint($summary['dangerous_count'] ?? 0),
                ));

                return array(
                    'message' => sprintf(
                        /* translators: %s: scope label */
                        __('Verify completed for %s.', 'arn-smart-cleanup-and-recovery'),
                        ARNSMTCLARC_Scope_Registry::label($scope)
                    ),
                    'data' => array_merge($result, array(
                        'flow' => ARNSMTCLARC_State_Manager::get_flow($scope),
                    )),
                );
            },
            'verify'
        );

        if (is_wp_error($queue_result)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html( $queue_result->get_error_message() ), 422);
        }

        return $queue_result;
    }
}
