<?php
if (!defined('ABSPATH')) {
    exit;
}

/** Command Bus entry point for the Cleaning Tools tab's targeted cleanup actions. */
class ARNSMTCLARC_System_Cleanup_Command implements ARNSMTCLARC_Command_Interface {

    public function handle(array $input) {
        if (!current_user_can('manage_options')) {
            throw new ARNSMTCLARC_Command_Exception(esc_html__('Permission denied.', 'arn-smart-cleanup-and-recovery'), 403);
        }

        // The target is used only exactly as sent: sanitize_key() would turn
        // "Backups" or "backups!" into a real target.
        $targets = array(
            'flow_scope',
            'flow_all',
            'locks',
            'expired_locks',
            'logs',
            'reports',
            'scan_history',
            'snapshots',
            'backups',
            'runtime',
            'all_runtime',
        );
        $target = isset($input['cleanup_target']) && in_array($input['cleanup_target'], $targets, true) ? $input['cleanup_target'] : '';

        // Server-side confirmation required for every target that deletes or
        // resets something (logs, reports, history, snapshots, backups, locks,
        // pipeline state). Only expired_locks and runtime clear caches and
        // stay confirmation-free.
        $confirmation_free_targets = array('expired_locks', 'runtime');
        if (!in_array($target, $confirmation_free_targets, true)) {
            $confirmed = isset($input['confirm_cleanup']) && $input['confirm_cleanup'] === '1';
            if (!$confirmed) {
                throw new ARNSMTCLARC_Command_Exception(esc_html__('Cleanup confirmation missing.', 'arn-smart-cleanup-and-recovery'), 409);
            }
        }

        $scope = isset($input['scope']) ? sanitize_key($input['scope']) : ARNSMTCLARC_Scope_Registry::ALL;
        $result = ARNSMTCLARC_System_Cleanup_Manager::run($target, $scope);

        if (is_wp_error($result)) {
            throw new ARNSMTCLARC_Command_Exception(esc_html( $result->get_error_message() ), 422);
        }

        return array(
            'message' => $result['message'],
            'data' => array(
                'result' => $result,
                'stats' => ARNSMTCLARC_System_Cleanup_Manager::stats(),
            ),
        );
    }
}
