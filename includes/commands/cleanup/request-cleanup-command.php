<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * The Command Bus entry point for Cleanup.
 */
class ARNSMTCLARC_Request_Cleanup_Command implements ARNSMTCLARC_Command_Interface {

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
                    esc_html__('Request a preview for %s before running Cleanup.', 'arn-smart-cleanup-and-recovery'),
                    esc_html( ARNSMTCLARC_Scope_Registry::label($scope) )
                ),
                409
            );
        }

        if (empty($flow['verify_id']) || empty($flow['cleanup_gate_allowed'])) {
            throw new ARNSMTCLARC_Command_Exception(
                sprintf(
                    /* translators: %s: scope label */
                    esc_html__('Verify has not approved Cleanup for %s yet.', 'arn-smart-cleanup-and-recovery'),
                    esc_html( ARNSMTCLARC_Scope_Registry::label($scope) )
                ),
                409
            );
        }

        $queue_result = (new ARNSMTCLARC_Queue_Manager())->run_sync(
            'cleanup',
            array('reference_id' => $scope),
            function ($job_id, $profile) use ($scope, $flow) {
                $backup = ARNSMTCLARC_Backup_Manager::backup_before_cleanup();
                if (is_wp_error($backup)) {
                    return new WP_Error('arnsmtclarc_backup_before_cleanup_failed', sprintf(
                        /* translators: %s: error message */
                        __('Cleanup did not run: the backup before cleanup failed (%s). Turn off "Backup before cleanup" in Backup & Restore > Storage & Retention to clean without it.', 'arn-smart-cleanup-and-recovery'),
                        $backup->get_error_message()
                    ));
                }

                $snapshot = (new ARNSMTCLARC_Snapshot_Manager())->create($flow['preview_id'], $flow['verify_id']);

                if (is_wp_error($snapshot)) {
                    return $snapshot;
                }

                $result = (new ARNSMTCLARC_Cleanup_Executor())->run($flow['preview_id'], $snapshot['snapshot_id']);

                if (is_wp_error($result)) {
                    return $result;
                }

                ARNSMTCLARC_Snapshot_Repository::attach_cleanup($snapshot['snapshot_id'], $result['cleanup_id']);

                ARNSMTCLARC_State_Manager::update_flow($scope, array(
                    'cleanup_id' => $result['cleanup_id'],
                ));

                $audit_id = '';
                $audit_summary = array();
                $audit = (new ARNSMTCLARC_Audit_Runner())->run($result['cleanup_id']);
                if (!is_wp_error($audit)) {
                    $audit_id = sanitize_text_field($audit['audit_id'] ?? '');
                    $audit_summary = isset($audit['summary']) && is_array($audit['summary']) ? $audit['summary'] : array();
                    ARNSMTCLARC_State_Manager::update_flow($scope, array('audit_id' => $audit_id));
                }

                return array(
                    'message' => sprintf(
                        /* translators: %s: scope label */
                        __('Cleanup completed for %s.', 'arn-smart-cleanup-and-recovery'),
                        ARNSMTCLARC_Scope_Registry::label($scope)
                    ),
                    'data' => array_merge($result, array(
                        'snapshot_id' => $snapshot['snapshot_id'],
                        'audit_id' => $audit_id,
                        'audit_summary' => $audit_summary,
                        'flow' => ARNSMTCLARC_State_Manager::get_flow($scope),
                    )),
                );
            },
            'cleanup'
        );

        if (is_wp_error($queue_result)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html( $queue_result->get_error_message() ), 422);
        }

        return $queue_result;
    }
}
